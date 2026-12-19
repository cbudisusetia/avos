<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Services\Import\CustomerPoFileImporter;
use App\Services\Import\CustomerInvoiceImporter;
use App\Services\Import\OpeningStockImporter;
use App\Services\Import\ProjectImporter;
use App\Services\Import\SupplierPoImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ImportController extends Controller
{
    public function __construct(private SupplierPoImporter $importer) {}

    public function index()
    {
        $batches = ImportBatch::with('creator')->withCount([
            'rows',
            'rows as pending_count' => fn ($q) => $q->where('status', 'pending'),
            'rows as imported_count' => fn ($q) => $q->where('status', 'imported'),
            'rows as skipped_count' => fn ($q) => $q->whereIn('status', ['skipped', 'error']),
        ])->latest()->paginate(20);

        return view('imports.index', compact('batches'));
    }

    /** Upload several .xlsx files, or one .zip of a whole folder (shared hosting allows ~20 files per upload). */
    public function store(Request $request)
    {
        $request->validate([
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'max:51200', 'mimes:xlsx,xls,zip,pdf,jpg,jpeg,png'],
            'kind' => ['nullable', 'in:supplier_po,customer_invoice,project,faktur,customer_po'],
        ]);
        $tmp = storage_path('app/import-tmp/'.Str::random(12));
        File::ensureDirectoryExists($tmp);
        $files = [];
        try {
            foreach ($request->file('files') as $upload) {
                $name = $upload->getClientOriginalName();
                if (Str::lower($upload->getClientOriginalExtension()) === 'zip') {
                    $files += $this->unzip($upload->getRealPath(), $tmp, match ($request->input('kind')) { 'faktur' => '(?:pdf|xlsx?)', 'customer_po' => '(?:'.CustomerPoFileImporter::EXT.')', default => 'xlsx?' });
                } else {
                    $path = $tmp.'/'.count($files).'.'.Str::lower($upload->getClientOriginalExtension());
                    copy($upload->getRealPath(), $path);
                    $files[$path] = $name;
                }
            }
            if (! $files) {
                throw ValidationException::withMessages(['files' => __('No Excel files found in the upload.')]);
            }
            $batch = match ($request->input('kind')) {
                'customer_invoice' => app(CustomerInvoiceImporter::class)->stage($files, $request->user()),
                'project' => app(ProjectImporter::class)->stage($files, $request->user()),
                'faktur' => app(\App\Services\Import\FakturImporter::class)->stage($files, $request->user()),
                'customer_po' => app(CustomerPoFileImporter::class)->stage($files, $request->user()),
                default => $this->importer->stage($files, $request->user()),
            };
        } finally {
            File::deleteDirectory($tmp); // the Excel files are not kept; the parsed data is
        }

        return redirect()->route('imports.show', $batch)->with('status', __(':n file(s) read. Check them, then import.', ['n' => count($files)]));
    }

    public function unpaid(Request $request)
    {
        $request->validate(['unpaid' => ['nullable', 'string', 'max:20000']]);
        \App\Models\Setting::put('import_unpaid_invoices', (string) $request->input('unpaid'));
        // Invoices already imported as paid history (no payment recorded) become open receivables.
        $reopened = 0;
        foreach (\App\Models\Invoice::where('type', 'invoice')->where('status', 'paid')->whereIn('number', CustomerInvoiceImporter::unpaidNumbers())->doesntHave('allocations')->get() as $inv) {
            $inv->update(['status' => 'issued', 'paid_amount' => 0]);
            if ($inv->pph23 > 0 && ! $inv->withholdings()->exists()) {
                $inv->withholdings()->create(['tax_type' => 'pph23', 'amount' => $inv->pph23]);
            }
            \App\Models\AuditLog::record('invoice_reopened', $inv, null, null, 'Listed as not paid yet under Data import');
            $reopened++;
        }

        return back()->with('status', __(':n unpaid invoice number(s) saved.', ['n' => count(CustomerInvoiceImporter::unpaidNumbers())]).($reopened ? ' '.__(':n imported invoice(s) changed to not paid.', ['n' => $reopened]) : ''));
    }

    /** Opening stock: the opname sheet plus (optionally) the Accurate inventory valuation export. */
    public function storeStock(Request $request, OpeningStockImporter $stock)
    {
        $request->validate([
            'opname' => ['required', 'file', 'max:20480', 'mimes:xlsx,xls'],
            'valuation' => ['nullable', 'file', 'max:20480', 'mimes:xlsx,xls'],
        ]);
        $op = $request->file('opname');
        $val = $request->file('valuation');
        $batch = $stock->stage($op->getRealPath(), $val?->getRealPath(), $request->user(),
            ['opname' => $op->getClientOriginalName(), 'valuation' => $val?->getClientOriginalName()]);

        return redirect()->route('imports.show', $batch)->with('status', __('Stock files read. Check the lines, then book them as opening stock.'));
    }

    private function unzip(string $zipPath, string $tmp, string $ext = 'xlsx?'): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages(['files' => __('The zip file cannot be opened.')]);
        }
        $files = [];
        for ($i = 0; $i < $zip->numFiles && $i < 2000; $i++) {
            $entry = $zip->getNameIndex($i);
            $base = basename($entry);
            if (! preg_match('/\.'.$ext.'$/i', $base) || str_starts_with($base, '~$') || str_starts_with($entry, '__MACOSX')) {
                continue;
            }
            $path = $tmp.'/z'.$i.'.'.Str::lower(pathinfo($base, PATHINFO_EXTENSION));
            file_put_contents($path, $zip->getFromIndex($i)); // never extract with the entry's own path
            $files[$path] = $base;
        }
        $zip->close();

        return $files;
    }

    /** Remove a batch nothing was imported from (e.g. a folder read twice by mistake). */
    public function destroy(ImportBatch $batch)
    {
        abort_if($batch->rows()->where('status', 'imported')->exists(), 422, __('This import already has imported rows and cannot be deleted.'));
        $batch->rows()->delete();
        $batch->delete();
        \App\Models\AuditLog::record('import_deleted', $batch, null, null, 'Import #'.$batch->id.' deleted');

        return redirect()->route('imports.index')->with('status', __('Import #:id deleted.', ['id' => $batch->id]));
    }

    public function show(Request $request, ImportBatch $batch)
    {
        $tab = $request->query('tab', 'pending');
        $counts = $batch->rows()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $rows = $batch->rows()
            ->when($tab === 'skipped', fn ($q) => $q->whereIn('status', ['skipped', 'error']), fn ($q) => $q->where('status', $tab))
            ->when($batch->kind === 'opening_stock', fn ($q) => $q->orderBy('id'), fn ($q) => $q->orderBy('date')->orderBy('number'))->get();

        $numbers = $tab === 'pending' ? $rows->pluck('number')->filter() : collect();
        $taken = match ($batch->kind) {
            'supplier_po' => \App\Models\PurchaseOrder::whereIn('number', $numbers)->pluck('number')->all(),
            'customer_invoice' => \App\Models\Invoice::where('type', 'invoice')->whereIn('number', $numbers)->pluck('number')->all(),
            default => [],
        };

        return view(match ($batch->kind) { 'opening_stock' => 'imports.stock', 'customer_po' => 'imports.po-copies', default => 'imports.show' }, compact('batch', 'rows', 'tab', 'counts', 'taken'));
    }

    public function row(ImportRow $row)
    {
        if ($row->batch->kind === 'project') {
            return view('imports.project', ['row' => $row, 'd' => $row->data ?? [], 'o' => $row->data['options'] ?? []]);
        }
        if ($row->batch->kind === 'customer_po') {
            abort_unless(\Illuminate\Support\Facades\Storage::disk('local')->exists($row->data['path'] ?? ''), 404);

            return \Illuminate\Support\Facades\Storage::disk('local')->response($row->data['path'], $row->file_name, ['Content-Type' => $row->data['mime']]);
        }

        return view('imports.row', ['row' => $row, 'd' => $row->data ?? []]);
    }

    /** Project import settings (customer per customer PO, end user, status, terms); optionally import right away. */
    public function options(Request $request, ImportRow $row, ProjectImporter $projects)
    {
        abort_unless($row->batch->kind === 'project' && $row->status === 'pending', 404);
        $o = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'customer' => ['required', 'string', 'max:250'],
            'end_user' => ['nullable', 'string', 'max:250'],
            'status' => ['required', 'in:'.implode(',', ProjectImporter::STATUSES)],
            'bast_date' => ['nullable', 'date', 'required_if:status,bast_signed,closed'],
            'dp_pct' => ['nullable', 'numeric', 'min:0', 'max:99'],
            'trigger' => ['required', 'in:do,bast'],
            'days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'groups' => ['array'],
            'groups.*.customer' => ['nullable', 'string', 'max:250'],
            'groups.*.po_no' => ['required', 'string', 'max:100'],
            'groups.*.po_date' => ['nullable', 'date'],
            'extra_invoices' => ['nullable', 'string', 'max:500'],
        ]);
        // Group keys are the site labels from the file; the form sends them by position.
        $keys = array_keys($row->data['options']['groups'] ?? []);
        $o['groups'] = collect($o['groups'] ?? [])->mapWithKeys(fn ($g, $i) => [$keys[$i] ?? $i => $g])->all();
        $projects->saveOptions($row, $o);
        if ($request->boolean('import')) {
            $project = $projects->confirm($row->fresh(), $request->user());

            return redirect()->route('projects.show', $project)->with('status', __('Project :c imported.', ['c' => $project->code]));
        }

        return back()->with('status', __('Saved.'));
    }

    /** Import the ticked rows; the ones ticked "still open" become active POs. */
    public function confirm(Request $request, ImportBatch $batch)
    {
        $data = $request->validate([
            'rows' => ['required', 'array'],
            'rows.*' => ['integer'],
            'open' => ['array'],
            'open.*' => ['integer'],
            'date' => ['nullable', 'date'],
        ]);
        if ($batch->kind === 'opening_stock') {
            $n = app(OpeningStockImporter::class)->confirm($batch, array_map('intval', $data['rows']), $request->user(), $request->input('date'));

            return back()->with('status', __(':n stock line(s) booked as opening stock.', ['n' => $n]));
        }
        $open = array_map('intval', $data['open'] ?? []);
        $done = 0;
        $errors = [];
        $importer = match ($batch->kind) {
            'customer_invoice' => app(CustomerInvoiceImporter::class),
            'project' => app(ProjectImporter::class),
            'faktur' => app(\App\Services\Import\FakturImporter::class),
            'customer_po' => app(CustomerPoFileImporter::class),
            default => $this->importer,
        };
        foreach ($batch->rows()->whereIn('id', $data['rows'])->whereIn('status', ['pending', 'skipped'])->get() as $row) {
            try {
                in_array($batch->kind, ['project', 'faktur', 'customer_po'], true) ? $importer->confirm($row, $request->user()) : $importer->confirm($row, $request->user(), in_array($row->id, $open, true));
                $done++;
            } catch (ValidationException $e) {
                $errors[] = $row->file_name.': '.collect($e->errors())->flatten()->first();
            }
        }

        $back = back()->with('status', match ($batch->kind) {
            'customer_invoice' => __(':n invoice(s) imported.', ['n' => $done]),
            'project' => __(':n project(s) imported.', ['n' => $done]),
            'faktur' => __(':n faktur(s) imported: customer tax data updated.', ['n' => $done]),
            'customer_po' => __(':n PO copy file(s) attached.', ['n' => $done]),
            default => __(':n PO(s) imported.', ['n' => $done]),
        });

        return $errors ? $back->withErrors(['rows' => implode(' | ', $errors)]) : $back;
    }

    public function skip(Request $request, ImportRow $row)
    {
        ($row->batch->kind === 'customer_po' ? app(CustomerPoFileImporter::class) : $this->importer)->skip($row, $request->user());

        return back();
    }

    /** PO number used twice by mistake: keep this file under a -B/-C suffix. */
    public function renumber(ImportRow $row)
    {
        $importer = match ($row->batch->kind) {
            'supplier_po' => $this->importer,
            'customer_invoice' => app(CustomerInvoiceImporter::class),
            default => abort(404),
        };
        $number = $importer->renumber($row);
        \App\Models\AuditLog::record('import_renumbered', $row, null, ['number' => $number], 'Number used twice; file kept as '.$number);

        return back()->with('status', __('File will be imported as :no. Tick it and import.', ['no' => $number]));
    }

    public function restore(ImportRow $row)
    {
        ($row->batch->kind === 'customer_po' ? app(CustomerPoFileImporter::class) : $this->importer)->restore($row);

        return back();
    }

    /** Project import with a wrong customer or terms: take it back while the project is still untouched. */
    public function undoProject(Request $request, ImportRow $row, ProjectImporter $projects)
    {
        abort_unless($row->batch->kind === 'project', 404);
        $projects->undo($row, $request->user());

        return redirect()->route('imports.row', $row)->with('status', __('Project import undone. Correct the settings and import again.'));
    }

    /** Faktur batch: connect fakturs to invoices imported after it (merges customers the faktur import created). */
    public function relink(Request $request, ImportBatch $batch)
    {
        abort_unless($batch->kind === 'faktur', 404);
        $r = app(\App\Services\Import\FakturImporter::class)->relink($batch, $request->user());

        return back()->with('status', __(':n faktur(s) connected to their invoice, :m duplicate customer(s) merged.', ['n' => $r['linked'], 'm' => $r['merged']]));
    }

    /** Customer PO copies: match again (after the invoice import) or with a PO number typed by the user. */
    public function rematch(Request $request, ImportBatch $batch)
    {
        abort_unless($batch->kind === 'customer_po', 404);
        $data = $request->validate(['row' => ['nullable', 'integer'], 'po_no' => ['nullable', 'string', 'max:100']]);
        $importer = app(CustomerPoFileImporter::class);
        $rows = $batch->rows()->where('status', 'pending')->when($data['row'] ?? null, fn ($q, $id) => $q->whereKey($id))->get();
        foreach ($rows as $row) {
            $importer->rematch($row, filled($data['po_no'] ?? null) ? $data['po_no'] : null);
        }

        return back()->with('status', __(':n of :total file(s) matched.', ['n' => $rows->filter(fn ($r) => ! empty($r->fresh()->data['targets']))->count(), 'total' => $rows->count()]));
    }
}
