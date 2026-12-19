<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class CustomerReturn extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function customer() { return $this->belongsTo(Customer::class); }
    public function deliveryOrder() { return $this->belongsTo(DeliveryOrder::class); }
    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function units() { return $this->hasMany(CustomerReturnUnit::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    public const RESOLUTIONS = ['restock', 'rma', 'replace', 'credit'];
}
