<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class SupplierCreditNote extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function supplier() { return $this->belongsTo(Supplier::class); }
}
