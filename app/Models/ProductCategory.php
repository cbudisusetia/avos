<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCategory extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['serial_tracked_default' => 'boolean', 'pph23_default' => 'boolean'];

    public $timestamps = false;

    public function products() { return $this->hasMany(Product::class, 'category_id'); }

    public function getNameAttribute(): string { return app()->getLocale() === 'id' ? $this->name_id : $this->name_en; }
}
