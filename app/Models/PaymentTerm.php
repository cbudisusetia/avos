<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentTerm extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_down_payment' => 'boolean', 'fixed_date' => 'date', 'triggered_at' => 'date'];

    public $timestamps = false;

    public function termable() { return $this->morphTo(); }
}
