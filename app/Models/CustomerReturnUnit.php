<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerReturnUnit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['resolved_date' => 'date'];

    public $timestamps = false;

    public function customerReturn() { return $this->belongsTo(CustomerReturn::class); }
    public function stockUnit() { return $this->belongsTo(StockUnit::class); }
    public function product() { return $this->belongsTo(Product::class); }
    public function replacement() { return $this->belongsTo(StockUnit::class, 'replacement_unit_id'); }
}
