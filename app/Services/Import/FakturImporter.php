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
                if (preg_match('/\.xlsx?$/i', $name)) {
                    foreach ($this->listRows($path, $name) as $d) {
                        $this->addRow($batch, $d + $this->match($d), $name, $hash.':'.$d['faktur_no']);
                    }

                    continue;
                }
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

    private function addRow(ImportBatch $batch, array $d, string $name, string $hash): void
    {
        $cancelled = ! empty($d['status']) && ! in_array(strtoupper($d['status']), ['APPROVED', 'AMENDED'], true);
        $batch->rows()->create([
            'file_name' => $name, 'file_hash' => hash('sha256', $hash), 'number' => $d['faktur_no'], 'date' => $d['date'] ?? null,
            'supplier_name' => Str::limit($d['buyer_name'] ?? '', 250, '') ?: null, 'total' => $d['dpp'] ?? null,
            'warnings' => $d['warnings'], 'data' => $d,
            'status' => $cancelled ? 'skipped' : 'pending', 'reason' => $cancelled ? 'cancelled' : null,
        ]);
    }

    /**
     * Coretax "Faktur Keluaran" Excel export: one faktur per row (NPWP, name, code, number, date, status,
     * DPP, PPN, Referensi). It has no buyer address; the PDF does.
     */
    private function listRows(string $path, string $name): array
    {
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $rows = $reader->load($path)->getActiveSheet()->toArray(null, true, false, false);
        $head = array_map(fn ($h) => Str::lower(trim((string) $h)), array_shift($rows) ?? []);
        $col = function (string $pattern) use ($head) {
            foreach ($head as $i => $h) {
                if (preg_match($pattern, $h)) {
                    return $i;
                }
            }

            return null;
        };
        $c = ['npwp' => $col('/^npwp pembeli/'), 'name' => $col('/^nama pembeli/'), 'code' => $col('/^kode transaksi/'), 'no' => $col('/^nomor faktur/'),
            'date' => $col('/^tanggal faktur/'), 'status' => $col('/^status faktur/'), 'gross' => $col('/^harga jual/'), 'dpp' => $col('/^dpp nilai lain/'),
            'ppn' => $col('/^ppn$/'), 'ref' => $col('/^referensi/')];
        if ($c['no'] === null || $c['npwp'] === null) {
            throw new \RuntimeException('Not a Coretax faktur list (columns "Nomor Faktur Pajak" and "NPWP Pembeli" not found).');
        }
        $out = [];
        foreach ($rows as $r) {
            $no = preg_replace('/\D/', '', (string) ($r[$c['no']] ?? ''));
            if (strlen($no) !== 17) {
                continue;
            }
            $npwp = preg_replace('/\D/', '', (string) ($r[$c['npwp']] ?? ''));
            $date = (string) ($r[$c['date']] ?? '');
            $d = [
                'file' => $name, 'warnings' => [], 'source' => 'list',
                'faktur_no' => $no, 'faktur_code' => substr($no, 0, 2), 'revision' => (int) substr($no, 2, 2),
                'replacement' => (int) substr($no, 2, 2) > 0, 'series' => substr($no, 0, 2).substr($no, 4),
                'buyer_name' => trim((string) ($r[$c['name']] ?? '')),
                'buyer_npwp' => strlen($npwp) >= 15 ? $npwp : null,
                'date' => preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $date, $m) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : (is_numeric($date) ? \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $date)->format('Y-m-d') : null),
                'status' => $c['status'] !== null ? trim((string) $r[$c['status']]) : null,
                'gross' => $c['gross'] !== null ? (float) $r[$c['gross']] : null,
                'dpp' => $c['dpp'] !== null ? (float) $r[$c['dpp']] : null,
                'ppn' => $c['ppn'] !== null ? (float) $r[$c['ppn']] : null,
                'reference' => $c['ref'] !== null ? trim((string) $r[$c['ref']]) : null,
            ];
            if ($d['reference'] && ($inv = FakturPdfParser::invoiceNumber($d['reference'], $d['date']))) {
                $d['invoice_number'] = $inv;
            }
            $out[] = $d;
        }

        return $out;
    }

    /** Which invoice and customer a faktur belongs to, and what would change on the customer. */
    private function match(array $d): array
    {
        $inv = ! empty($d['invoice_number']) ? Invoice::where('type', str_contains($d['invoice_number'], '/PI-') ? 'proforma' : 'invoice')->where('number', $d['invoice_number'])->first() : null;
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
            // Highest revision; a PDF beats the Excel list because it also has the buyer address.
            $keep = $group->sortByDesc(fn ($r) => sprintf('%02d-%d', $r->data['revision'] ?? 0, ($r->data['source'] ?? 'pdf') === 'pdf' ? 1 : 0))->first();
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
                // The list export has no NITKU: head office = NPWP + 000000, unless one is known already.
                'id_tku' => $d['buyer_nitku'] ?? ($customer->id_tku ? null : (strlen($d['buyer_npwp'] ?? '') === 16 ? $d['buyer_npwp'].'000000' : null)),
                'tax_address' => $d['buyer_address'] ?? null,
                'email' => $customer->email ?: ($d['buyer_email'] ?? null),
            ]));
            if (($d['faktur_code'] ?? '') === '03' && ! $customer->is_wapu) {
                $customer->update(['is_wapu' => true]); // code 03 = buyer collects the PPN itself (WAPU)
            }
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

    /**
     * After missing invoices were imported: connect imported fakturs that had no invoice yet.
     * A customer that the faktur import created for it is merged into the invoice's customer.
     *
     * @return array{linked:int, merged:int}
     */
    public function relink(ImportBatch $batch, User $user): array
    {
        $linked = $merged = 0;
        $merger = app(\App\Services\CustomerMerger::class);
        foreach ($batch->rows()->where('status', 'imported')->get() as $row) {
            $d = $row->data;
            if (! empty($d['invoice_id']) || empty($d['invoice_number'])) {
                continue;
            }
            $m = $this->match($d);
            if (! $m['invoice_id'] || ! ($inv = Invoice::find($m['invoice_id']))) {
                continue;
            }
            DB::transaction(function () use ($row, $d, $inv, $merger, &$linked, &$merged) {
                $inv->update(['faktur_no' => $d['faktur_no'], 'faktur_code' => $d['faktur_code'], 'faktur_date' => $d['date'] ?? null,
                    'faktur_exported_at' => $inv->faktur_exported_at ?? now()]);
                $old = ! empty($d['customer_id']) ? Customer::find($d['customer_id']) : null;
                if ($old && $old->id !== $inv->customer_id) {
                    $createdByFaktur = AuditLog::where('event', 'customer_auto_created')->where('auditable_type', $old->getMorphClass())->where('auditable_id', $old->id)
                        ->where('note', 'like', '%faktur%')->exists();
                    if ($createdByFaktur) {
                        $merger->merge($old, $inv->customer);
                        $merged++;
                    }
                }
                $d['invoice_id'] = $inv->id;
                $d['customer_id'] = $inv->customer_id;
                $row->update(['data' => $d]);
                $linked++;
            });
        }

        return ['linked' => $linked, 'merged' => $merged];
    }
}
