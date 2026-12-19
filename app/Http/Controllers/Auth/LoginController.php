<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $login = trim($data['username']);

        $user = User::where('username', $login)->orWhere('email', $login)->first();

        if ($user && $user->isLocked()) {
            AuditLog::record('login_blocked', $user, null, null, 'Account locked', $user->id);
            throw ValidationException::withMessages([
                'username' => __('Too many failed attempts. Try again in :minutes minutes.', ['minutes' => max(1, (int) ceil(now()->diffInMinutes($user->locked_until, true)))]),
            ]);
        }

        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            if ($user) {
                $this->registerFailure($user);
            }
            AuditLog::record('login_failed', $user, null, ['login' => $login], null, $user?->id);
            throw ValidationException::withMessages(['username' => __('Username or password is incorrect.')]);
        }

        if ($user->hasTwoFactor()) {
            // Password is right; the session is only signed in after the authenticator code.
            $request->session()->regenerate();
            $request->session()->put('login.2fa', ['id' => $user->id, 'expires' => now()->addMinutes(5)->timestamp]);

            return redirect()->route('two-factor.challenge');
        }

        return $this->complete($request, $user);
    }

    public function complete(Request $request, User $user, ?string $via = null)
    {
        $user->forceFill([
            'failed_logins' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        Auth::login($user, false);
        $request->session()->regenerate();
        AuditLog::record('login', $user, null, $via ? ['via' => $via] : null, null, $user->id);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        AuditLog::record('logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function registerFailure(User $user): void
    {
        $attempts = $user->failed_logins + 1;
        $max = (int) Setting::get('lockout_attempts', 10);
        $fill = ['failed_logins' => $attempts];
        if ($attempts >= $max) {
            $fill = ['failed_logins' => 0, 'locked_until' => now()->addMinutes((int) Setting::get('lockout_minutes', 15))];
            AuditLog::record('account_locked', $user, null, null, "Locked after $max failed attempts", $user->id);
        }
        $user->forceFill($fill)->saveQuietly();
    }
}
