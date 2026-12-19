<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    protected static function booted(): void
    {
        static::saved(function (self $p) {
            if ($p->wasRecentlyCreated || $p->wasChanged('part_no')) {
                InvoiceLine::linkPart($p->id, $p->part_no);
            }
        });
    }

    use Auditable;

    protected $guarded = ['id'];

    protected $casts = [
        'is_serial_tracked' => 'boolean',
        'pph23_applicable' => 'boolean',
        'needs_review' => 'boolean',
        'is_active' => 'boolean',
        'manual_cost_date' => 'date',
    ];

    public function brand() { return $this->belongsTo(Brand::class); }
    public function category() { return $this->belongsTo(ProductCategory::class, 'category_id'); }
    public function aliases() { return $this->hasMany(ProductAlias::class); }
    public function stockUnits() { return $this->hasMany(StockUnit::class); }
    public function poLines() { return $this->hasMany(PurchaseOrderLine::class); }

    public function isService(): bool { return $this->item_group === 'service'; }

    /** Find by part no. or any alias. */
    public static function findByPartNo(string $partNo): ?self
    {
        $partNo = trim($partNo);

        $found = static::where('part_no', $partNo)->first()
            ?? ProductAlias::where('part_no', $partNo)->first()?->product;
        // HP/Poly region suffix: "8X231AA#AC3" is the same part as "8X231AA".
        if (! $found && str_contains($partNo, '#')) {
            $found = static::findByPartNo(strstr($partNo, '#', true));
        }

        return $found;
    }

    /**
     * Purchase cost statistics over the last N months from approved supplier POs:
     * weighted average, last, min and max (with supplier). Falls back to manual cost.
     */
    public function costStats(?int $months = null): array
    {
        $months ??= (int) Setting::get('cost_average_months', 6);

        $rows = DB::table('purchase_order_lines as l')
            ->join('purchase_orders as po', 'po.id', '=', 'l.purchase_order_id')
            ->join('suppliers as s', 's.id', '=', 'po.supplier_id')
            ->where('l.product_id', $this->id)
            ->whereNotIn('po.status', ['draft', 'pending_approval', 'cancelled'])
            ->whereDate('po.date', '>=', now()->subMonths($months)->toDateString())
            ->orderByDesc('po.date')->orderByDesc('l.id')
            ->get(['l.qty', 'l.unit_cost', 'po.date', 's.name as supplier']);

        if ($rows->isEmpty()) {
            return [
                'basis' => $this->manual_cost !== null ? 'manual' : null,
                'avg' => $this->manual_cost !== null ? (float) $this->manual_cost : null,
                'last' => null, 'min' => null, 'max' => null,
                'manual' => $this->manual_cost !== null ? (float) $this->manual_cost : null,
                'manual_date' => $this->manual_cost_date?->toDateString(),
                'months' => $months,
            ];
        }

        $qty = $rows->sum('qty');
        $min = $rows->sortBy('unit_cost')->first();
        $max = $rows->sortByDesc('unit_cost')->first();
        $last = $rows->first();

        return [
            'basis' => 'avg',
            'avg' => $qty > 0 ? round($rows->sum(fn ($r) => $r->qty * $r->unit_cost) / $qty, 2) : null,
            'last' => ['cost' => (float) $last->unit_cost, 'supplier' => $last->supplier, 'date' => $last->date],
            'min' => ['cost' => (float) $min->unit_cost, 'supplier' => $min->supplier, 'date' => $min->date],
            'max' => ['cost' => (float) $max->unit_cost, 'supplier' => $max->supplier, 'date' => $max->date],
            'manual' => $this->manual_cost !== null ? (float) $this->manual_cost : null,
            'manual_date' => $this->manual_cost_date?->toDateString(),
            'months' => $months,
        ];
    }

    /** Free, reserved and incoming quantity (what sales may see per line). */
    public function stockSummary(): array
    {
        $units = $this->stockUnits()->selectRaw('status, is_demo, SUM(qty) as qty')->groupBy('status', 'is_demo')->get();
        $free = (float) $units->where('status', 'in_stock')->where('is_demo', false)->sum('qty');
        $reserved = (float) $units->where('status', 'reserved')->sum('qty');

        $incoming = $this->poLines()
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['approved', 'sent', 'partial'])->where('is_drop_ship', false))
            ->whereColumn('qty_received', '<', 'qty')
            ->orderBy('eta')
            ->get(['qty', 'qty_received', 'eta']);

        return [
            'free' => $free,
            'reserved' => $reserved,
            'incoming' => (float) $incoming->sum(fn ($l) => $l->qty - $l->qty_received),
            'next_eta' => $incoming->first()?->eta?->toDateString(),
        ];
    }
}
