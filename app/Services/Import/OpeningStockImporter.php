<?php

namespace App\Services\Import;

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductCategory;
use App\Models\StockAdjustment;
use App\Models\StockDebt;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Opening stock from two Excel files (Chris, 2026-12-19):
 *  - the stock opname sheet (SKU | Material Description | QTY | Remark) is the real stock today;
 *  - the Accurate "Inventory Valuation" export adds rows whose Quantity is above 0 (with or
 *    without Bal Value; Chris confirmed both are still in stock), unless the opname already lists
 *    that part. Rows marked "Company Asset" are not stock. Negative rows (spare/backup/borrowed
 *    units already used) become "must be replaced" reminders (stock_debts), not stock. The export also gives purchase cost
 *    (Value In / Qty In) for the opname items.
 * Rows are staged for review; confirm() books them as stock units with an approved stock adjustment.
 */
class OpeningStockImporter
{
    public function stage(?string $opnamePath, ?string $valuationPath, User $user, array $names = []): ImportBatch
    {
        $valuation = $valuationPath ? $this->readValuation($valuationPath) : [];
        $costs = [];
        foreach ($valuation as $v) {
            if ($v['qty_in'] > 0 && $v['value_in'] > 0) {
                $costs[$v['base']][] = [$v['qty_in'], $v['value_in']];
            }
        }
        $cost = function (string $base) use ($costs): ?float {
            if (empty($costs[$base])) {
                return null;
            }
            $q = array_sum(array_column($costs[$base], 0));

            return $q > 0 ? round(array_sum(array_column($costs[$base], 1)) / $q, 2) : null;
        };

        $batch = ImportBatch::create(['kind' => 'opening_stock', 'source' => implode(' + ', array_filter($names)), 'created_by' => $user->id]);
        $inOpname = [];

        foreach ($opnamePath ? $this->readOpname($opnamePath) : [] as $o) {
            $inOpname[$o['base']] = true;
            $c = $cost($o['base']);
            $this->row($batch, $names['opname'] ?? 'opname', $o + ['unit_cost' => $c, 'source' => 'opname'],
                $c === null ? ['No purchase cost found; enter it later on the product.'] : []);
        }

        foreach ($valuation as $v) {
            $reason = null;
            if ($v['qty'] == 0) {
                continue; // nothing left: not stock
            }
            if (isset($inOpname[$v['base']])) {
                $reason = 'in_opname';
            } elseif (preg_match('/asset/i', (string) $v['remark'])) {
                $reason = 'asset';
            }
            $this->row($batch, $names['valuation'] ?? 'valuation', [
                'sku' => $v['sku'], 'base' => $v['base'], 'description' => $v['description'], 'qty' => $v['qty'],
                'remark' => $v['remark'], 'unit_cost' => $v['qty'] > 0 && $v['bal_value'] > 0 ? round($v['bal_value'] / $v['qty'], 2) : $cost($v['base']),
                'source' => 'valuation', 'debt' => $v['qty'] < 0,
            ], ! $reason && $v['qty'] > 0 && ! ($v['qty'] > 0 && $v['bal_value'] > 0) && $cost($v['base']) === null ? ['No purchase cost found; enter it later on the product.'] : [], $reason);
        }

        return $batch;
    }

    private function row(ImportBatch $batch, string $file, array $d, array $warnings = [], ?string $reason = null): void
    {
        $product = Product::findByPartNo($d['sku']) ?? Product::findByPartNo($d['base']);
        $d['product_id'] = $product?->id;
        if ($product && StockUnit::where('product_id', $product->id)->whereIn('status', ['in_stock', 'reserved'])->exists()) {
            $warnings[] = 'This product already has stock in AVOS.';
        }
        $batch->rows()->create([
            'file_name' => $file, 'number' => Str::limit($d['sku'], 40, ''), 'supplier_name' => Str::limit($d['description'], 250, ''),
            'total' => $d['unit_cost'] !== null && $d['qty'] > 0 ? round($d['unit_cost'] * $d['qty'], 2) : null,
            'status' => $reason ? 'skipped' : 'pending', 'reason' => $reason, 'warnings' => $warnings, 'data' => $d,
        ]);
    }

    /** "8X231AA#AC3" and "8X231AA" are the same HP part; the suffix is only the region code. */
    public static function basePart(string $sku): string
    {
        return Str::upper(trim(preg_replace('/#.*$/', '', $sku)));
    }

    private function rows(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);

        return array_map(fn ($r) => array_map(fn ($c) => is_string($c) ? trim(preg_replace('/\s+/u', ' ', $c)) : $c, $r),
            $reader->load($path)->getSheet(0)->toArray(null, true, false, false));
    }

    private function readOpname(string $path): array
    {
        $out = [];
        $cols = null;
        foreach ($this->rows($path) as $r) {
            if ($cols === null) {
                $sku = array_search('SKU', array_map(fn ($c) => Str::upper((string) $c), $r), true);
                if ($sku !== false) {
                    $find = fn ($re) => collect($r)->search(fn ($c) => is_string($c) && preg_match($re, $c));
                    $cols = ['sku' => $sku, 'desc' => $find('/descr/i'), 'qty' => $find('/^qty|quantity/i'), 'remark' => $find('/remark|ket/i')];
                }

                continue;
            }
            $sku = trim((string) ($r[$cols['sku']] ?? ''));
            $qty = $this->num($r[$cols['qty']] ?? null);
            if ($sku === '' || ! $qty) {
                continue;
            }
            $out[] = ['sku' => $sku, 'base' => self::basePart($sku), 'description' => (string) ($r[$cols['desc']] ?? $sku), 'qty' => $qty,
                'remark' => $cols['remark'] !== false ? ($r[$cols['remark']] ?? null) : null];
        }
        if ($cols === null) {
            throw ValidationException::withMessages(['opname' => __('The opname file needs a header row with SKU, description and QTY.')]);
        }

        return $out;
    }

    private function readValuation(string $path): array
    {
        $out = [];
        $h = null;
        foreach ($this->rows($path) as $r) {
            if ($h === null) {
                $norm = array_map(fn ($c) => Str::lower((string) $c), $r);
                if (in_array('quantity', $norm, true) && in_array('bal value', $norm, true)) {
                    $h = array_flip(array_filter($norm));
                }

                continue;
            }
            $sku = trim((string) ($r[$h['item no.'] ?? 0] ?? ''));
            if ($sku === '') {
                continue;
            }
            $out[] = [
                'sku' => $sku, 'base' => self::basePart($sku), 'description' => (string) ($r[$h['item description'] ?? 1] ?? ''),
                'qty_in' => $this->num($r[$h['qty in']] ?? null), 'value_in' => $this->num($r[$h['value in']] ?? null),
                'qty' => $this->num($r[$h['quantity']] ?? null), 'bal_value' => $this->num($r[$h['bal value']] ?? null),
                'remark' => collect(array_slice($r, $h['bal value'] + 1))->filter()->implode(' ') ?: null,
            ];
        }
        if ($h === null) {
            throw ValidationException::withMessages(['valuation' => __('The inventory file needs the columns Quantity and Bal Value.')]);
        }

        return $out;
    }

    /** Numbers come as real numbers or as Indonesian text "1.234.567,89". */
    private function num(mixed $v): float
    {
        if ($v === null || $v === '') {
            return 0.0;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d,.\-]/', '', (string) $v);
        if (str_contains($s, ',')) {
            $s = str_replace(',', '.', str_replace('.', '', $s));
        }

        return (float) $s;
    }

    /** Book the ticked rows as opening stock (one approved stock adjustment for the batch). */
    public function confirm(ImportBatch $batch, array $rowIds, User $user, ?string $date = null): int
    {
        $rows = $batch->rows()->whereIn('id', $rowIds)->whereIn('status', ['pending', 'skipped'])->get();
        if ($rows->isEmpty()) {
            return 0;
        }
        $date ??= now()->toDateString();

        return DB::transaction(function () use ($rows, $user, $date) {
            $warehouse = Warehouse::query()->value('id');
            $adj = StockAdjustment::create(['date' => $date, 'reason' => 'Opening stock (Excel import)', 'status' => 'approved',
                'created_by' => $user->id, 'approved_by' => $user->id, 'approved_at' => now()]);
            foreach ($rows as $row) {
                $d = $row->data;
                $product = $this->product($d, $user);
                if (! empty($d['debt'])) {
                    // Negative stock: a spare/backup/borrowed unit was used and must be replaced.
                    StockDebt::create(['product_id' => $product->id, 'qty' => abs((float) $d['qty']), 'source' => 'import',
                        'note' => trim('Dari impor stok: quantity '.$d['qty'].' di '.$row->file_name.'. '.($d['remark'] ?? '')), 'created_by' => $user->id]);
                    $row->update(['status' => 'imported', 'decided_by' => $user->id]);

                    continue;
                }
                $qty = (float) $d['qty'];
                $cost = (float) ($d['unit_cost'] ?? 0);
                $adj->lines()->create(['product_id' => $product->id, 'system_qty' => 0, 'counted_qty' => $qty, 'unit_cost' => $cost]);

                $note = trim('Stok awal (opname). '.($d['remark'] ?? ''));
                $tagged = preg_match('/(\d+)\s*(unit|pcs)/i', (string) ($d['remark'] ?? ''), $m) ? (int) $m[1] : ($d['remark'] ? PHP_INT_MAX : 0);
                $base = ['product_id' => $product->id, 'warehouse_id' => $warehouse, 'status' => 'in_stock', 'unit_cost' => $cost, 'received_date' => $date];
                if ($product->is_serial_tracked && floor($qty) == $qty) {
                    $units = [];
                    for ($i = 0; $i < $qty; $i++) {
                        $units[] = $base + ['qty' => 1, 'notes' => $i < $tagged ? $note : 'Stok awal (opname). Serial belum dicatat.'];
                    }
                } else {
                    $units = [$base + ['qty' => $qty, 'notes' => $note]];
                }
                foreach ($units as $u) {
                    $unit = StockUnit::create($u);
                    StockMovement::create(['product_id' => $product->id, 'stock_unit_id' => $unit->id, 'type' => 'adjust', 'qty' => $unit->qty,
                        'to_status' => 'in_stock', 'reference_type' => $adj->getMorphClass(), 'reference_id' => $adj->id,
                        'user_id' => $user->id, 'note' => 'Opening stock']);
                }
                $row->update(['status' => 'imported', 'decided_by' => $user->id]);
            }
            AuditLog::record('opening_stock_imported', $adj, null, ['lines' => $rows->count()]);

            return $rows->count();
        });
    }

    private function product(array $d, User $user): Product
    {
        if (! empty($d['product_id']) && ($p = Product::find($d['product_id']))) {
            $this->alias($p, $d['sku']);

            return $p;
        }
        if ($p = Product::findByPartNo($d['sku']) ?? Product::findByPartNo($d['base'])) {
            $this->alias($p, $d['sku']);

            return $p;
        }
        $desc = trim((string) $d['description']);
        $isService = SupplierPoParser::looksLikeService($desc);
        $category = ProductCategory::where('code', $isService ? 'maintenance' : 'hardware')->first();
        $brand = null;
        foreach (['Poly', 'HP', 'Yealink', 'Logitech', 'Jabra', 'Aver', 'Huawei', 'Cisco', 'Crestron', 'Insta360', 'Vention', 'Lindy', 'Samsung', 'LG', 'Epson', 'Shure', 'Astros', 'Kandao', 'Newline', 'Aten', 'Netgear', 'Bosch'] as $b) {
            if (preg_match('/\b'.preg_quote($b, '/').'\b/i', $desc)) {
                $brand = Brand::firstOrCreate(['name' => $b === 'HP' && stripos($desc, 'poly') !== false ? 'Poly' : $b]);
                break;
            }
        }
        $p = Product::create([
            'part_no' => Str::limit($d['base'], 100, ''), 'name' => Str::limit($desc ?: $d['sku'], 250, ''),
            'brand_id' => $brand?->id, 'category_id' => $category?->id, 'item_group' => $isService ? 'service' : 'product',
            'uom' => 'Unit', 'is_serial_tracked' => ! $isService && (bool) $category?->serial_tracked_default,
            'manual_cost' => ($d['unit_cost'] ?? null) ?: null, 'manual_cost_date' => ($d['unit_cost'] ?? null) ? now()->toDateString() : null,
            'needs_review' => true,
        ]);
        $this->alias($p, $d['sku']);
        AuditLog::record('product_auto_created', $p, null, ['part_no' => $p->part_no], 'From opening stock import');

        return $p;
    }

    private function alias(Product $p, string $sku): void
    {
        $sku = trim($sku);
        if ($sku !== '' && strcasecmp($sku, $p->part_no) !== 0 && ! Product::where('part_no', $sku)->exists()) {
            ProductAlias::firstOrCreate(['part_no' => $sku], ['product_id' => $p->id, 'note' => 'From stock import']);
        }
    }
}
