<?php

namespace App\Services\Import;

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\DocumentSequence;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Two steps: stage() reads the Excel files into import_rows for review,
 * confirm() turns one checked row into a real supplier PO.
 *
 * Rules (agreed with Chris 2026-12-19):
 *  - file names with "cancel" are skipped;
 *  - several revisions of one PO number: only the highest "rev N" is kept;
 *  - files without a real PO number (PO-XX) are skipped unless someone imports them on purpose;
 *  - a PO number already in AVOS is skipped;
 *  - imported POs keep their original number; the monthly PO sequence moves past it;
 *  - by default an imported PO is history (received, no stock added); ops mark open ones,
 *    which become "approved" so ETA, receiving and reminders work as normal.
 */
class SupplierPoImporter
{
    public function __construct(private SupplierPoParser $parser) {}

    /** @param array<string,string> $files path => original file name */
    public function stage(array $files, User $user, string $source = 'upload'): ImportBatch
    {
        $batch = ImportBatch::create(['kind' => 'supplier_po', 'source' => $source, 'created_by' => $user->id]);

        foreach ($files as $path => $name) {
            $hash = hash_file('sha256', $path);
            try {
                $d = $this->parser->parse($path, $name);
                $batch->rows()->create([
                    'file_name' => $name, 'file_hash' => $hash,
                    'number' => $d['number'] && preg_match('#^\d+/PO-AVT/#', $d['number']) ? $this->normaliseNumber($d['number']) : null,
                    'date' => $d['date'], 'supplier_name' => $d['supplier_name'], 'total' => $d['total'],
                    'warnings' => $d['warnings'], 'data' => $d,
                ]);
            } catch (\Throwable $e) {
                $batch->rows()->create(['file_name' => $name, 'file_hash' => $hash, 'status' => 'error', 'reason' => 'unreadable',
                    'warnings' => [Str::limit($e->getMessage(), 250)]]);
            }
        }

        $this->classify($batch);

        return $batch;
    }

    /** Decide which rows are skipped and why. */
    public function classify(ImportBatch $batch): void
    {
        $rows = $batch->rows()->where('status', 'pending')->get();
        $existing = PurchaseOrder::whereIn('number', $rows->pluck('number')->filter())->pluck('number')->all();
        $seenHash = [];

        foreach ($rows as $row) {
            $reason = null;
            if ($row->data['cancelled'] ?? false) {
                $reason = 'cancelled';
            } elseif (isset($seenHash[$row->file_hash])) {
                $reason = 'duplicate_file';
            } elseif (! $row->number) {
                $reason = 'unnumbered';
            } elseif (in_array($row->number, $existing, true)) {
                $reason = 'exists';
            }
            $seenHash[$row->file_hash] = true;
            if ($reason) {
                $row->update(['status' => 'skipped', 'reason' => $reason]);
            }
        }

        // Several files for one PO number: keep the highest revision (then the newest date).
        $rows = $batch->rows()->where('status', 'pending')->get()->groupBy('number');
        foreach ($rows as $group) {
            if ($group->count() < 2) {
                continue;
            }
            if ($group->pluck('data.supplier_name')->map(fn ($n) => $this->nameKey((string) $n))->unique()->count() > 1) {
                foreach ($group as $r) { // same number, different suppliers: a person must decide
                    $r->update(['warnings' => array_values(array_unique(array_merge($r->warnings ?? [], ['Another file has the same PO number for a different supplier.'])))]);
                }
                continue;
            }
            $keep = $group->sortByDesc(fn ($r) => sprintf('%03d-%s', $r->data['revision'] ?? 0, $r->date?->toDateString()))->first();
            foreach ($group as $r) {
                if ($r->id !== $keep->id) {
                    $r->update(['status' => 'skipped', 'reason' => 'superseded']);
                }
            }
        }
    }

    /** Turn a checked row into a supplier PO. $open = still waiting for goods / payment. */
    public function confirm(ImportRow $row, User $user, bool $open = false): PurchaseOrder
    {
        if ($row->status === 'imported') {
            throw ValidationException::withMessages(['row' => __('This file is already imported.')]);
        }
        if ($row->status === 'error' || empty($row->data['lines'])) {
            throw ValidationException::withMessages(['row' => __('This file has no lines to import.')]);
        }
        if ($row->number && PurchaseOrder::where('number', $row->number)->exists()) {
            throw ValidationException::withMessages(['row' => __('PO :no is already in AVOS.', ['no' => $row->number])]);
        }
        $d = $row->data;

        return DB::transaction(function () use ($row, $d, $user, $open) {
            $supplier = $this->supplier($d);
            $date = $d['date'] ?? $row->created_at->toDateString();
            $po = PurchaseOrder::create([
                'number' => $row->number,
                'supplier_id' => $supplier->id,
                'supplier_quote_no' => $d['quote_no'] ? Str::limit($d['quote_no'], 100, '') : null,
                'date' => $date,
                'status' => $open ? 'approved' : 'received',
                'approved_by' => $user->id,
                'approved_at' => $date,
                'is_drop_ship' => (bool) $d['is_drop_ship'],
                'warehouse_id' => $d['is_drop_ship'] ? null : Warehouse::query()->value('id'),
                'ship_to' => $d['is_drop_ship'] ? [
                    'name' => $d['deliver_to'][0] ?? null,
                    'address' => implode("\n", array_slice($d['deliver_to'], 1)),
                    'pic' => $d['deliver_attn'],
                ] : null,
                'payment_term_days' => $this->termDays($d['payment_terms'], $supplier),
                'payment_terms_text' => $d['payment_terms'] ? Str::limit($d['payment_terms'], 250, '') : null,
                'notes' => trim(implode("\n", array_filter([
                    $d['deal_id'] ? 'HP Deal ID: '.$d['deal_id'] : null,
                    __('Imported from Excel').': '.$row->file_name,
                ]))),
                'import_file' => $row->file_name,
                'created_by' => $user->id,
            ]);

            $subtotal = 0;
            foreach ($d['lines'] as $i => $l) {
                $product = $this->product($l, $user);
                $qty = (float) ($l['qty'] ?: 1);
                $total = round((float) ($l['line_total'] ?? $qty * (float) $l['unit_cost']), 2);
                $unit = $l['unit_cost'] !== null ? (float) $l['unit_cost'] : round($total / $qty, 2);
                $subtotal += $total;
                $po->lines()->create([
                    'sort' => $i, 'product_id' => $product->id,
                    'description' => Str::limit($l['description'] ?: $product->name, 2000, ''),
                    'qty' => $qty, 'uom' => $product->uom ?: 'Unit', 'unit_cost' => $unit, 'line_total' => $total,
                    'qty_received' => $open ? 0 : $qty,
                ]);
            }
            $ppn = $d['ppn'] ?? round($subtotal * 0.11, 2);
            $po->update(['subtotal' => $subtotal, 'ppn' => $ppn, 'total' => $d['total'] ?? $subtotal + $ppn]);

            if ($po->number) {
                $this->bumpSequence($po->number);
            }
            $row->update(['status' => 'imported', 'reason' => null, 'purchase_order_id' => $po->id, 'decided_by' => $user->id]);
            AuditLog::record('po_imported', $po, null, ['file' => $row->file_name, 'open' => $open]);

            return $po;
        });
    }

    public function skip(ImportRow $row, User $user): void
    {
        if ($row->status !== 'imported') {
            $row->update(['status' => 'skipped', 'reason' => $row->reason ?? 'manual', 'decided_by' => $user->id]);
        }
    }

    public function restore(ImportRow $row): void
    {
        if ($row->status === 'skipped') {
            $keep = $row->batch->kind === 'supplier_po' && ! $row->number ? 'unnumbered' : null;
            $row->update(['status' => 'pending', 'reason' => $keep]);
        }
    }

    /** "4/PO-AVT/XII/2026" and "04/PO-AVT/XII/2026" are the same PO: store with 2-digit padding. */
    /**
     * The PO number was used twice by mistake (another supplier already has it in AVOS):
     * give this file the next free suffix (-B, -C, ...) so both POs are kept.
     */
    public function renumber(ImportRow $row): string
    {
        if ($row->status !== 'pending' || ! $row->number || ! PurchaseOrder::where('number', $row->number)->exists()) {
            throw ValidationException::withMessages(['row' => __('This PO number is free; no suffix needed.')]);
        }
        $base = preg_replace('/-[B-Z]$/', '', $row->number);
        foreach (range('B', 'Z') as $letter) {
            $candidate = $base.'-'.$letter;
            if (! PurchaseOrder::where('number', $candidate)->exists() && ! ImportRow::where('number', $candidate)->whereKeyNot($row->id)->whereIn('status', ['pending', 'imported'])->exists()) {
                $warnings = array_values(array_filter($row->warnings ?? [], fn ($w) => $w !== 'Another file has the same PO number for a different supplier.'));
                $row->update(['number' => $candidate, 'warnings' => $warnings,
                    'data' => array_merge($row->data, ['original_number' => $row->number])]);

                return $candidate;
            }
        }
        throw ValidationException::withMessages(['row' => __('No free suffix left for this PO number.')]);
    }

    public function normaliseNumber(string $number): string
    {
        return preg_replace_callback('#^(\d+)/#', fn ($m) => str_pad((string) (int) $m[1], 2, '0', STR_PAD_LEFT).'/', trim($number));
    }

    private function bumpSequence(string $number): void
    {
        if (! preg_match('#^(\d+)/PO-AVT/([IVX]+)/(\d{4})$#', $number, $m)) {
            return;
        }
        $month = array_search($m[2], ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'], true);
        if (! $month) {
            return;
        }
        $seq = DocumentSequence::firstOrCreate(['doc_type' => 'PO', 'year' => (int) $m[3], 'month' => $month], ['last_number' => 0]);
        if ($seq->last_number < (int) $m[1]) {
            $seq->update(['last_number' => (int) $m[1]]);
        }
    }

    private function termDays(?string $text, Supplier $supplier): int
    {
        if ($text && preg_match('/(\d+)\s*(days|hari)/i', $text, $m)) {
            return (int) $m[1];
        }
        if ($text && preg_match('/cash|before|advance|in advance|full payment before|CBD|CIA/i', $text)) {
            return 0;
        }

        return (int) $supplier->payment_term_days ?: 30;
    }

    private function supplier(array $d): Supplier
    {
        $code = $d['supplier_code'];
        $name = trim((string) $d['supplier_name']) ?: ($code ?: __('Unknown supplier'));
        $key = $this->nameKey($name);

        $found = Supplier::all()->first(fn ($s) => $this->nameKey($s->name) === $key)
            ?? ($code ? Supplier::where('code', $code)->first() : null);
        if ($found) {
            return $found;
        }

        $contact = (string) $d['supplier_contact'];
        $code = $code && ! Supplier::where('code', $code)->exists() ? $code : $this->freeCode($name);

        $supplier = Supplier::create([
            'code' => $code,
            'name' => $name,
            'address' => implode("\n", $d['supplier_address'] ?? []),
            'pic_name' => $d['supplier_attn'],
            'email' => str_contains($contact, '@') ? Str::limit($contact, 250, '') : null,
            'phone' => ! str_contains($contact, '@') && $contact !== '' ? Str::limit($contact, 50, '') : null,
            'notes' => __('Created by Excel import, please check.'),
        ]);
        AuditLog::record('supplier_auto_created', $supplier, null, ['name' => $name], 'From PO import');

        return $supplier;
    }

    private function nameKey(string $name): string
    {
        $n = Str::lower($name);
        $n = preg_replace('/^(pt|cv)\.?\s+/', '', $n);
        $n = preg_replace('/\b(tbk)\b/', '', $n);

        return preg_replace('/[^a-z0-9]/', '', $n);
    }

    private function freeCode(string $name): string
    {
        $base = Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', preg_replace('/^(PT|CV)\.?\s+/i', '', $name)), 0, 3)) ?: 'SUP';
        $code = $base;
        for ($i = 2; Supplier::where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return $code;
    }

    private function product(array $l, User $user): Product
    {
        $part = trim((string) $l['part_no']);
        $desc = trim((string) $l['description']);
        if ($part === '' && ! SupplierPoParser::looksLikeService($desc) && $desc !== '') {
            // Goods typed without a part number: one product per description, flagged so ops add the real part no.
            $name = Str::limit($desc, 250, '');
            if ($p = Product::where('name', $name)->first()) {
                return $p;
            }
            $part = 'NOPN-'.Str::upper(Str::substr(md5(Str::lower($name)), 0, 8));
        }
        if ($part === '') {
            // Service or free-text line: one shared item, the line keeps the description.
            return Product::firstOrCreate(['part_no' => 'SVC-IMPORT'], [
                'name' => 'Jasa / item tanpa part number (impor)',
                'item_group' => 'service', 'uom' => 'Lot', 'pph23_applicable' => true,
                'category_id' => ProductCategory::where('code', 'professional_service')->value('id'),
                'needs_review' => true,
            ]);
        }
        if ($p = Product::findByPartNo($part)) {
            return $p;
        }

        $isService = SupplierPoParser::looksLikeService($desc);
        $isLicence = ! $isService && preg_match('/licen[cs]e|lisensi|subscription|annual|workplace|\bsaas\b/i', $desc);
        $category = ProductCategory::where('code', $isService ? 'maintenance' : ($isLicence ? 'software_license' : 'hardware'))->first();
        $brandName = $l['brand'] ?: $this->guessBrand($desc);
        $brand = $brandName ? Brand::firstOrCreate(['name' => $brandName]) : null;

        $product = Product::create([
            'part_no' => Str::limit($part, 100, ''),
            'name' => Str::limit($desc ?: $part, 250, ''),
            'brand_id' => $brand?->id,
            'category_id' => $category?->id,
            'item_group' => $isService ? 'service' : 'product',
            'is_serial_tracked' => ! $isService && ! $isLicence && (bool) $category?->serial_tracked_default,
            'pph23_applicable' => $isService,
            'uom' => 'Unit',
            'needs_review' => true,
        ]);
        AuditLog::record('product_auto_created', $product, null, ['part_no' => $part], 'From PO import');

        return $product;
    }

    private function guessBrand(string $desc): ?string
    {
        foreach (Brand::pluck('name') as $b) {
            if (preg_match('/\b'.preg_quote($b, '/').'\b/i', $desc)) {
                return $b;
            }
        }
        foreach (['Poly', 'Yealink', 'Logitech', 'Maxhub', 'Cisco', 'Jabra', 'Bosch', 'Shure', 'Sennheiser', 'Epson', 'Samsung', 'LG', 'Crestron', 'Extron', 'Biamp', 'QSC', 'Barco', 'Neat', 'Zoom', 'Microsoft', 'HP', 'Dell', 'Lenovo'] as $b) {
            if (preg_match('/\b'.preg_quote($b, '/').'\b/i', $desc)) {
                return $b;
            }
        }

        return null;
    }
}
