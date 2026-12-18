<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockUnit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_demo' => 'boolean', 'is_ex_demo' => 'boolean', 'received_date' => 'date', 'delivered_date' => 'date', 'warranty_start' => 'date', 'warranty_end' => 'date'];

    public const STATUSES = ['in_stock', 'reserved', 'demo', 'loaned', 'in_service', 'delivered', 'written_off'];

    public function product() { return $this->belongsTo(Product::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function poLine() { return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id'); }
    public function reservedFor() { return $this->belongsTo(SalesOrderLine::class, 'reserved_sales_order_line_id'); }
    public function reservedProject() { return $this->belongsTo(Project::class, 'reserved_project_id'); }
    public function deliveryLine() { return $this->belongsTo(DeliveryOrderLine::class, 'delivery_order_line_id'); }
    public function customer() { return $this->belongsTo(Customer::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function movements() { return $this->hasMany(StockMovement::class)->latest('created_at'); }
    public function loans() { return $this->belongsToMany(DemoLoan::class, 'demo_loan_units')->withPivot(['returned_date', 'return_condition', 'accessories']); }

    public function scopeAvailable($q) { return $q->where('status', 'in_stock')->where('is_demo', false); }
}
