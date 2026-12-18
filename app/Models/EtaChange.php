<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EtaChange extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['old_eta' => 'date', 'new_eta' => 'date', 'created_at' => 'datetime'];

    public const UPDATED_AT = null;

    public function line() { return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id'); }
    public function user() { return $this->belongsTo(User::class); }
}
