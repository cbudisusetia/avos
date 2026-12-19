<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Auditable, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'username', 'email', 'whatsapp', 'locale', 'password', 'is_active',
        'must_change_password', 'commission_pct', 'notify_email', 'notify_whatsapp', 'notes',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'notify_email' => 'boolean',
            'notify_whatsapp' => 'boolean',
            'commission_pct' => 'decimal:2',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
        ];
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }

    /** @return string[] */
    public function roleCodes(): array
    {
        return $this->exists ? $this->roles->pluck('code')->all() : [];
    }

    public function hasRole(string ...$codes): bool
    {
        return array_intersect($codes, $this->roleCodes()) !== [];
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret;
    }

    /** Superusers must use an authenticator app (config avos.require_2fa_superuser). */
    public function mustSetUpTwoFactor(): bool
    {
        return config('avos.require_2fa_superuser') && $this->isSuperuser() && ! $this->hasTwoFactor();
    }

    public function isSuperuser(): bool
    {
        return $this->hasRole(Role::SUPERUSER);
    }

    /** Permission check against config/avos.php permission map. */
    public function canDo(string $permission): bool
    {
        $allowed = config('avos.permissions')[$permission] ?? null;
        if ($allowed === null) {
            return false;
        }

        return $this->isSuperuser() || $this->hasRole(...$allowed);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public function scopeWithRole($q, string $code)
    {
        return $q->whereHas('roles', fn ($r) => $r->where('code', $code));
    }
}
