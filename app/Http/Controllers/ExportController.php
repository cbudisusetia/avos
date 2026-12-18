<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockUnit;
use Illuminate\Http\Request;

/** Excel downloads (HTML table served as .xls, opens directly in Excel). */
class ExportController extends Controller
{
    private const TYPES = [
        'receivables' => 'invoices.manage',
        'stock' => 'stock.browse',
        'orders' => 'orders.manage',
        'warranty' => 'customers.view',
    ];

    public function __invoke(Request $request, string $type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        abort_unless($request->user()->canDo(self::TYPES[$type]), 403);
        [$title, $head, $rows] = $this->{$type}($request);

        return response()->view('exports.table', compact('title', 'head', 'rows'))
            ->header('Content-Type', 'application/vnd.ms-excel; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="avos-'.$type.'-'.now()->format('Ymd').'.xls"');
    }

    private function receivables(): array
    {
        $today = now()->startOfDay();
        $rows = Invoice::with(['customer', 'salesOrder', 'sales'])->where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->orderBy('due_date')->get()
            ->map(fn ($i) => [$i->number, $i->date->format('d/m/Y'), $i->customer->name, $i->salesOrder?->customer_po_no, $i->sales?->name, $i->due_date->format('d/m/Y'),
                max(0, (int) $i->due_date->diffInDays($today, false)), (float) $i->total, (float) $i->expected_payment, (float) $i->paid_amount, $i->balance()]);

        return [__('Receivables'), ['Invoice', 'Date', 'Customer', 'Customer PO', 'Sales', 'Due', 'Days late', 'Total', 'Expected', 'Paid', 'Balance'], $rows];
    }

    private function stock(Request $request): array
    {
        $cost = $request->user()->canDo('products.cost');
        $rows = Product::with('brand')->where('item_group', 'product')->where('is_active', true)->orderBy('part_no')->get()->map(function ($p) use ($cost) {
            $s = $p->stockSummary();
            $row = [$p->part_no, $p->brand?->name, $p->name, $s['free'], $s['reserved'], $s['incoming'], $s['next_eta']];
            if ($cost) {
                $row[] = (float) StockUnit::where('product_id', $p->id)->whereIn('status', ['in_stock', 'reserved'])->selectRaw('sum(unit_cost * qty) as v')->value('v');
            }

            return $row;
        });
        $head = ['Part no.', 'Brand', 'Description', 'Free', 'Reserved', 'Incoming', 'Next ETA'];
        if ($cost) {
            $head[] = 'Stock value (cost)';
        }

        return [__('Stock'), $head, $rows];
    }

    private function orders(Request $request): array
    {
        $u = $request->user();
        $rows = SalesOrder::with(['customer', 'project', 'sales'])
            ->when(! $u->isSuperuser() && ! $u->hasRole('operations'), fn ($q) => $q->where('sales_user_id', $u->id))
            ->latest('customer_po_date')->get()
            ->map(fn ($o) => [$o->customer_po_no, $o->customer_po_date->format('d/m/Y'), $o->customer->name, $o->project?->code, $o->sales?->name, $o->status, (float) $o->dpp, (float) $o->total]);

        return [__('Customer orders'), ['Customer PO', 'Date', 'Customer', 'Project', 'Sales', 'Status', 'DPP', 'Total'], $rows];
    }

    private function warranty(): array
    {
        $rows = StockUnit::with(['product', 'customer', 'project'])->where('status', 'delivered')->orderBy('warranty_end')->get()
            ->map(fn ($s) => [$s->product->part_no, $s->product->name, $s->serial_no, $s->customer?->name, $s->project?->code, $s->delivered_date?->format('d/m/Y'), $s->warranty_start?->format('d/m/Y'), $s->warranty_end?->format('d/m/Y')]);

        return [__('Warranty'), ['Part no.', 'Description', 'Serial', 'Customer', 'Project', 'Delivered', 'Warranty start', 'Warranty end'], $rows];
    }
}
