<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * One place to edit the internal notes/remark of any record, including issued documents
 * (DO, BAST and supplier PO print their notes; elsewhere they stay internal. Changes are audited by the model).
 */
class NoteController extends Controller
{
    /** type => [model, permission needed to edit its notes] */
    public const TYPES = [
        'customer' => [\App\Models\Customer::class, 'customers.manage'],
        'supplier' => [\App\Models\Supplier::class, 'suppliers.manage'],
        'product' => [\App\Models\Product::class, 'products.manage'],
        'quotation' => [\App\Models\Quotation::class, 'quotations.manage'],
        'order' => [\App\Models\SalesOrder::class, 'orders.manage'],
        'project' => [\App\Models\Project::class, 'projects.manage'],
        'purchase_order' => [\App\Models\PurchaseOrder::class, 'purchasing.manage'],
        'delivery' => [\App\Models\DeliveryOrder::class, 'delivery.manage'],
        'invoice' => [\App\Models\Invoice::class, 'invoices.manage'],
        'bast' => [\App\Models\Bast::class, 'delivery.manage'],
        'return' => [\App\Models\CustomerReturn::class, 'delivery.manage'],
        'demo' => [\App\Models\DemoLoan::class, 'demo.manage'],
        'service' => [\App\Models\ServiceContract::class, 'service.manage'],
    ];

    public function update(Request $request, string $type, int $id)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        [$class, $permission] = self::TYPES[$type];
        abort_unless($request->user()->can($permission), 403);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);
        $class::findOrFail($id)->update(['notes' => $data['notes'] ?? null]);

        return back()->with('status', __('Notes saved.'));
    }
}
