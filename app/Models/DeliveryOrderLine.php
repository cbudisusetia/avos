<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryOrderLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = [];

    public $timestamps = false;

    public function deliveryOrder() { return $this->belongsTo(DeliveryOrder::class); }
    public function salesOrderLine() { return $this->belongsTo(SalesOrderLine::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function units() { return $this->hasMany(StockUnit::class); }
}
