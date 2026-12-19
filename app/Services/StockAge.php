<?php

namespace App\Services;

use App\Models\StockUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How long stock has been in the warehouse, and when it was last sold.
 *
 * Units booked without a goods receipt (opening stock, adjustments) carry the stock-take date, which
 * says nothing about their age. For those the date of the latest supplier PO for the same part on or
 * before that date is used instead (remaining stock comes from the newest purchases), marked as an estimate.
 */
class StockAge
{
    public const ON_HAND = ['in_stock', 'reserved', 'demo', 'loaned', 'in_service'];

    /** Sets since_date (Carbon) and since_estimated (bool) on each unit. */
    public function annotate(Collection $units): Collection
    {
        $poDates = $this->poDates($units->whereNull('goods_receipt_line_id')->pluck('product_id')->unique()->all());
        foreach ($units as $u) {
            $u->since_date = $u->received_date;
            $u->since_estimated = false;
            if (! $u->goods_receipt_line_id && $u->received_date) {
                $po = collect($poDates[$u->product_id] ?? [])->first(fn ($d) => $d <= $u->received_date->toDateString());
                if ($po) {
                    $u->since_date = Carbon::parse($po);
                    $u->since_estimated = true;
                }
            }
        }

        return $units;
    }

    /**
     * Per product id: oldest (Carbon|null), estimated (bool), days (int|null),
     * last_sold (Carbon|null), last_invoice (number|null).
     */
    public function forProducts(array $productIds): array
    {
        if (! $productIds) {
            return [];
        }
        $units = $this->annotate(StockUnit::whereIn('product_id', $productIds)->whereIn('status', self::ON_HAND)
            ->get(['id', 'product_id', 'received_date', 'goods_receipt_line_id']));

        $invoices = DB::table('invoice_lines')->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
            ->whereIn('invoice_lines.product_id', $productIds)->where('invoices.type', 'invoice')
            ->whereNotIn('invoices.status', ['draft', 'cancelled'])
            ->orderByDesc('invoices.date')->orderByDesc('invoices.id')
            ->get(['invoice_lines.product_id', 'invoices.date', 'invoices.number'])->groupBy('product_id');
        $delivered = StockUnit::whereIn('product_id', $productIds)->whereNotNull('delivered_date')
            ->groupBy('product_id')->selectRaw('product_id, MAX(delivered_date) as d')->pluck('d', 'product_id');

        $out = [];
        foreach ($productIds as $id) {
            $oldest = $units->where('product_id', $id)->filter(fn ($u) => $u->since_date)->sortBy(fn ($u) => $u->since_date->toDateString())->first();
            $inv = $invoices[$id][0] ?? null;
            $lastSold = collect([$inv?->date, $delivered[$id] ?? null])->filter()->map(fn ($d) => Carbon::parse($d))->sortDesc()->first();
            $out[$id] = [
                'oldest' => $oldest?->since_date,
                'estimated' => (bool) $oldest?->since_estimated,
                'days' => $oldest ? (int) $oldest->since_date->diffInDays(today()) : null,
                'last_sold' => $lastSold,
                'last_invoice' => $inv?->number,
            ];
        }

        return $out;
    }

    /** Supplier PO dates per product, newest first (drafts, cancelled and drop ship left out). */
    private function poDates(array $productIds): array
    {
        if (! $productIds) {
            return [];
        }

        return DB::table('purchase_order_lines')->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_lines.purchase_order_id')
            ->whereIn('purchase_order_lines.product_id', $productIds)
            ->whereNotIn('purchase_orders.status', ['draft', 'pending_approval', 'cancelled'])
            ->where('purchase_orders.is_drop_ship', false)
            ->orderByDesc('purchase_orders.date')
            ->get(['purchase_order_lines.product_id', 'purchase_orders.date'])
            ->groupBy('product_id')->map(fn ($g) => $g->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->all())->all();
    }

    /** Badge colour for an age in days. */
    public static function tone(?int $days): string
    {
        return match (true) {
            $days === null => '',
            $days > 180 => 'red',
            $days > 90 => 'amber',
            default => 'green',
        };
    }
}
