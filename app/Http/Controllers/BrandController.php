<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BrandController extends Controller
{
    public function index()
    {
        return view('brands.index', ['brands' => Brand::withCount('products')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        Brand::create($request->validate(['name' => ['required', 'string', 'max:100', 'unique:brands,name']]));

        return back()->with('status', __('Brand saved.'));
    }

    public function update(Request $request, Brand $brand)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('brands')->ignore($brand)]]);
        $brand->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('Brand saved.'));
    }
}
