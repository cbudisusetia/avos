<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SupplierInvoice extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'due_date' => 'date'];

    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function payments() { return $this->hasMany(SupplierPayment::class); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }
}
