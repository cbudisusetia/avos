<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportRow extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'warnings' => 'array', 'date' => 'date', 'total' => 'decimal:2'];

    public function batch() { return $this->belongsTo(ImportBatch::class, 'import_batch_id'); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
}
