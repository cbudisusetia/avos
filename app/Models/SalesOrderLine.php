<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesOrderLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['pph23_applicable' => 'boolean', 'subscription_start' => 'date', 'subscription_end' => 'date'];

    public $timestamps = false;

    public function salesOrder() { return $this->belongsTo(SalesOrder::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function reservedUnits() { return $this->hasMany(StockUnit::class, 'reserved_sales_order_line_id'); }

    public function qtyOutstanding(): float { return (float) $this->qty - (float) $this->qty_delivered; }
}
