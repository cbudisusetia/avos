<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['pph23_applicable' => 'boolean'];

    public $timestamps = false;

    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function product() { return $this->belongsTo(Product::class); }

    /**
     * Imported invoices can name parts that were not in AVOS yet. Once the product (or an alias)
     * exists, link those lines so stock pages can show the sales history. "#suffix" counts as the same part.
     */
    public static function linkPart(int $productId, ?string $partNo): void
    {
        $partNo = trim((string) $partNo);
        if ($partNo === '') {
            return;
        }
        static::whereNull('product_id')->where('item_group', 'product')
            ->where(fn ($q) => $q->where('part_no', $partNo)->orWhere('part_no', 'like', $partNo.'#%'))
            ->update(['product_id' => $productId]);
    }
}
