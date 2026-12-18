<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SupplierPayment extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function invoice() { return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_id'); }
}
