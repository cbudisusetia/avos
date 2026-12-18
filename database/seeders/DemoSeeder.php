<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Sample data for local testing only: php artisan db:seed --class=DemoSeeder */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $roles = Role::pluck('id', 'code');
        foreach ([
            ['sales1', 'Sales Satu', ['sales', 'project_manager'], 2.5],
            ['ops1', 'Operations Satu', ['operations'], 0],
            ['gudang', 'Gudang', ['warehouse'], 0],
        ] as [$username, $name, $codes, $commission]) {
            $u = User::firstOrCreate(['username' => $username], ['name' => $name, 'password' => 'password', 'commission_pct' => $commission]);
            $u->roles()->sync($roles->only($codes)->values());
        }

        foreach (['Poly', 'Yealink', 'Logitech', 'Maxhub', 'Cisco'] as $b) {
            Brand::firstOrCreate(['name' => $b]);
        }
        $hw = ProductCategory::where('code', 'hardware')->first();
        $ws = ProductCategory::where('code', 'warranty_support')->first();
        Product::firstOrCreate(['part_no' => '2200-87260-025'], ['name' => 'Poly Studio X50 video bar', 'brand_id' => Brand::where('name', 'Poly')->value('id'), 'category_id' => $hw->id, 'is_serial_tracked' => true, 'uom' => 'Unit', 'warranty_months' => 12, 'manual_cost' => 31000000]);
        Product::firstOrCreate(['part_no' => 'P-4870-87260-36'], ['name' => '3 Year Partner Poly+ Studio X50', 'brand_id' => Brand::where('name', 'Poly')->value('id'), 'category_id' => $ws->id, 'item_group' => 'service', 'pph23_applicable' => true, 'uom' => '36 Months', 'subscription_months' => 36]);
        Product::firstOrCreate(['part_no' => 'MVC860'], ['name' => 'Yealink MVC860 Teams Rooms kit', 'brand_id' => Brand::where('name', 'Yealink')->value('id'), 'category_id' => $hw->id, 'is_serial_tracked' => true]);

        $c = Customer::firstOrCreate(['code' => 'CUST-001'], ['name' => 'PT Contoh Pelanggan', 'npwp' => '0123456789012345', 'tax_address' => 'Jl. Sudirman No. 1, Jakarta', 'payment_term_days' => 14]);
        $c->sites()->firstOrCreate(['name' => 'Kantor Pusat'], ['address' => 'Jl. Sudirman No. 1', 'city' => 'Jakarta', 'pic_name' => 'Budi']);
        Customer::firstOrCreate(['code' => 'BUMN-001'], ['name' => 'PT BUMN Contoh (Persero)', 'is_wapu' => true, 'withholds_pph22' => true, 'type' => 'government']);

        Supplier::firstOrCreate(['code' => 'SUP-001'], ['name' => 'PT Distributor AV', 'type' => 'distributor', 'payment_term_days' => 30]);
    }
}
