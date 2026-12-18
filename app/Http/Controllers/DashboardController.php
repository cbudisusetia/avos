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

        return view('dashboard', [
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
