<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'valid_until' => 'date', 'approved_at' => 'datetime'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function site() { return $this->belongsTo(CustomerSite::class, 'site_id'); }
    public function sales() { return $this->belongsTo(User::class, 'sales_user_id'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function parent() { return $this->belongsTo(Quotation::class, 'parent_id'); }
    public function revisions() { return $this->hasMany(Quotation::class, 'parent_id'); }
    public function lines() { return $this->hasMany(QuotationLine::class)->orderBy('sort'); }
    public function paymentTerms() { return $this->morphMany(PaymentTerm::class, 'termable')->orderBy('seq'); }
    public function salesOrders() { return $this->hasMany(SalesOrder::class); }

    public function displayNumber(): string
    {
        return ($this->number ?? 'DRAFT-'.$this->id).($this->revision > 0 ? ' Rev.'.$this->revision : '');
    }

    public function marginTotal(): float { return (float) ($this->subtotal_product + $this->subtotal_service - $this->discount_amount - $this->cost_total); }
}
