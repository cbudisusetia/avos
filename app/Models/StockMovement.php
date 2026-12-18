<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'datetime'];

    public const UPDATED_AT = null;

    public function product() { return $this->belongsTo(Product::class); }
    public function unit() { return $this->belongsTo(StockUnit::class, 'stock_unit_id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function reference() { return $this->morphTo(); }
}
