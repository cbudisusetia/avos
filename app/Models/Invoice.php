<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'due_date' => 'date', 'faktur_date' => 'date', 'faktur_exported_at' => 'datetime', 'bill_to' => 'array', 'deliver_to' => 'array', 'meterai_needed' => 'boolean', 'issue_faktur' => 'boolean'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function salesOrder() { return $this->belongsTo(SalesOrder::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function proforma() { return $this->belongsTo(Invoice::class, 'proforma_id'); }
    public function deliveryOrder() { return $this->belongsTo(DeliveryOrder::class); }
    public function paymentTerm() { return $this->belongsTo(PaymentTerm::class); }
    public function sales() { return $this->belongsTo(User::class, 'sales_user_id'); }
    public function lines() { return $this->hasMany(InvoiceLine::class)->orderBy('sort'); }
    public function allocations() { return $this->hasMany(PaymentAllocation::class); }
    public function withholdings() { return $this->hasMany(TaxWithholding::class); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }

    public function isProforma(): bool { return $this->type === 'proforma'; }

    public function balance(): float { return round((float) $this->expected_payment - (float) $this->paid_amount - (float) $this->credit_amount, 2); }

    public function isOverdue(): bool { return in_array($this->status, ['issued', 'partial']) && $this->due_date->isPast() && ! $this->due_date->isToday(); }
}
