<?php

namespace App\Services\Import;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\DocumentSequence;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Customer invoices from Excel (Chris, 2026-12-19): only real invoices are imported; a file is a
 * proforma when its title says "PROFORMA INVOICE" (or, without a title, its name has ProINV/Pro-INV).
 * PDFs are ignored because the same invoice is in Excel. Imported invoices are history (paid)
 * unless ticked "not paid yet", which makes them open receivables with reminders.
 */
class CustomerInvoiceImporter
{
    public function __construct(private CustomerInvoiceParser $parser) {}

    /** @param array<string,string> $files path => original name */
    public function stage(array $files, User $user, string $source = 'upload'): ImportBatch
    {
        $batch = ImportBatch::create(['kind' => 'customer_invoice', 'source' => $source, 'created_by' => $user->id]);
        foreach ($files as $path => $name) {
            $hash = hash_file('sha256', $path);
            try {
                $d = $this->parser->parse($path, $name);
                $batch->rows()->create([
                    'file_name' => $name, 'file_hash' => $hash,
                    'number' => $d['number'] && preg_match('#^\d+/INV-AVT/#', $d['number']) ? $d['number'] : null,
                    'date' => $d['date'], 'supplier_name' => Str::limit($d['bill_to'][0] ?? '', 250, '') ?: null,
                    'total' => $this->amountDue($d), 'warnings' => $d['is_proforma'] ? [] : $d['warnings'], 'data' => $d,
                ]);
            } catch (\Throwable $e) {
                $batch->rows()->create(['file_name' => $name, 'file_hash' => $hash, 'status' => 'error', 'reason' => 'unreadable',
                    'warnings' => [Str::limit($e->getMessage(), 250)]]);
            }
        }
        $this->classify($batch);

        return $batch;
    }

    private function amountDue(array $d): ?float
    {
        if ($d['balance'] !== null && $this->isSettlement($d)) {
            return $d['balance'];
        }

        return $d['dp_amount'] ?? $d['total'];
    }

    private function isSettlement(array $d): bool
    {
        return $d['dp_amount'] !== null && $d['balance'] !== null && (bool) preg_match('/pelunasan|\bPL\b|final/i', $d['file']);
    }

    public function classify(ImportBatch $batch): void
    {
        // Originals before "- Copy" / "(2)" files, so an identical copy is the one set aside.
        $rows = $batch->rows()->where('status', 'pending')->get()
            ->sortBy(fn ($r) => (preg_match('/copy|\(\d\)/i', $r->file_name) ? '1' : '0').$r->file_name);
        $existing = Invoice::where('type', 'invoice')->whereIn('number', $rows->pluck('number')->filter())->pluck('number')->all();
        $seen = [];
        foreach ($rows as $row) {
            $reason = match (true) {
                (bool) ($row->data['is_proforma'] ?? false) => 'proforma',
                (bool) ($row->data['cancelled'] ?? false) => 'cancelled',
                isset($seen[$row->file_hash]) => 'duplicate_file',
                ! $row->number => 'unnumbered',
                in_array($row->number, $existing, true) => 'exists',
                default => null,
            };
            $seen[$row->file_hash] = true;
            if ($reason) {
                $row->update(['status' => 'skipped', 'reason' => $reason]);
            }
        }

        // Copies of one invoice ("(2)", "- Copy", rev N): keep one. Different amounts or customers: a person decides.
        foreach ($batch->rows()->where('status', 'pending')->get()->groupBy('number') as $group) {
            if ($group->count() < 2) {
                continue;
            }
            $same = $group->map(fn ($r) => Str::lower(preg_replace('/\W/', '', (string) $r->supplier_name)).'|'.round((float) $r->total))->unique()->count() === 1;
            $keep = $group->sortByDesc(fn ($r) => sprintf('%03d-%d', $r->data['revision'] ?? 0, preg_match('/copy|\(\d\)/i', $r->file_name) ? 0 : 1))->first();
            foreach ($group as $r) {
                if ($r->id === $keep->id) {
                    continue;
                }
                if ($same || ($r->data['revision'] ?? 0) < ($keep->data['revision'] ?? 0)) {
                    $r->update(['status' => 'skipped', 'reason' => 'superseded']);
                } else {
                    foreach ([$r, $keep] as $x) {
                        $x->update(['warnings' => array_values(array_unique(array_merge($x->warnings ?? [], ['Another file has the same invoice number with a different customer or amount.'])))]);
                    }
                }
            }
        }
    }

    /** Create the invoice. $open = not fully paid yet (becomes a receivable). */
    public function confirm(ImportRow $row, User $user, bool $open = false): Invoice
    {
        if ($row->status === 'imported') {
            throw ValidationException::withMessages(['row' => __('This file is already imported.')]);
        }
        $d = $row->data ?? [];
        if ($row->status === 'error' || empty($d['lines'])) {
            throw ValidationException::withMessages(['row' => __('This file has no lines to import.')]);
        }
        if (! empty($d['is_proforma'])) {
            throw ValidationException::withMessages(['row' => __('Proforma invoices are not imported.')]);
        }
        if ($row->number && Invoice::where('type', 'invoice')->where('number', $row->number)->exists()) {
            throw ValidationException::withMessages(['row' => __('Invoice :no is already in AVOS.', ['no' => $row->number])]);
        }

        return DB::transaction(function () use ($row, $d, $user, $open) {
            $customer = $this->customer($d);
            $date = $d['date'] ?? $row->created_at->toDateString();
            $lines = [];
            foreach ($d['lines'] as $i => $l) {
                $isService = SupplierPoParser::looksLikeService($l['description'].' '.$l['part_no']);
                $product = $l['part_no'] ? Product::findByPartNo($l['part_no']) : null;
                $lines[] = [
                    'sort' => $i, 'product_id' => $product?->id, 'item_group' => $product?->item_group ?? ($isService ? 'service' : 'product'),
                    'part_no' => $l['part_no'] ? Str::limit($l['part_no'], 100, '') : null, 'description' => Str::limit($l['description'] ?: ($l['part_no'] ?? '-'), 2000, ''),
                    'qty' => $l['qty'], 'unit_price' => $l['unit_price'], 'line_total' => $l['line_total'],
                    'pph23_applicable' => $product ? (bool) $product->pph23_applicable : $isService,
                ];
            }
            $product = collect($lines)->where('item_group', 'product')->sum('line_total');
            $service = collect($lines)->where('item_group', 'service')->sum('line_total');
            $gross = $product + $service;
            $sub = (float) ($d['subtotal'] ?? $gross);
            $ppnFull = (float) ($d['ppn'] ?? round($sub * 0.11));
            $pct = (float) ($d['dp_pct'] ?? 0) / 100;
            $kind = 'regular';
            $dpDeduction = 0;
            if ($d['dp_amount'] !== null && $this->isSettlement($d)) {
                $kind = 'final';
                $dpDeduction = round($sub * $pct, 2);
                $dpp = $sub - $dpDeduction;
                $ppn = round($ppnFull * (1 - $pct), 2);
                $total = (float) $d['balance'];
            } elseif ($d['dp_amount'] !== null) {
                $kind = 'down_payment';
                $dpp = round($sub * $pct, 2);
                $ppn = round($ppnFull * $pct, 2);
                $total = (float) $d['dp_amount'];
                $first = $lines[0]['description'];
                $lines = [['sort' => 0, 'item_group' => $service > $product ? 'service' : 'product', 'part_no' => null,
                    'description' => Str::limit('DP '.+($pct * 100).'% · '.$first.(count($d['lines']) > 1 ? ' (+'.(count($d['lines']) - 1).')' : ''), 2000, ''),
                    'qty' => 1, 'unit_price' => $dpp, 'line_total' => $dpp, 'pph23_applicable' => false]];
            } else {
                $dpp = $sub;
                $ppn = $ppnFull;
                $total = (float) ($d['total'] ?? $sub + $ppnFull);
            }
            $share = fn ($part) => $gross > 0 ? $dpp * $part / $gross : 0;
            $pph23 = $customer->withholds_pph23 && $kind !== 'down_payment' ? round($share($service) * 0.02) : 0;
            $expected = $total - $pph23;
            $termDays = $this->termDays($d['payment_terms']);

            $inv = Invoice::create([
                'type' => 'invoice', 'kind' => $kind, 'number' => $row->number, 'customer_id' => $customer->id,
                'date' => $date, 'due_date' => \Illuminate\Support\Carbon::parse($date)->addDays($termDays),
                'status' => $open ? 'issued' : 'paid',
                'bill_to' => ['name' => $d['bill_to'][0] ?? $customer->name, 'address' => implode("\n", array_slice($d['bill_to'], 1)), 'attn' => $d['bill_attn'], 'contact' => $d['bill_contact']],
                'deliver_to' => ['name' => $d['deliver_to'][0] ?? null, 'address' => implode("\n", array_slice($d['deliver_to'], 1)), 'attn' => $d['deliver_attn']],
                'subtotal_product' => $kind === 'down_payment' ? ($lines[0]['item_group'] === 'product' ? $dpp : 0) : $product,
                'subtotal_service' => $kind === 'down_payment' ? ($lines[0]['item_group'] === 'service' ? $dpp : 0) : $service,
                'dp_deduction' => $dpDeduction, 'dpp' => $dpp, 'dpp_other' => round($dpp * 11 / 12, 2), 'ppn_rate' => 11, 'ppn' => $ppn,
                'total' => $total, 'pph23' => $pph23, 'expected_payment' => $expected, 'paid_amount' => $open ? 0 : $expected,
                'meterai_needed' => $total > 5000000, 'issue_faktur' => true, 'faktur_code' => $customer->is_wapu ? '03' : '04',
                'faktur_exported_at' => now(), // history: faktur already made outside AVOS, keep it out of the Coretax export
                'notes' => trim(implode("\n", array_filter([
                    $d['customer_po'] ? 'PO customer: '.$d['customer_po'] : null,
                    $d['sales_rep'] ? 'Sales: '.$d['sales_rep'] : null,
                    $d['payment_terms'] ? 'Termin: '.$d['payment_terms'] : null,
                    __('Imported from Excel').': '.$row->file_name,
                ]))),
                'created_by' => $user->id,
            ]);
            foreach ($lines as $l) {
                $inv->lines()->create($l);
            }
            if ($open && $pph23 > 0) {
                $inv->withholdings()->create(['tax_type' => 'pph23', 'amount' => $pph23]);
            }
            if ($row->number) {
                $this->bumpSequence($row->number);
            }
            $row->update(['status' => 'imported', 'reason' => null, 'purchase_order_id' => null, 'decided_by' => $user->id,
                'data' => array_merge($d, ['invoice_id' => $inv->id])]);
            AuditLog::record('invoice_imported', $inv, null, ['file' => $row->file_name, 'open' => $open]);

            return $inv;
        });
    }

    private function termDays(?string $t): int
    {
        if ($t && preg_match('/(\d+)\s*(days|hari)/i', $t, $m)) {
            return (int) $m[1];
        }

        return 0; // before delivery / cash / on receipt
    }

    private function bumpSequence(string $number): void
    {
        if (! preg_match('#^(\d+)/INV-AVT/([IVX]+)/(\d{4})$#', $number, $m)) {
            return;
        }
        $month = array_search($m[2], ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'], true);
        if (! $month) {
            return;
        }
        $seq = DocumentSequence::firstOrCreate(['doc_type' => 'INV', 'year' => (int) $m[3], 'month' => $month], ['last_number' => 0]);
        if ($seq->last_number < (int) $m[1]) {
            $seq->update(['last_number' => (int) $m[1]]);
        }
    }

    private function customer(array $d): Customer
    {
        $name = trim((string) ($d['bill_to'][0] ?? '')) ?: __('Unknown customer');
        $key = $this->key($name);
        if ($c = Customer::all()->first(fn ($c) => $this->key($c->name) === $key)) {
            return $c;
        }
        $contact = (string) $d['bill_contact'];
        $c = Customer::create([
            'code' => $this->code($name), 'name' => Str::limit($name, 250, ''),
            'tax_address' => implode("\n", array_slice($d['bill_to'], 1)) ?: null,
            'email' => str_contains($contact, '@') ? Str::limit($contact, 250, '') : null,
            'phone' => $contact !== '' && ! str_contains($contact, '@') ? Str::limit($contact, 50, '') : null,
            'type' => preg_match('/BPJS|kementerian|dinas|pemerintah|\bBUMN\b|persero/i', $name) ? 'government' : 'end_user',
            'payment_term_days' => $this->termDays($d['payment_terms']),
            'notes' => __('Created by Excel import, please check.'),
        ]);
        AuditLog::record('customer_auto_created', $c, null, ['name' => $name], 'From invoice import');

        return $c;
    }

    private function key(string $name): string
    {
        $n = Str::lower($name);
        $n = preg_replace('/^(pt|cv)\.?\s+/', '', $n);

        return preg_replace('/[^a-z0-9]/', '', preg_replace('/\b(tbk|persero)\b/', '', $n));
    }

    private function code(string $name): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/^(PT|CV)\.?\s+/i', '', preg_replace('/[^A-Za-z ]/', ' ', $name))));
        $base = Str::upper(count($words) > 1 ? implode('', array_map(fn ($w) => $w[0] ?? '', array_slice($words, 0, 4))) : Str::substr($words[0] ?? 'CUS', 0, 4)) ?: 'CUS';
        $code = $base;
        for ($i = 2; Customer::where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return $code;
    }
}
