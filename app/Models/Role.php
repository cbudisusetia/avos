<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public const SUPERUSER = 'superuser';
    public const OPERATIONS = 'operations';
    public const SALES = 'sales';
    public const WAREHOUSE = 'warehouse';
    public const PROJECT_MANAGER = 'project_manager';

    public const ALL = [self::SUPERUSER, self::OPERATIONS, self::SALES, self::WAREHOUSE, self::PROJECT_MANAGER];

    public $timestamps = false;

    protected $guarded = [];

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'id' ? $this->name_id : $this->name_en;
    }
}
