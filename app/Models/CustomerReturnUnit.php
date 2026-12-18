<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerReturnUnit extends Model
{
    protected $guarded = ['id'];

    protected $casts = [];

    public $timestamps = false;

    public function customerReturn() { return $this->belongsTo(CustomerReturn::class); }
    public function stockUnit() { return $this->belongsTo(StockUnit::class); }
}
