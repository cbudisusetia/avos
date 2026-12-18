<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['eta' => 'date'];

    public $timestamps = false;

    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function etaChanges() { return $this->hasMany(EtaChange::class)->latest('created_at'); }

    public function qtyOutstanding(): float { return (float) $this->qty - (float) $this->qty_received; }
}
