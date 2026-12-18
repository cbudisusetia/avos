<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\CoretaxExport;
use Illuminate\Http\Request;

/** Monthly faktur keluaran export for Coretax import. */
class CoretaxController extends Controller
{
    public function __construct(private CoretaxExport $export) {}

    public function index(Request $request)
    {
        $month = $request->input('month', now()->format('Y-m'));
        [$y, $m] = explode('-', $month) + [now()->year, now()->month];
        $invoices = Invoice::with('customer')->where('type', 'invoice')->where('issue_faktur', true)->where('status', '!=', 'cancelled')
            ->whereYear('date', $y)->whereMonth('date', $m)
            ->when($request->input('show') !== 'all', fn ($q) => $q->whereNull('faktur_exported_at'))
            ->orderBy('date')->orderBy('id')->get();

        return view('coretax.index', ['invoices' => $invoices, 'month' => $month, 'export' => $this->export]);
    }

    public function download(Request $request)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']]);
        $invoices = Invoice::with(['customer', 'lines'])->where('type', 'invoice')->where('issue_faktur', true)->where('status', '!=', 'cancelled')->whereIn('id', $data['ids'])->orderBy('date')->get();
        abort_if($invoices->isEmpty(), 422);
        $xml = $this->export->xml($invoices);
        Invoice::whereIn('id', $invoices->pluck('id'))->update(['faktur_exported_at' => now()]);

        return response($xml, 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="coretax-faktur-'.now()->format('Ymd-His').'.xml"',
        ]);
    }
}
