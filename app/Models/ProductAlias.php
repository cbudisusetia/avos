<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class ProductAlias extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = [];

    public $timestamps = false;

    public function product() { return $this->belongsTo(Product::class); }
}
