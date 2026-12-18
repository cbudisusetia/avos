<?php

namespace Database\Seeders;

use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Base data needed in every installation (safe to run more than once):
 * roles, product categories, the Tanjung Duren warehouse and the first superuser.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('avos.roles') as $code => $names) {
            Role::updateOrCreate(['code' => $code], ['name_en' => $names['en'], 'name_id' => $names['id']]);
        }

        $sort = 0;
        foreach (config('avos.product_categories') as $code => [$group, $en, $id, $serial, $pph]) {
            ProductCategory::updateOrCreate(['code' => $code], [
                'item_group' => $group, 'name_en' => $en, 'name_id' => $id,
                'serial_tracked_default' => $serial, 'pph23_default' => $pph, 'sort' => $sort += 10,
            ]);
        }

        Warehouse::firstOrCreate(['code' => 'TJD'], ['name' => 'Gudang Tanjung Duren', 'address' => 'Tanjung Duren, Jakarta Barat']);

        if (! User::whereHas('roles', fn ($q) => $q->where('code', Role::SUPERUSER))->exists()) {
            $password = env('AVOS_ADMIN_PASSWORD') ?: Str::password(12, symbols: false);
            $admin = User::create([
                'name' => env('AVOS_ADMIN_NAME', 'Administrator'),
                'username' => env('AVOS_ADMIN_USERNAME', 'admin'),
                'email' => env('AVOS_ADMIN_EMAIL'),
                'password' => $password,
                'locale' => 'id',
                'must_change_password' => true,
            ]);
            $admin->roles()->sync(Role::where('code', Role::SUPERUSER)->pluck('id'));
            $this->command?->warn("First superuser: {$admin->username} / {$password} (must be changed at first sign-in)");
        }
    }
}
