<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SalesOrder extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['customer_po_date' => 'date', 'bill_to' => 'array', 'overdue_override' => 'boolean', 'cancel_penalty_ppn' => 'boolean', 'cancelled_at' => 'datetime'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function endUser() { return $this->belongsTo(Customer::class, 'end_user_id'); }
    public function site() { return $this->belongsTo(CustomerSite::class, 'site_id'); }
    public function quotation() { return $this->belongsTo(Quotation::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function sales() { return $this->belongsTo(User::class, 'sales_user_id'); }
    public function lines() { return $this->hasMany(SalesOrderLine::class)->orderBy('sort'); }
    public function paymentTerms() { return $this->morphMany(PaymentTerm::class, 'termable')->orderBy('seq'); }
    public function deliveryOrders() { return $this->hasMany(DeliveryOrder::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function basts() { return $this->hasMany(Bast::class); }
    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }
    public function costLines() { return $this->morphMany(CostLine::class, 'costable'); }
    public function fees() { return $this->morphMany(ProjectFee::class, 'feeable'); }
}
