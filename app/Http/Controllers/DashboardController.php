<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseOrderLine;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\StockUnit;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = auth()->user();
        $etaDays = (int) Setting::get('eta_reminder_days_before', 3);

        $eta = $user->canDo('purchasing.manage') || $user->canDo('stock.receive')
            ? PurchaseOrderLine::with(['purchaseOrder.supplier', 'product'])
                ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', ['approved', 'sent', 'partial']))
                ->whereColumn('qty_received', '<', 'qty')
                ->whereNotNull('eta')->whereDate('eta', '<=', now()->addDays($etaDays)->toDateString())
                ->orderBy('eta')->limit(15)->get()
            : collect();

        $supplierDue = $user->canDo('purchasing.manage')
            ? SupplierInvoice::with('supplier')->whereIn('status', ['unpaid', 'partial'])
                ->whereDate('due_date', '<=', now()->addDays(7)->toDateString())->orderBy('due_date')->limit(15)->get()
            : collect();

        // Sales see their own numbers; superuser and operations see everything.
        $all = $user->isSuperuser() || $user->hasRole('operations');
        $mine = fn ($q) => $all ? $q : $q->where('sales_user_id', $user->id);
        $seesMoney = $all || $user->hasRole('sales');
        $open = $mine(Invoice::where('type', 'invoice')->whereIn('status', ['issued', 'partial']))->get(['id', 'number', 'customer_id', 'due_date', 'expected_payment', 'paid_amount', 'credit_amount', 'status']);
        $today = now()->startOfDay();
        $aging = ['current' => 0, '1-30' => 0, '31-60' => 0, '60+' => 0];
        foreach ($open as $i) {
            $d = (int) $i->due_date->diffInDays($today, false);
            $aging[$d <= 0 ? 'current' : ($d <= 30 ? '1-30' : ($d <= 60 ? '31-60' : '60+'))] += $i->balance();
        }
        $money = $seesMoney ? [
            'receivable' => array_sum($aging),
            'overdue' => $aging['1-30'] + $aging['31-60'] + $aging['60+'],
            'aging' => $aging,
            'invoiced_month' => (float) $mine(Invoice::where('type', 'invoice')->where('status', '!=', 'cancelled')->whereYear('date', now()->year)->whereMonth('date', now()->month))->sum('dpp'),
            'orders_month' => (float) $mine(SalesOrder::where('status', '!=', 'cancelled')->whereYear('customer_po_date', now()->year)->whereMonth('customer_po_date', now()->month))->sum('dpp'),
            'pipeline' => (float) $mine(Quotation::whereIn('status', ['approved', 'sent']))->sum('dpp'),
        ] : null;
        $overdueList = $seesMoney ? $mine(Invoice::with('customer')->where('type', 'invoice')->whereIn('status', ['issued', 'partial'])->whereDate('due_date', '<', $today))->orderBy('due_date')->limit(10)->get() : collect();
        $toDeliver = $user->canDo('delivery.manage') ? SalesOrder::with('customer')->whereIn('status', ['open', 'partial_delivered'])
            ->whereHas('lines', fn ($l) => $l->where('item_group', 'product')->whereColumn('qty_delivered', '<', 'qty'))->latest('customer_po_date')->limit(10)->get() : collect();
        $toInvoice = $user->canDo('invoices.manage') ? SalesOrder::where('status', 'delivered')->count() : 0;
        $warrantySoon = $user->canDo('customers.view') ? StockUnit::where('status', 'delivered')->whereDate('warranty_end', '>=', $today)->whereDate('warranty_end', '<=', $today->copy()->addDays(90))->count() : 0;
        $myQuotes = $user->canDo('quotations.manage') ? $mine(Quotation::query())->whereIn('status', ['draft', 'submitted', 'rejected'])->count() : 0;

        return view('dashboard', [
            'money' => $money, 'overdueList' => $overdueList, 'toDeliver' => $toDeliver, 'toInvoice' => $toInvoice,
            'warrantySoon' => $warrantySoon, 'myQuotes' => $myQuotes, 'scopeAll' => $all,
            'counts' => [
                'customers' => Customer::where('is_active', true)->count(),
                'suppliers' => Supplier::where('is_active', true)->count(),
                'products' => Product::where('is_active', true)->count(),
                'users' => User::where('is_active', true)->count(),
            ],
            'reviewProducts' => $user->canDo('products.manage') ? Product::where('needs_review', true)->count() : 0,
            'pendingApprovals' => $user->canDo('approvals.decide') ? ApprovalRequest::where('status', 'pending')->count() : 0,
            'eta' => $eta,
            'supplierDue' => $supplierDue,
        ]);
    }
}
