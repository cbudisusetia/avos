<?php

namespace App\Services\Import;

use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;

/**
 * Customer PO copies (PDF/JPG in each customer's own format). They are not turned into orders:
 * each file is matched by PO number (file name + PDF text) to a customer PO in AVOS, or to imported
 * invoices that name the PO ("PO customer: X"), and attached there so it shows in the billing pack.
 */
class CustomerPoFileImporter
{
    public const EXT = 'pdf|jpe?g|png';

    private ?Collection $known = null;

    public function stage(array $files, User $user, string $source = 'upload'): ImportBatch
    {
        $batch = ImportBatch::create(['kind' => 'customer_po', 'source' => $source, 'created_by' => $user->id]);
        foreach ($files as $path => $name) {
            $hash = hash_file('sha256', $path);
            $ext = Str::lower(pathinfo($name, PATHINFO_EXTENSION));
            $stored = 'po-copies/'.now()->format('Y/m').'/'.Str::random(20).'.'.$ext;
            Storage::disk('local')->put($stored, file_get_contents($path));
            $text = '';
            if ($ext === 'pdf') {
                try {
                    $text = Str::limit((new Parser)->parseFile($path)->getText(), 60000, '');
                } catch (\Throwable) {
                    $text = '';
                }
            }
            $d = ['path' => $stored, 'mime' => $ext === 'pdf' ? 'application/pdf' : 'image/'.($ext === 'png' ? 'png' : 'jpeg'),
                'size' => filesize($path), 'text' => $text !== '' ? Str::limit(preg_replace('/\s+/', ' ', $text), 4000, '') : null];
            $this->addMatch($d, $name, $text);
            $dup = ImportRow::where('file_hash', $hash)->whereHas('batch', fn ($q) => $q->where('kind', 'customer_po'))->where('status', 'imported')->exists();
            $batch->rows()->create([
                'file_name' => $name, 'file_hash' => $hash, 'number' => $d['po_no'] ?? null, 'supplier_name' => $d['customer_name'] ?? null,
                'warnings' => $d['warnings'], 'data' => $d,
                'status' => $dup ? 'skipped' : 'pending', 'reason' => $dup ? 'exists' : (empty($d['targets']) ? 'unmatched' : null),
            ]);
        }

        return $batch;
    }

    /** Try again, e.g. after the invoice import, or with a PO number typed by the user. */
    public function rematch(ImportRow $row, ?string $poNo = null): void
    {
        $d = $row->data;
        $this->known = null;
        $this->addMatch($d, $row->file_name, (string) ($d['text'] ?? ''), $poNo);
        $row->update(['data' => $d, 'number' => $d['po_no'] ?? null, 'supplier_name' => $d['customer_name'] ?? null, 'warnings' => $d['warnings'],
            'reason' => empty($d['targets']) ? 'unmatched' : null]);
    }

    public function confirm(ImportRow $row, User $user): void
    {
        $d = $row->data;
        if ($row->status !== 'pending') {
            return;
        }
        if (empty($d['targets'])) {
            throw ValidationException::withMessages(['row' => __('No customer PO or invoice in AVOS matches this file yet.')]);
        }
        foreach ($d['targets'] as $t) {
            $model = $t['type'] === 'order' ? SalesOrder::find($t['id']) : Invoice::find($t['id']);
            if ($model && ! $model->attachments()->where('category', 'customer_po')->where('original_name', $row->file_name)->exists()) {
                $model->attachments()->create(['category' => 'customer_po', 'original_name' => $row->file_name, 'disk' => 'local',
                    'path' => $d['path'], 'mime' => $d['mime'], 'size' => $d['size'], 'uploaded_by' => $user->id]);
            }
        }
        $row->update(['status' => 'imported', 'decided_by' => $user->id]);
    }

    public function skip(ImportRow $row, User $user): void
    {
        if ($row->status !== 'imported') {
            $row->update(['status' => 'skipped', 'reason' => $row->reason === 'exists' ? 'exists' : 'manual', 'decided_by' => $user->id]);
        }
    }

    public function restore(ImportRow $row): void
    {
        if ($row->status === 'skipped') {
            $row->update(['status' => 'pending', 'reason' => empty($row->data['targets']) ? 'unmatched' : null]);
        }
    }

    private function addMatch(array &$d, string $name, string $text, ?string $typed = null): void
    {
        $d['warnings'] = [];
        $d['targets'] = [];
        $d['po_no'] = null;
        $d['customer_name'] = null;
        $hay = self::norm($name.' '.$text);
        $best = null;
        foreach ($this->known() as $key => $hit) {
            $ok = $typed !== null ? $key === self::norm($typed) : str_contains($hay, $key);
            if ($ok && (! $best || strlen($key) > strlen($best))) {
                $best = $key;
            }
        }
        if ($best === null) {
            if ($typed !== null) {
                $d['warnings'][] = __('PO no. :no is not in AVOS.', ['no' => $typed]);
            } elseif ($text === '' && ! preg_match('/\.pdf$/i', $name)) {
                $d['warnings'][] = __('Image file: only the file name was checked.');
            }

            return;
        }
        $hit = $this->known()[$best];
        $d['po_no'] = $hit['po_no'];
        $d['customer_name'] = $hit['customer'];
        $d['targets'] = $hit['targets'];
    }

    /** norm(PO no.) => [po_no, customer, targets[]] from customer POs and invoice notes. */
    private function known(): Collection
    {
        if ($this->known) {
            return $this->known;
        }
        $map = collect();
        $add = function (string $po, ?string $customer, array $target) use ($map) {
            $key = self::norm($po);
            // Short or purely numeric numbers ("1234") would match anything: need 6+ characters.
            if (strlen($key) < 6) {
                return;
            }
            $cur = $map->get($key, ['po_no' => trim($po), 'customer' => $customer, 'targets' => []]);
            $cur['targets'][] = $target;
            $map->put($key, $cur);
        };
        SalesOrder::where('status', '!=', 'cancelled')->with('customer:id,name')->get(['id', 'customer_po_no', 'customer_id', 'number'])
            ->each(fn ($o) => $add($o->customer_po_no, $o->customer?->name, ['type' => 'order', 'id' => $o->id, 'label' => $o->customer_po_no]));
        Invoice::whereNull('sales_order_id')->where('notes', 'like', '%PO customer:%')->with('customer:id,name')->get(['id', 'number', 'notes', 'customer_id'])
            ->each(function ($i) use ($add) {
                if (preg_match('/PO customer:\s*([^\n\r]+)/i', (string) $i->notes, $m)) {
                    foreach (preg_split('/\s*[;,&]\s*|\s+dan\s+/i', trim($m[1])) as $po) {
                        $add($po, $i->customer?->name, ['type' => 'invoice', 'id' => $i->id, 'label' => $i->number]);
                    }
                }
            });

        return $this->known = $map;
    }

    public static function norm(string $s): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper($s));
    }
}
