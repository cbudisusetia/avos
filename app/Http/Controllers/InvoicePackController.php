<?php

namespace App\Http\Controllers;

use App\Models\Bast;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Billing pack per invoice (Chris, 2026-12-19): invoice, kuitansi, faktur pajak, BAST (projects), DO / surat jalan,
 * copy of the customer PO and a payment request letter. Printable documents print together; files are listed to download.
 */
class InvoicePackController extends Controller
{
    public const FILE_CATEGORIES = ['faktur_pajak', 'other'];

    public function show(Invoice $invoice)
    {
        abort_if($invoice->isProforma(), 404);
        [$dos, $basts] = $this->related($invoice);
        $invoice->load(['customer', 'salesOrder.attachments', 'attachments']);
        $files = collect()
            ->concat($invoice->attachments->map(fn ($a) => ['group' => match ($a->category) { 'faktur_pajak' => 'faktur', 'customer_po' => 'po', default => 'other' }, 'a' => $a]))
            ->concat(($invoice->salesOrder?->attachments ?? collect())->map(fn ($a) => ['group' => 'po', 'a' => $a]))
            ->concat($dos->flatMap(fn ($d) => $d->attachments->map(fn ($a) => ['group' => 'do', 'a' => $a])))
            ->concat($basts->flatMap(fn ($b) => $b->attachments->map(fn ($a) => ['group' => 'bast', 'a' => $a])))
            ->groupBy('group');

        return view('invoices.pack', ['inv' => $invoice, 'dos' => $dos, 'basts' => $basts, 'files' => $files,
            'kuitansiDefault' => $invoice->customer->type === 'government']);
    }

    public function print(Request $request, Invoice $invoice)
    {
        abort_if($invoice->isProforma(), 404);
        [$dos, $basts] = $this->related($invoice);
        $invoice->load(['customer', 'salesOrder', 'project', 'lines', 'deliveryOrder']);
        $want = collect((array) $request->input('docs', ['invoice', 'letter']));
        $sheets = collect();
        foreach ($want as $doc) {
            [$kind, $id] = array_pad(explode(':', (string) $doc, 2), 2, null);
            match ($kind) {
                'invoice' => $sheets->push(['print.invoice', ['inv' => $invoice]]),
                'kuitansi' => $sheets->push(['print.kuitansi', ['inv' => $invoice]]),
                'letter' => $sheets->push(['print.transfer-letter', ['inv' => $invoice]]),
                'do' => ($d = $dos->firstWhere('id', (int) $id)) ? $sheets->push(['print.delivery', ['do' => $d]]) : null,
                'sj' => ($d = $dos->firstWhere('id', (int) $id)) && $d->sj_number ? $sheets->push(['print.surat-jalan', ['do' => $d]]) : null,
                'bast' => ($b = $basts->firstWhere('id', (int) $id)) ? $sheets->push(['print.bast', ['bast' => $b]]) : null,
                default => null,
            };
        }
        abort_if($sheets->isEmpty(), 404);

        return view('invoices.pack-print', ['inv' => $invoice, 'sheets' => $sheets]);
    }

    public function upload(Request $request, Invoice $invoice)
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'], 'category' => ['required', 'in:'.implode(',', self::FILE_CATEGORIES)]]);
        $f = $request->file('file');
        $invoice->attachments()->create(['category' => $data['category'], 'original_name' => $f->getClientOriginalName(), 'disk' => 'local',
            'path' => $f->store('attachments/'.now()->format('Y/m'), 'local'), 'mime' => $f->getMimeType(), 'size' => $f->getSize(), 'uploaded_by' => $request->user()->id]);

        return back()->with('status', __('File uploaded.'));
    }

    /** DOs and BASTs that belong with this invoice. */
    private function related(Invoice $invoice): array
    {
        $dos = $invoice->delivery_order_id
            ? DeliveryOrder::whereKey($invoice->delivery_order_id)
            : DeliveryOrder::where('sales_order_id', $invoice->sales_order_id ?: 0);
        /** @var Collection $dos */
        $dos = $dos->whereNotNull('number')->where('status', '!=', 'cancelled')->with(['customer', 'salesOrder', 'project', 'lines.units', 'attachments'])->orderBy('date')->get();
        $basts = $invoice->project_id
            ? Bast::where('project_id', $invoice->project_id)->where('status', '!=', 'cancelled')
                ->where(fn ($q) => $q->where('sales_order_id', $invoice->sales_order_id)->orWhereNull('sales_order_id'))
                ->with(['project.customer', 'project.pm', 'project.site', 'salesOrder', 'attachments'])->orderBy('date')->get()
            : collect();

        return [$dos, $basts];
    }
}
