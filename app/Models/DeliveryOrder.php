<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class DeliveryOrder extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'signed_date' => 'date', 'sj_date' => 'date', 'sold_to' => 'array', 'deliver_to' => 'array', 'is_drop_ship' => 'boolean', 'below_cost_approved' => 'boolean', 'unpaid_override' => 'boolean'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function salesOrder() { return $this->belongsTo(SalesOrder::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function lines() { return $this->hasMany(DeliveryOrderLine::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function site() { return $this->belongsTo(CustomerSite::class, 'site_id'); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }
}
