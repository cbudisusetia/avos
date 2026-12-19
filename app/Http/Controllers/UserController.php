<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Superuser only: create users, assign roles, deactivate, reset passwords. */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::with('roles')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('username', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))
            ->orderByDesc('is_active')->orderBy('name')->paginate(25)->withQueryString();

        return view('users.index', compact('users'));
    }

    public function create()
    {
        return view('users.form', ['user' => new User(['locale' => 'id', 'is_active' => true]), 'roles' => Role::all()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $tempPassword = null;

        $user = DB::transaction(function () use ($data, $request, &$tempPassword) {
            $tempPassword = $request->input('password') ?: Str::password(10, symbols: false);
            $user = User::create([...collect($data)->except('roles', 'password')->all(), 'password' => $tempPassword, 'must_change_password' => true]);
            $user->roles()->sync($data['roles']);
            AuditLog::record('roles_changed', $user, null, ['roles' => $user->roles()->pluck('code')->all()]);

            return $user;
        });

        if ($request->boolean('send_link') && $user->email) {
            Password::sendResetLink(['email' => $user->email]);

            return redirect()->route('users.index')->with('status', __('User created. A set-password link was emailed to :email.', ['email' => $user->email]));
        }

        return redirect()->route('users.index')->with('status', __('User created. Temporary password: :password (must be changed at first sign-in).', ['password' => $tempPassword]));
    }

    public function edit(User $user)
    {
        return view('users.form', ['user' => $user->load('roles'), 'roles' => Role::all()]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);

        if ($user->id === $request->user()->id && (! in_array(Role::SUPERUSER, $this->roleCodes($data['roles'])) || ! $data['is_active'])) {
            return back()->withErrors(['roles' => __('You cannot remove your own superuser role or deactivate yourself.')])->withInput();
        }

        DB::transaction(function () use ($user, $data) {
            $before = $user->roles()->pluck('code')->all();
            $user->update(collect($data)->except('roles', 'password')->all());
            $user->roles()->sync($data['roles']);
            $after = $user->roles()->pluck('code')->all();
            if ($before != $after) {
                AuditLog::record('roles_changed', $user, ['roles' => $before], ['roles' => $after]);
            }
            if (! $user->is_active) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        });

        return redirect()->route('users.index')->with('status', __('User saved.'));
    }

    public function resetPassword(User $user)
    {
        $temp = Str::password(10, symbols: false);
        $user->forceFill(['password' => $temp, 'must_change_password' => true, 'failed_logins' => 0, 'locked_until' => null])->saveQuietly();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        AuditLog::record('password_reset_by_admin', $user);

        return back()->with('status', __('Temporary password for :name: :password', ['name' => $user->name, 'password' => $temp]));
    }

    public function unlock(User $user)
    {
        $user->forceFill(['failed_logins' => 0, 'locked_until' => null])->saveQuietly();
        AuditLog::record('account_unlocked', $user);

        return back()->with('status', __('Account unlocked.'));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'alpha_dash', 'max:50', Rule::unique('users')->ignore($user)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'locale' => ['required', 'in:en,id'],
            'commission_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['exists:roles,id'],
            'password' => ['nullable', 'string', 'min:'.(int) Setting::get('password_min_length', 6)],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['notify_email'] = $request->boolean('notify_email');
        $data['notify_whatsapp'] = $request->boolean('notify_whatsapp');
        $data['commission_pct'] ??= 0;

        return $data;
    }

    private function roleCodes(array $ids): array
    {
        return Role::whereIn('id', $ids)->pluck('code')->all();
    }
}
