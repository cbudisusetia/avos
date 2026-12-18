<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** "Forgot password": emailed link valid 60 minutes. Also used for the set-password link for new users. */
class ResetPasswordController extends Controller
{
    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request)
    {
        $request->validate(['username' => ['required', 'string', 'max:255']]);
        $login = trim($request->username);
        $user = User::where('username', $login)->orWhere('email', $login)->first();

        if ($user && $user->is_active && $user->email) {
            Password::sendResetLink(['email' => $user->email]);
            AuditLog::record('password_reset_requested', $user, null, null, null, $user->id);
        }

        // Same answer whether or not the account exists.
        return back()->with('status', __('If the account exists and has an email address, a reset link has been sent. Users without email: ask a superuser.'));
    }

    public function show(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min((int) Setting::get('password_min_length', 6))],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'must_change_password' => false, 'failed_logins' => 0, 'locked_until' => null])->saveQuietly();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            AuditLog::record('password_reset', $user, null, null, null, $user->id);
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __('Password has been set. Please sign in.'))
            : back()->withErrors(['email' => __('This reset link is invalid or has expired.')]);
    }
}
