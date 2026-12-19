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

    /** Validated form input: site_id of this customer's site, or "new" with new_site_name/new_site_address (creates it). */
    public static function resolveFromForm(array &$data): void
    {
        if (($data['site_id'] ?? null) === 'new') {
            $data['site_id'] = static::create(['customer_id' => $data['customer_id'], 'name' => $data['new_site_name'], 'address' => $data['new_site_address']])->id;
        } elseif (! empty($data['site_id']) && ! static::whereKey($data['site_id'])->where('customer_id', $data['customer_id'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['site_id' => __('This delivery site belongs to another customer.')]);
        }
        $data['site_id'] = ($data['site_id'] ?? null) ?: null;
        unset($data['new_site_name'], $data['new_site_address']);
    }

    public const FORM_RULES = [
        'site_id' => ['nullable', 'string'],
        'new_site_name' => ['nullable', 'required_if:site_id,new', 'string', 'max:255'],
        'new_site_address' => ['nullable', 'required_if:site_id,new', 'string', 'max:1000'],
    ];
}
