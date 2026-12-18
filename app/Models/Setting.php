<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever('avos.settings', fn () => static::pluck('value', 'key')->all());

        return $all[$key] ?? config("avos.defaults.$key", $default);
    }

    public static function put(string $key, mixed $value): void
    {
        $old = static::find($key)?->value;
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('avos.settings');
        if ((string) $old !== (string) $value) {
            AuditLog::record('setting_changed', null, [$key => $old], [$key => $value]);
        }
    }
}
