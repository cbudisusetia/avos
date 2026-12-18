<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class GoodsReceipt extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function lines() { return $this->hasMany(GoodsReceiptLine::class); }
    public function receiver() { return $this->belongsTo(User::class, 'received_by'); }
}
