<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = auth()->user();

        return view('dashboard', [
            'counts' => [
                'customers' => Customer::where('is_active', true)->count(),
                'suppliers' => Supplier::where('is_active', true)->count(),
                'products' => Product::where('is_active', true)->count(),
                'users' => User::where('is_active', true)->count(),
            ],
            'reviewProducts' => $user->canDo('products.manage') ? Product::where('needs_review', true)->count() : 0,
        ]);
    }
}
