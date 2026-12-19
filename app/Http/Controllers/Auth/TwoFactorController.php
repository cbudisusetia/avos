<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Two-step sign-in with an authenticator app. Users turn it on or off themselves (password + code);
 * superusers must have it on. Recovery codes are shown once; a lost phone without codes needs another superuser.
 */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $tf) {}

    /** Second step of sign-in: password was right, now the code. */
    public function challenge(Request $request)
    {
        if (! $this->pending($request)) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['username' => __('Your sign-in expired. Please sign in again.')]);
        }
        if ($user->isLocked()) {
            $request->session()->forget('login.2fa');

            return redirect()->route('login')->withErrors(['username' => __('Too many failed attempts. Try again in :minutes minutes.', ['minutes' => max(1, (int) ceil(now()->diffInMinutes($user->locked_until, true)))])]);
        }
        if (! $this->tf->verify($user, $request->input('code'))) {
            app(LoginController::class)->registerFailure($user);
            AuditLog::record('login_2fa_failed', $user, null, null, null, $user->id);
            throw ValidationException::withMessages(['code' => __('The code is not valid. Check the time on your phone, or use a recovery code.')]);
        }
        $request->session()->forget('login.2fa');

        return app(LoginController::class)->complete($request, $user, '2fa');
    }

    private function pending(Request $request): ?User
    {
        $p = $request->session()->get('login.2fa');
        if (! $p || $p['expires'] < now()->timestamp) {
            return null;
        }

        return User::where('id', $p['id'])->where('is_active', true)->first();
    }

    /** Security page: status, set up, recovery codes. */
    public function show(Request $request)
    {
        $user = $request->user();
        $secret = null;
        $qr = null;
        if (! $user->hasTwoFactor()) {
            $secret = $request->session()->get('2fa.setup') ?? $this->tf->newSecret();
            $request->session()->put('2fa.setup', $secret);
            $qr = $this->tf->qrSvg($user, $secret);
        }

        return view('auth.security', [
            'user' => $user, 'secret' => $secret, 'qr' => $qr,
            'codes' => $request->session()->get('2fa.codes'),
            'required' => config('avos.require_2fa_superuser') && $user->isSuperuser(),
        ]);
    }

    public function enable(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'max:20'], 'password' => ['required', 'string']]);
        $user = $request->user();
        $secret = $request->session()->get('2fa.setup');
        if (! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => __('Password is incorrect.')]);
        }
        $step = $secret ? $this->tf->check($secret, $request->input('code')) : false;
        if ($step === false) {
            throw ValidationException::withMessages(['code' => __('The code is not valid. Scan the QR code again and enter the 6 digits shown in the app.')]);
        }
        $codes = $this->tf->recoveryCodes();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => $codes, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        $request->session()->forget('2fa.setup');
        AuditLog::record('2fa_enabled', $user);

        return redirect()->route('security')->with('2fa.codes', $codes)->with('status', __('Two-step sign-in is on.'));
    }

    public function disable(Request $request)
    {
        $request->validate(['code' => ['required', 'string', 'max:20'], 'password' => ['required', 'string']]);
        $user = $request->user();
        if (config('avos.require_2fa_superuser') && $user->isSuperuser()) {
            throw ValidationException::withMessages(['code' => __('Superusers must keep two-step sign-in on.')]);
        }
        if (! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => __('Password is incorrect.')]);
        }
        if (! $this->tf->verify($user, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => __('The code is not valid.')]);
        }
        $this->clear($user);
        AuditLog::record('2fa_disabled', $user);

        return redirect()->route('security')->with('status', __('Two-step sign-in is off.'));
    }

    public function regenerate(Request $request)
    {
        $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if (! $user->hasTwoFactor() || ! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => __('Password is incorrect.')]);
        }
        $codes = $this->tf->recoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        AuditLog::record('2fa_recovery_regenerated', $user);

        return redirect()->route('security')->with('2fa.codes', $codes)->with('status', __('New recovery codes made. The old ones no longer work.'));
    }

    /** Another superuser resets it when a user lost both phone and recovery codes. */
    public function reset(Request $request, User $user)
    {
        abort_unless($request->user()->isSuperuser() && $request->user()->id !== $user->id, 403);
        $this->clear($user);
        AuditLog::record('2fa_reset', $user, null, null, 'Reset by '.$request->user()->username);

        return back()->with('status', __('Two-step sign-in reset for :n. They set it up again at next sign-in.', ['n' => $user->name]));
    }

    private function clear(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
    }
}
