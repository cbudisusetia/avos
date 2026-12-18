<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class); }
    public function invoices() { return $this->hasMany(SupplierInvoice::class); }

    public function scopeActive($q) { return $q->where('is_active', true); }
}
