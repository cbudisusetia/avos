<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes an audit log row (who, what, when, old and new values) on every
 * create, update and delete of the model.
 */
trait Auditable
{
    /** Attributes never written to the audit log. */
    protected static array $auditHidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'updated_at', 'created_at'];

    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => AuditLog::record('created', $m, null, $m->auditFilter($m->getAttributes())));

        static::updated(function (Model $m) {
            $changes = $m->auditFilter($m->getChanges());
            if ($changes === []) {
                return;
            }
            $old = array_intersect_key($m->getOriginal(), $changes);
            AuditLog::record('updated', $m, $old, $changes);
        });

        static::deleted(fn (Model $m) => AuditLog::record('deleted', $m, $m->auditFilter($m->getAttributes()), null));
    }

    public function auditFilter(array $values): array
    {
        return array_diff_key($values, array_flip(static::$auditHidden));
    }

    public function auditLogs()
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest('created_at');
    }
}
