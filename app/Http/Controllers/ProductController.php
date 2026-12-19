<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::with(['brand', 'category'])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('part_no', 'like', "%$s%")->orWhere('name', 'like', "%$s%")
                ->orWhereHas('aliases', fn ($a) => $a->where('part_no', 'like', "%$s%"))))
            ->when($request->brand, fn ($q, $b) => $q->where('brand_id', $b))
            ->when($request->group, fn ($q, $g) => $q->where('item_group', $g))
            ->when($request->review, fn ($q) => $q->where('needs_review', true))
            ->when($request->status !== 'all', fn ($q) => $q->where('is_active', true))
            ->orderBy('part_no')->paginate(30)->withQueryString();

        return view('products.index', [
            'products' => $products,
            'brands' => Brand::orderBy('name')->get(),
            'reviewCount' => Product::where('needs_review', true)->count(),
        ]);
    }

    public function show(Product $product)
    {
        $product->load(['brand', 'category', 'aliases']);
        $user = auth()->user();

        return view('products.show', [
            'product' => $product,
            'cost' => $user->canDo('products.cost') ? $product->costStats() : null,
            'stock' => $product->stockSummary(),
        ]);
    }

    public function create()
    {
        return view('products.form', $this->formData(new Product(['item_group' => 'product', 'uom' => 'Unit', 'is_active' => true])));
    }

    public function store(Request $request)
    {
        $product = Product::create($this->validated($request));

        return redirect()->route('products.show', $product)->with('status', __('Product saved.'));
    }

    public function edit(Product $product)
    {
        return view('products.form', $this->formData($product));
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->validated($request, $product));

        return redirect()->route('products.show', $product)->with('status', __('Product saved.'));
    }

    public function storeAlias(Request $request, Product $product)
    {
        $data = $request->validate([
            'part_no' => ['required', 'string', 'max:100', 'unique:product_aliases,part_no', 'unique:products,part_no'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $product->aliases()->create($data);

        return back()->with('status', __('Alias added.'));
    }

    public function destroyAlias(Product $product, ProductAlias $alias)
    {
        abort_unless($alias->product_id === $product->id, 404);
        $alias->delete();

        return back()->with('status', __('Alias removed.'));
    }

    /** JSON lookup for quotation/PO line pickers. Cost only for roles allowed to see it. */
    public function lookup(Request $request)
    {
        $s = (string) $request->query('q', '');
        $canCost = $request->user()->canDo('products.cost');

        return Product::with('brand')->where('is_active', true)
            ->where(fn ($w) => $w->where('part_no', 'like', "%$s%")->orWhere('name', 'like', "%$s%"))
            ->limit(15)->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'part_no' => $p->part_no,
                'name' => $p->name,
                'brand' => $p->brand?->name,
                'uom' => $p->uom,
                'item_group' => $p->item_group,
                'pph23' => $p->pph23_applicable,
                'list_price' => $canCost ? $p->list_price : null,
                'cost' => $canCost ? $p->costStats() : null,
                'stock' => $p->stockSummary(),
            ]);
    }

    private function formData(Product $product): array
    {
        return ['product' => $product, 'brands' => Brand::where('is_active', true)->orderBy('name')->get(), 'categories' => ProductCategory::orderBy('sort')->get()];
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'part_no' => ['required', 'string', 'max:100', Rule::unique('products')->ignore($product), Rule::unique('product_aliases', 'part_no')],
            'brand_id' => ['nullable', 'exists:brands,id'],
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'uom' => ['required', 'string', 'max:20'],
            'subscription_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'coretax_code' => ['nullable', 'digits:6'],
            'list_price' => ['nullable', 'numeric', 'min:0'],
            'manual_cost' => ['nullable', 'numeric', 'min:0'],
        ]);
        $category = isset($data['category_id']) ? ProductCategory::find($data['category_id']) : null;
        $data['item_group'] = $category?->item_group ?? 'product';
        $data['is_serial_tracked'] = $data['item_group'] === 'product' && $request->boolean('is_serial_tracked');
        $data['pph23_applicable'] = $request->has('pph23_applicable') ? $request->boolean('pph23_applicable') : (bool) $category?->pph23_default;
        $data['is_active'] = $request->boolean('is_active');
        $data['needs_review'] = $request->boolean('needs_review');
        if (($product?->manual_cost ?? null) != ($data['manual_cost'] ?? null)) {
            $data['manual_cost_date'] = isset($data['manual_cost']) ? now()->toDateString() : null;
        }

        return $data;
    }
}
