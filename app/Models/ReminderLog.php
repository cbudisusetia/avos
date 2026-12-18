<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReminderLog extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['sent_at' => 'datetime'];

    public function remindable() { return $this->morphTo(); }
}
