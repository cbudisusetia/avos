<?php

namespace App\Http\Controllers;

use App\Models\DeliveryOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockUnit;
use App\Services\DeliveryService;
use Illuminate\Http\Request;

class DeliveryOrderController extends Controller
{
    public function __construct(private DeliveryService $delivery) {}

    public function index(Request $request)
    {
        $dos = DeliveryOrder::with(['customer', 'salesOrder', 'project'])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))->orWhereHas('salesOrder', fn ($o) => $o->where('customer_po_no', 'like', "%$s%"))))
            ->when($request->status, fn ($q, $st) => $q->where('status', $st))
            ->latest('date')->latest('id')->paginate(25)->withQueryString();
        $ready = SalesOrder::with('customer')->whereIn('status', ['open', 'partial_delivered'])->whereHas('lines', fn ($l) => $l->where('item_group', 'product')->whereColumn('qty_delivered', '<', 'qty'))->latest('id')->limit(30)->get();

        return view('delivery.index', compact('dos', 'ready'));
    }

    public function create(Request $request)
    {
        $order = SalesOrder::with(['customer.sites', 'lines.product', 'paymentTerms', 'project'])->findOrFail($request->order);
        $lines = $order->lines->where('item_group', 'product')->filter(fn ($l) => $l->qtyOutstanding() > 0);
        $available = [];
        foreach ($lines as $l) {
            $available[$l->id] = $l->product_id ? StockUnit::where('product_id', $l->product_id)->whereNull('delivery_order_line_id')->where('is_demo', false)
                ->where(fn ($w) => $w->where('status', 'in_stock')->orWhere(fn ($r) => $r->where('status', 'reserved')->where(fn ($x) => $x->where('reserved_sales_order_line_id', $l->id)->orWhere(fn ($p) => $p->whereNull('reserved_sales_order_line_id')->where('reserved_project_id', $order->project_id ?? 0)))))
                ->orderByRaw('case when reserved_sales_order_line_id = ? then 0 when reserved_project_id is not null then 1 else 2 end', [$l->id])->orderBy('received_date')->get() : collect();
        }
        $dropShipPos = PurchaseOrder::with('supplier')->where('is_drop_ship', true)->whereIn('status', ['approved', 'sent', 'partial'])
            ->where(fn ($w) => $w->where('sales_order_id', $order->id)->orWhereNull('sales_order_id'))->get();

        return view('delivery.create', ['order' => $order, 'lines' => $lines, 'available' => $available, 'dropShipPos' => $dropShipPos, 'pre' => $this->delivery->prepaymentStatus($order)]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'sales_order_id' => ['required', 'exists:sales_orders,id'],
            'date' => ['required', 'date'],
            'site_id' => ['nullable', 'exists:customer_sites,id'],
            'method' => ['required', 'in:direct,courier,expedition,drop_ship'],
            'courier_ref' => ['nullable', 'string', 'max:100'],
            'purchase_order_id' => ['nullable', 'required_if:method,drop_ship', 'exists:purchase_orders,id'],
            'unpaid_override' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.serials' => ['nullable'],
        ]);
        $order = SalesOrder::findOrFail($data['sales_order_id']);
        if ($data['method'] !== 'drop_ship') {
            $data['purchase_order_id'] = null;
        }
        $do = $this->delivery->create($order, collect($data)->except(['lines', 'sales_order_id'])->all(), $data['lines'], $request->user());

        return redirect()->route('delivery.show', $do)->with('status', $do->status === 'pending_approval' ? __('Below cost: the DO waits for superuser approval.') : __('DO :no issued.', ['no' => $do->number]));
    }

    public function show(DeliveryOrder $delivery)
    {
        $delivery->load(['customer', 'salesOrder', 'project', 'purchaseOrder.supplier', 'lines.units', 'invoices', 'attachments', 'creator']);

        return view('delivery.show', ['do' => $delivery]);
    }

    /** Optional surat jalan for this DO: gets its own SJ-AVT number once, can be reprinted. */
    public function suratJalan(Request $request, DeliveryOrder $delivery, \App\Services\DocumentNumber $numbers)
    {
        abort_unless($delivery->number && $delivery->status !== 'cancelled', 404);
        $data = $request->validate(['sj_date' => ['required', 'date'], 'sj_vehicle' => ['nullable', 'string', 'max:100'], 'sj_driver' => ['nullable', 'string', 'max:100']]);
        $delivery->update($data + ['sj_number' => $delivery->sj_number ?: $numbers->next('SJ', \Illuminate\Support\Carbon::parse($data['sj_date']))]);

        return redirect()->route('delivery.sj', $delivery);
    }

    public function printSuratJalan(DeliveryOrder $delivery)
    {
        abort_unless($delivery->sj_number, 404);
        $delivery->load(['customer', 'salesOrder', 'project', 'lines.units']);

        return view('delivery.surat-jalan', ['do' => $delivery]);
    }

    public function print(DeliveryOrder $delivery)
    {
        abort_unless($delivery->number, 404);
        $delivery->load(['customer', 'salesOrder', 'project', 'lines.units']);

        return view('delivery.print', ['do' => $delivery]);
    }

    public function sign(Request $request, DeliveryOrder $delivery)
    {
        $data = $request->validate(['signed_date' => ['required', 'date'], 'received_by_name' => ['nullable', 'string', 'max:255'], 'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']]);
        abort_unless(in_array($delivery->status, ['issued', 'signed'], true), 422);
        $this->delivery->markSigned($delivery, $data['signed_date'], $data['received_by_name'] ?? null);
        if ($request->hasFile('file')) {
            $f = $request->file('file');
            $delivery->attachments()->create(['category' => 'signed_do', 'original_name' => $f->getClientOriginalName(), 'disk' => 'local',
                'path' => $f->store('attachments/'.now()->format('Y/m'), 'local'), 'mime' => $f->getMimeType(), 'size' => $f->getSize(), 'uploaded_by' => $request->user()->id]);
        }

        return back()->with('status', __('DO marked as signed.'));
    }

    public function cancel(Request $request, DeliveryOrder $delivery)
    {
        abort_unless($request->user()->isSuperuser(), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->delivery->cancel($delivery, $request->user(), $data['reason']);

        return back()->with('status', __('DO cancelled. Units are back in stock.'));
    }

    public function approve(Request $request, DeliveryOrder $delivery)
    {
        $do = $this->delivery->approveBelowCost($delivery, $request->user(), $request->input('note'));

        return redirect()->route('delivery.show', $do)->with('status', __('DO :no issued.', ['no' => $do->number]));
    }

    public function reject(Request $request, DeliveryOrder $delivery)
    {
        $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->delivery->reject($delivery, $request->user(), $request->input('note'));

        return redirect()->route('delivery.show', $delivery)->with('status', __('DO rejected. Units are back in stock.'));
    }
}
