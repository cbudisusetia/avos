<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['est_start_date' => 'date', 'est_do_date' => 'date', 'est_bast_date' => 'date', 'est_final_payment_date' => 'date', 'actual_start_date' => 'date', 'bast_date' => 'date'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function endUser() { return $this->belongsTo(Customer::class, 'end_user_id'); }
    public function site() { return $this->belongsTo(CustomerSite::class, 'site_id'); }
    public function pm() { return $this->belongsTo(User::class, 'pm_user_id'); }
    public function accountManagers() { return $this->belongsToMany(User::class, 'project_sales')->withPivot(['share_pct', 'commission_pct']); }
    public function salesOrders() { return $this->hasMany(SalesOrder::class); }
    public function deliveryOrders() { return $this->hasMany(DeliveryOrder::class); }
    public function invoices() { return $this->hasMany(Invoice::class); }
    public function basts() { return $this->hasMany(Bast::class); }
    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class); }
    public function stockUnits() { return $this->hasMany(StockUnit::class); }
    public function costLines() { return $this->morphMany(CostLine::class, 'costable'); }
    public function fees() { return $this->morphMany(ProjectFee::class, 'feeable'); }
    public function commissions() { return $this->morphMany(Commission::class, 'commissionable'); }
    public function attachments() { return $this->morphMany(Attachment::class, 'attachable'); }
}
