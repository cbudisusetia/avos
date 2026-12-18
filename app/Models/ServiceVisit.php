<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ServiceVisit extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['scheduled_date' => 'date', 'done_date' => 'date'];

    public function contract() { return $this->belongsTo(ServiceContract::class, 'service_contract_id'); }
}
