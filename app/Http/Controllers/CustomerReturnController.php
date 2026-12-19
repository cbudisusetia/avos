<?php

namespace App\Http\Controllers;

use App\Models\CustomerReturn;
use App\Models\CustomerReturnUnit;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\StockUnit;
use App\Services\ReturnService;
use Illuminate\Http\Request;

/** Customer returns / RMA with a RET-AVT return note. */
class CustomerReturnController extends Controller
{
    public function __construct(private ReturnService $returns) {}

    public function index(Request $request)
    {
        $tab = $request->tab === 'closed' ? 'closed' : 'open';
        $returns = CustomerReturn::with(['customer', 'deliveryOrder', 'units.product'])->where('status', $tab)->latest('date')->latest('id')->paginate(25)->withQueryString();
        $dos = DeliveryOrder::with('customer')->whereIn('status', ['issued', 'signed'])->latest('date')->limit(200)->get();
        $openCount = CustomerReturn::where('status', 'open')->count();

        return view('returns.index', compact('tab', 'returns', 'dos', 'openCount'));
    }

    public function create(Request $request)
    {
        $do = DeliveryOrder::with(['customer', 'lines.salesOrderLine', 'lines.product'])->findOrFail($request->integer('delivery'));
        $units = StockUnit::with('product')->whereIn('delivery_order_line_id', $do->lines->pluck('id'))->where('status', 'delivered')->get();
        $prices = $do->lines->mapWithKeys(fn ($l) => [$l->id => $l->salesOrderLine ? ((float) $l->salesOrderLine->line_total / max(0.01, (float) $l->salesOrderLine->qty)) : null]);
        $invoices = Invoice::where('customer_id', $do->customer_id)->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'converted', 'draft'])
            ->where(fn ($q) => $q->where('delivery_order_id', $do->id)->orWhere('sales_order_id', $do->sales_order_id ?? 0))->latest('date')->get();
        $stock = StockUnit::available()->with('product')->whereIn('product_id', $units->pluck('product_id'))->whereNull('reserved_project_id')->whereNull('reserved_sales_order_line_id')->get()->groupBy('product_id');

        return view('returns.create', compact('do', 'units', 'prices', 'invoices', 'stock'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'delivery_order_id' => ['required', 'exists:delivery_orders,id'],
            'date' => ['required', 'date'],
            'resolution' => ['required', 'in:'.implode(',', CustomerReturn::RESOLUTIONS)],
            'reason' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['array'], 'condition.*' => ['nullable', 'string', 'max:255'],
            'replacement' => ['array'], 'replacement.*' => ['nullable', 'integer'],
            'invoice_id' => ['nullable', 'integer'],
            'credit_amount' => ['nullable', 'numeric', 'min:0'],
            'credit_ppn' => ['nullable', 'numeric', 'min:0'],
        ]);
        if ($data['resolution'] === 'credit') {
            abort_unless($request->user()->can('invoices.manage'), 403);
            $request->validate(['invoice_id' => ['required']], ['invoice_id.required' => __('Pick the invoice to credit.')]);
        }
        $do = DeliveryOrder::with('lines.salesOrderLine')->findOrFail($data['delivery_order_id']);
        $items = array_filter($data['items'], fn ($q) => (float) $q > 0);
        if ($data['resolution'] === 'credit' && ! isset($data['credit_amount'])) {
            [$data['credit_amount'], $data['credit_ppn']] = $this->suggestCredit($do, $items, (int) $data['invoice_id']);
        }
        $data['credit_ppn'] ??= 0;
        $ret = $this->returns->create($do, $data, $items, $data['condition'] ?? [], $data['replacement'] ?? [], $request->user());

        return redirect()->route('returns.show', $ret)->with('status', __('Return :no saved.', ['no' => $ret->number]));
    }

    /** Selling price of the returned qty (after line discount) and PPN at the invoice's own rate (handles DPP 11/12). */
    private function suggestCredit(DeliveryOrder $do, array $items, int $invoiceId): array
    {
        $units = StockUnit::whereIn('id', array_keys($items))->get()->keyBy('id');
        $amount = 0;
        foreach ($items as $id => $qty) {
            $sol = $do->lines->firstWhere('id', $units[$id]->delivery_order_line_id ?? 0)?->salesOrderLine;
            $amount += $sol ? (float) $sol->line_total / max(0.01, (float) $sol->qty) * (float) $qty : 0;
        }
        $inv = Invoice::find($invoiceId);
        $base = $inv ? (float) $inv->total - (float) $inv->ppn : 0;
        $ppn = $base > 0 ? round($amount * (float) $inv->ppn / $base, 0) : 0;

        return [round($amount, 0), $ppn];
    }

    public function show(CustomerReturn $return)
    {
        $return->load(['customer', 'deliveryOrder', 'invoice', 'units.product', 'units.stockUnit', 'units.replacement', 'creator']);

        return view('returns.show', ['ret' => $return]);
    }

    public function print(CustomerReturn $return)
    {
        $return->load(['customer', 'deliveryOrder', 'invoice', 'units.product', 'units.stockUnit', 'units.replacement']);

        return view('returns.print', ['ret' => $return]);
    }

    public function resolve(Request $request, CustomerReturn $return, CustomerReturnUnit $unit)
    {
        abort_unless($unit->customer_return_id === $return->id, 404);
        $data = $request->validate([
            'result' => ['required', 'in:back_to_customer,swapped,restock,write_off'],
            'serial_no' => ['nullable', 'required_if:result,swapped', 'string', 'max:100'],
            'resolved_date' => ['required', 'date'],
        ]);
        $this->returns->resolve($unit, $data['result'], $data['serial_no'] ?? null, $data['resolved_date'], $request->user());

        return back()->with('status', __('RMA unit resolved.'));
    }
}
