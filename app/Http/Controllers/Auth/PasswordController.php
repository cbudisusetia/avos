<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** Change own password (also the forced change after a temporary password). */
class PasswordController extends Controller
{
    public function edit()
    {
        return view('auth.change-password');
    }

    public function update(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min((int) Setting::get('password_min_length', 6)), 'different:current_password'],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $request->password, 'must_change_password' => false])->saveQuietly();
        AuditLog::record('password_changed', $user);

        // End this user's sessions on other devices.
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', __('Password changed.'));
    }
}
