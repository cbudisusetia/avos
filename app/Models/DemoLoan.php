<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class DemoLoan extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['loan_date' => 'date', 'planned_return_date' => 'date', 'returned_date' => 'date'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function sales() { return $this->belongsTo(User::class, 'sales_user_id'); }
    public function units() { return $this->belongsToMany(StockUnit::class, 'demo_loan_units')->withPivot(['returned_date', 'return_condition', 'accessories']); }
}
