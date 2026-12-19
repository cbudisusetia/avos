<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Services\Import\CustomerInvoiceImporter;
use App\Services\Import\OpeningStockImporter;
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
            'files.*' => ['file', 'max:51200', 'mimes:xlsx,xls,zip'],
            'kind' => ['nullable', 'in:supplier_po,customer_invoice'],
        ]);
        $tmp = storage_path('app/import-tmp/'.Str::random(12));
        File::ensureDirectoryExists($tmp);
        $files = [];
        try {
            foreach ($request->file('files') as $upload) {
                $name = $upload->getClientOriginalName();
                if (Str::lower($upload->getClientOriginalExtension()) === 'zip') {
                    $files += $this->unzip($upload->getRealPath(), $tmp);
                } else {
                    $path = $tmp.'/'.count($files).'.'.Str::lower($upload->getClientOriginalExtension());
                    copy($upload->getRealPath(), $path);
                    $files[$path] = $name;
                }
            }
            if (! $files) {
                throw ValidationException::withMessages(['files' => __('No Excel files found in the upload.')]);
            }
            $batch = $request->input('kind') === 'customer_invoice'
                ? app(CustomerInvoiceImporter::class)->stage($files, $request->user())
                : $this->importer->stage($files, $request->user());
        } finally {
            File::deleteDirectory($tmp); // the Excel files are not kept; the parsed data is
        }

        return redirect()->route('imports.show', $batch)->with('status', __(':n file(s) read. Check them, then import.', ['n' => count($files)]));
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

    private function unzip(string $zipPath, string $tmp): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw ValidationException::withMessages(['files' => __('The zip file cannot be opened.')]);
        }
        $files = [];
        for ($i = 0; $i < $zip->numFiles && $i < 2000; $i++) {
            $entry = $zip->getNameIndex($i);
            $base = basename($entry);
            if (! preg_match('/\.xlsx?$/i', $base) || str_starts_with($base, '~$') || str_starts_with($entry, '__MACOSX')) {
                continue;
            }
            $path = $tmp.'/z'.$i.'.'.Str::lower(pathinfo($base, PATHINFO_EXTENSION));
            file_put_contents($path, $zip->getFromIndex($i)); // never extract with the entry's own path
            $files[$path] = $base;
        }
        $zip->close();

        return $files;
    }

    public function show(Request $request, ImportBatch $batch)
    {
        $tab = $request->query('tab', 'pending');
        $counts = $batch->rows()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $rows = $batch->rows()
            ->when($tab === 'skipped', fn ($q) => $q->whereIn('status', ['skipped', 'error']), fn ($q) => $q->where('status', $tab))
            ->when($batch->kind === 'opening_stock', fn ($q) => $q->orderBy('id'), fn ($q) => $q->orderBy('date')->orderBy('number'))->get();

        return view($batch->kind === 'opening_stock' ? 'imports.stock' : 'imports.show', compact('batch', 'rows', 'tab', 'counts'));
    }

    public function row(ImportRow $row)
    {
        return view('imports.row', ['row' => $row, 'd' => $row->data ?? []]);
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
        $importer = $batch->kind === 'customer_invoice' ? app(CustomerInvoiceImporter::class) : $this->importer;
        foreach ($batch->rows()->whereIn('id', $data['rows'])->whereIn('status', ['pending', 'skipped'])->get() as $row) {
            try {
                $importer->confirm($row, $request->user(), in_array($row->id, $open, true));
                $done++;
            } catch (ValidationException $e) {
                $errors[] = $row->file_name.': '.collect($e->errors())->flatten()->first();
            }
        }

        $back = back()->with('status', $batch->kind === 'customer_invoice' ? __(':n invoice(s) imported.', ['n' => $done]) : __(':n PO(s) imported.', ['n' => $done]));

        return $errors ? $back->withErrors(['rows' => implode(' | ', $errors)]) : $back;
    }

    public function skip(Request $request, ImportRow $row)
    {
        $this->importer->skip($row, $request->user());

        return back();
    }

    public function restore(ImportRow $row)
    {
        $this->importer->restore($row);

        return back();
    }
}
