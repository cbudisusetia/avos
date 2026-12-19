<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ProductAlias extends Model
{
    protected static function booted(): void
    {
        static::created(fn (self $a) => InvoiceLine::linkPart($a->product_id, $a->part_no));
    }

    use Auditable;

    protected $guarded = ['id'];

    protected $casts = [];

    public $timestamps = false;

    public function product() { return $this->belongsTo(Product::class); }
}
