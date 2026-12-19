<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class StockDebt extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['settled_at' => 'datetime', 'qty' => 'decimal:2'];

    public function product() { return $this->belongsTo(Product::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
    public function settler() { return $this->belongsTo(User::class, 'settled_by'); }

    public function scopeOpen($q) { return $q->where('status', 'open'); }
}
