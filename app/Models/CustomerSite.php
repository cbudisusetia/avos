<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class CustomerSite extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function customer() { return $this->belongsTo(Customer::class); }

    public function snapshot(): array { return $this->only(['name', 'address', 'city', 'pic_name', 'pic_phone', 'pic_email']); }
}
