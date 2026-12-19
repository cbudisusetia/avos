<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Signs out deactivated users at once and sends users with a temporary
 * password to the change-password screen before anything else.
 */
class AccountGuard
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => __('Your account has been deactivated.')]);
        }

        if ($user->must_change_password && ! $request->routeIs('password.change', 'password.change.update', 'logout', 'locale')) {
            return redirect()->route('password.change');
        }

        if ($user->mustSetUpTwoFactor() && ! $request->routeIs('security', 'security.*', 'logout', 'locale', 'password.change', 'password.change.update')) {
            return redirect()->route('security')->with('status', __('Superusers must turn on two-step sign-in first.'));
        }

        return $next($request);
    }
}
