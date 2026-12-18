<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'approved_at' => 'datetime', 'is_drop_ship' => 'boolean', 'ship_to' => 'array', 'dp_paid_date' => 'date'];

    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function salesOrder() { return $this->belongsTo(SalesOrder::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function lines() { return $this->hasMany(PurchaseOrderLine::class)->orderBy('sort'); }
    public function receipts() { return $this->hasMany(GoodsReceipt::class); }
    public function supplierInvoices() { return $this->hasMany(SupplierInvoice::class); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }
}
