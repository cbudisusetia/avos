<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ProjectFee extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['due_date' => 'date', 'paid_date' => 'date', 'is_company' => 'boolean'];

    public function feeable() { return $this->morphTo(); }
}
