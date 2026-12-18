<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReceiptLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = [];

    public $timestamps = false;

    public function receipt() { return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id'); }
    public function poLine() { return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id'); }
    public function product() { return $this->belongsTo(Product::class); }
    public function units() { return $this->hasMany(StockUnit::class); }
}
