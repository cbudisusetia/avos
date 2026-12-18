<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function index()
    {
        return view('warehouses.index', ['warehouses' => Warehouse::orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        Warehouse::create($this->validated($request));

        return back()->with('status', __('Warehouse saved.'));
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        $warehouse->update($this->validated($request, $warehouse) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('Warehouse saved.'));
    }

    private function validated(Request $request, ?Warehouse $warehouse = null): array
    {
        return $request->validate([
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('warehouses')->ignore($warehouse)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'pic_name' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
