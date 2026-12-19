<?php

namespace App\Services\Import;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Faktur Pajak PDFs from Coretax: fills the customer's tax identity (NPWP, NITKU, tax address) exactly as
 * DJP holds it, and records the faktur number and date on the AVOS invoice named in "Referensi".
 */
class FakturImporter
{
    use Concerns\MatchesCustomers;

    public function __construct(private FakturPdfParser $parser) {}

    public function stage(array $files, User $user, string $source = 'upload'): ImportBatch
    {
        $batch = ImportBatch::create(['kind' => 'faktur', 'source' => $source, 'created_by' => $user->id]);
        foreach ($files as $path => $name) {
            $hash = hash_file('sha256', $path);
            try {
                $d = $this->parser->parse($path, $name);
                $d += $this->match($d);
                $batch->rows()->create([
                    'file_name' => $name, 'file_hash' => $hash, 'number' => $d['faktur_no'] ?? null, 'date' => $d['date'] ?? null,
                    'supplier_name' => Str::limit($d['buyer_name'] ?? '', 250, '') ?: null, 'total' => $d['dpp'] ?? null,
                    'warnings' => $d['warnings'], 'data' => $d,
                    'status' => isset($d['error']) ? 'error' : 'pending', 'reason' => isset($d['error']) ? 'unreadable' : null,
                ]);
            } catch (\Throwable $e) {
                $batch->rows()->create(['file_name' => $name, 'file_hash' => $hash, 'status' => 'error', 'reason' => 'unreadable',
                    'warnings' => [Str::limit($e->getMessage(), 250)]]);
            }
        }
        $this->classify($batch);

        return $batch;
    }

    /** Which invoice and customer a faktur belongs to, and what would change on the customer. */
    private function match(array $d): array
    {
        $inv = ! empty($d['invoice_number']) ? Invoice::where('type', 'invoice')->where('number', $d['invoice_number'])->first() : null;
        $customer = $inv?->customer ?? (! empty($d['buyer_name']) ? $this->findCustomer($d['buyer_name']) : null);
        $warnings = [];
        if ($inv && $inv->faktur_no && $inv->faktur_no !== $d['faktur_no'] && substr(preg_replace('/\D/', '', $inv->faktur_no), 4) !== substr($d['faktur_no'] ?? '', 4)) {
            $warnings[] = 'The invoice already has another faktur number.';
        }

        return [
            'invoice_id' => $inv?->id, 'customer_id' => $customer?->id, 'customer_name' => $customer?->name,
            'warnings' => array_merge($d['warnings'] ?? [], $warnings),
        ];
    }

    /** A faktur and its replacements share a series: only the highest revision counts. Same file twice: skipped. */
    public function classify(ImportBatch $batch): void
    {
        $seen = [];
        foreach ($batch->rows()->where('status', 'pending')->orderBy('id')->get() as $row) {
            if (isset($seen[$row->file_hash])) {
                $row->update(['status' => 'skipped', 'reason' => 'duplicate_file']);
            }
            $seen[$row->file_hash] = true;
        }
        foreach ($batch->rows()->where('status', 'pending')->get()->groupBy(fn ($r) => $r->data['series'] ?? $r->id) as $group) {
            $keep = $group->sortByDesc(fn ($r) => $r->data['revision'] ?? 0)->first();
            foreach ($group as $r) {
                if ($r->id !== $keep->id) {
                    $r->update(['status' => 'skipped', 'reason' => 'superseded']);
                }
            }
        }
    }

    public function confirm(ImportRow $row, User $user): void
    {
        if ($row->status === 'imported') {
            throw ValidationException::withMessages(['row' => __('Already imported.')]);
        }
        $d = array_merge($row->data, $this->match($row->data)); // invoices or customers may have been added since
        if (empty($d['buyer_npwp']) && empty($d['buyer_nik'])) {
            throw ValidationException::withMessages(['row' => __('No NPWP or NIK in this faktur.')]);
        }

        DB::transaction(function () use ($row, $d, $user) {
            $customer = $d['customer_id'] ? Customer::find($d['customer_id']) : null;
            $customer ??= $this->findOrCreateCustomer($d['buyer_name'], [], 'faktur import');
            $before = $customer->only(['npwp', 'nik', 'id_tku', 'tax_address']);
            $customer->update(array_filter([
                'npwp' => $d['buyer_npwp'] ?? null,
                'nik' => $d['buyer_nik'] ?? null,
                'id_tku' => $d['buyer_nitku'] ?? null,
                'tax_address' => $d['buyer_address'] ?? null,
                'email' => $customer->email ?: ($d['buyer_email'] ?? null),
            ]));
            AuditLog::record('customer_tax_identity', $customer, $before, $customer->only(['npwp', 'nik', 'id_tku', 'tax_address']), 'From Coretax faktur '.$d['faktur_no']);

            if ($d['invoice_id'] && ($inv = Invoice::find($d['invoice_id']))) {
                $inv->update(['faktur_no' => $d['faktur_no'], 'faktur_code' => $d['faktur_code'], 'faktur_date' => $d['date'] ?? null,
                    'faktur_exported_at' => $inv->faktur_exported_at ?? now()]);
            }
            $data = $row->data;
            $data['customer_id'] = $customer->id;
            $data['invoice_id'] = $d['invoice_id'];
            $row->update(['status' => 'imported', 'decided_by' => $user->id, 'data' => $data]);
        });
    }
}
