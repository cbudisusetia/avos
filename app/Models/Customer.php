<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['withholds_pph23' => 'boolean', 'is_wapu' => 'boolean', 'withholds_pph22' => 'boolean', 'invoice_per_do' => 'boolean', 'is_active' => 'boolean'];

    public function sites() { return $this->hasMany(CustomerSite::class); }
    public function sales() { return $this->belongsTo(User::class, 'sales_user_id'); }
    public function quotations() { return $this->hasMany(Quotation::class); }
    public function salesOrders() { return $this->hasMany(SalesOrder::class); }
    public function projects() { return $this->hasMany(Project::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }

    /** Credit-term customers get the invoice with the DO; cash/DP customers get a proforma first. */
    public function hasCreditTerms(): bool { return $this->payment_term_days > 0; }

    /** Snapshot of the bill-to used on documents, so later edits never change old documents. */
    public function billToSnapshot(): array
    {
        return $this->only(['name', 'npwp', 'nik', 'id_tku', 'tax_address', 'email', 'phone'])
            + ['address' => $this->billing_address ?: $this->tax_address];
    }

    public function overdueInvoices()
    {
        return $this->invoices()->where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->whereDate('due_date', '<', now());
    }

    public function scopeActive($q) { return $q->where('is_active', true); }
}
