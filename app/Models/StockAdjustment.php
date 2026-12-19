<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class StockAdjustment extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'approved_at' => 'datetime'];

    public function lines() { return $this->hasMany(StockAdjustmentLine::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
