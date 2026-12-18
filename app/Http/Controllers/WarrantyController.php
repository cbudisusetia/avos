<?php

namespace App\Http\Controllers;

use App\Models\ServiceContract;
use App\Models\StockUnit;
use Illuminate\Http\Request;

/** Delivered units with warranty dates; expiring soon = renewal opportunity. */
class WarrantyController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->input('filter', 'soon');
        $units = StockUnit::with(['product', 'customer', 'project', 'deliveryLine.deliveryOrder'])->where('status', 'delivered')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('serial_no', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))->orWhereHas('product', fn ($p) => $p->where('part_no', 'like', "%$s%"))->orWhereHas('project', fn ($p) => $p->where('code', 'like', "%$s%"))))
            ->when($filter === 'soon', fn ($q) => $q->whereDate('warranty_end', '>=', now())->whereDate('warranty_end', '<=', now()->addDays(90)))
            ->when($filter === 'active', fn ($q) => $q->whereDate('warranty_end', '>=', now()))
            ->when($filter === 'expired', fn ($q) => $q->whereDate('warranty_end', '<', now()))
            ->when($filter === 'pending', fn ($q) => $q->whereNull('warranty_start'))
            ->orderByRaw('warranty_end is null')->orderBy('warranty_end')->paginate(50)->withQueryString();
        $contracts = ServiceContract::with('customer')->where('status', 'active')->orderBy('end_date')->limit(20)->get();

        return view('warranty.index', compact('units', 'filter', 'contracts'));
    }
}
