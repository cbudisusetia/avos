<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class Commission extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['payable_date' => 'date', 'paid_date' => 'date'];

    public function commissionable() { return $this->morphTo(); }
    public function user() { return $this->belongsTo(User::class); }
}
