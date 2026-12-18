<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_seeder_creates_roles_categories_warehouse_and_superuser(): void
    {
        $this->assertSame(5, Role::count());
        $this->assertSame(6, ProductCategory::count());
        $this->assertDatabaseHas('warehouses', ['code' => 'TJD']);
        $admin = User::where('username', 'admin')->first();
        $this->assertTrue($admin->isSuperuser());
        $this->assertTrue($admin->must_change_password);
    }

    public function test_customer_with_sites_and_audit_log(): void
    {
        $sales = $this->userWithRoles(['sales']);
        $this->actingAs($sales)->post('/customers', [
            'code' => 'CUST-001', 'name' => 'PT Maju', 'type' => 'end_user', 'payment_term_days' => 14,
            'withholds_pph23' => '1', 'is_wapu' => '0', 'is_active' => '1',
        ])->assertRedirect();

        $c = Customer::where('code', 'CUST-001')->firstOrFail();
        $this->assertTrue($c->withholds_pph23);
        $this->assertTrue($c->hasCreditTerms());

        $this->post("/customers/{$c->id}/sites", ['name' => 'Sumbawa', 'address' => 'Jl. Raya 1'])->assertRedirect();
        $this->post("/customers/{$c->id}/sites", ['name' => 'Jakarta', 'address' => 'Jl. Sudirman'])->assertRedirect();
        $this->assertSame(2, $c->sites()->count());

        $this->put("/customers/{$c->id}", ['code' => 'CUST-001', 'name' => 'PT Maju Jaya', 'type' => 'end_user', 'payment_term_days' => 30, 'is_active' => '1'])->assertRedirect();
        $log = AuditLog::where('event', 'updated')->where('auditable_type', Customer::class)->latest('id')->first();
        $this->assertSame('PT Maju', $log->old_values['name']);
        $this->assertSame('PT Maju Jaya', $log->new_values['name']);
        $this->assertSame($sales->id, $log->user_id);

        $this->get("/customers/{$c->id}")->assertOk()->assertSee('Sumbawa');
    }

    public function test_customer_code_must_be_unique(): void
    {
        $ops = $this->userWithRoles(['operations']);
        Customer::create(['code' => 'C1', 'name' => 'A']);
        $this->actingAs($ops)->post('/customers', ['code' => 'C1', 'name' => 'B', 'type' => 'end_user', 'payment_term_days' => 0])
            ->assertSessionHasErrors('code');
    }

    public function test_product_category_sets_service_and_pph23(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $cat = ProductCategory::where('code', 'warranty_support')->first();
        $this->actingAs($ops)->post('/products', [
            'part_no' => 'POLYPLUS-3Y', 'name' => '3 Year Partner Poly+', 'category_id' => $cat->id, 'uom' => '36 Months', 'is_active' => '1',
        ])->assertRedirect();
        $p = Product::where('part_no', 'POLYPLUS-3Y')->first();
        $this->assertSame('service', $p->item_group);
        $this->assertTrue($p->pph23_applicable);
        $this->assertFalse($p->is_serial_tracked);
    }

    public function test_alias_lookup_and_uniqueness(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $p = Product::create(['part_no' => '2200-87260-025', 'name' => 'Studio X50']);
        $this->actingAs($ops)->post("/products/{$p->id}/aliases", ['part_no' => '7230-87260-025'])->assertRedirect();
        $this->assertSame($p->id, Product::findByPartNo('7230-87260-025')->id);
        $this->actingAs($ops)->post('/products', ['part_no' => '7230-87260-025', 'name' => 'dup', 'uom' => 'Unit'])->assertSessionHasErrors('part_no');
    }

    public function test_cost_stats_weighted_average_last_min_max(): void
    {
        $p = Product::create(['part_no' => 'X50', 'name' => 'Studio X50', 'manual_cost' => 29000000]);
        $this->assertSame('manual', $p->costStats()['basis']);

        $s1 = Supplier::create(['code' => 'S1', 'name' => 'Dist A']);
        $s2 = Supplier::create(['code' => 'S2', 'name' => 'Dist B']);
        $po1 = PurchaseOrder::create(['supplier_id' => $s1->id, 'date' => now()->subMonths(2), 'status' => 'received']);
        $po1->lines()->create(['product_id' => $p->id, 'description' => 'X50', 'qty' => 4, 'unit_cost' => 30000000, 'line_total' => 120000000]);
        $po2 = PurchaseOrder::create(['supplier_id' => $s2->id, 'date' => now()->subMonth(), 'status' => 'approved']);
        $po2->lines()->create(['product_id' => $p->id, 'description' => 'X50', 'qty' => 6, 'unit_cost' => 32000000, 'line_total' => 192000000]);
        // Too old and draft POs are ignored.
        $old = PurchaseOrder::create(['supplier_id' => $s1->id, 'date' => now()->subMonths(8), 'status' => 'received']);
        $old->lines()->create(['product_id' => $p->id, 'description' => 'X50', 'qty' => 1, 'unit_cost' => 10000000, 'line_total' => 10000000]);
        $draft = PurchaseOrder::create(['supplier_id' => $s1->id, 'date' => now(), 'status' => 'draft']);
        $draft->lines()->create(['product_id' => $p->id, 'description' => 'X50', 'qty' => 1, 'unit_cost' => 1, 'line_total' => 1]);

        $c = $p->costStats();
        $this->assertSame('avg', $c['basis']);
        $this->assertEquals(31200000, $c['avg']); // the plan's example: 4 x 30jt + 6 x 32jt
        $this->assertEquals(32000000, $c['last']['cost']);
        $this->assertSame('Dist B', $c['last']['supplier']);
        $this->assertEquals(30000000, $c['min']['cost']);
        $this->assertEquals(32000000, $c['max']['cost']);
    }

    public function test_superuser_creates_user_with_temp_password_and_roles(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $roles = Role::whereIn('code', ['sales', 'project_manager'])->pluck('id')->all();
        $this->actingAs($su)->post('/users', [
            'name' => 'Andi', 'username' => 'andi', 'locale' => 'id', 'roles' => $roles, 'is_active' => '1', 'commission_pct' => 3, 'password' => 'temp1234',
        ])->assertRedirect('/users');

        $andi = User::where('username', 'andi')->first();
        $this->assertTrue($andi->must_change_password);
        $this->assertTrue($andi->hasRole('sales') && $andi->hasRole('project_manager'));
        $this->assertTrue(AuditLog::where('event', 'roles_changed')->where('auditable_id', $andi->id)->exists());
    }

    public function test_superuser_cannot_remove_own_superuser_role(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $sales = Role::where('code', 'sales')->value('id');
        $this->actingAs($su)->put("/users/{$su->id}", ['name' => $su->name, 'username' => $su->username, 'locale' => 'id', 'roles' => [$sales], 'is_active' => '1'])
            ->assertSessionHasErrors('roles');
        $this->assertTrue($su->fresh()->isSuperuser());
    }

    public function test_settings_saved_and_audited(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $payload = collect(config('avos.defaults'))->all();
        $payload['supplier_po_approval_threshold'] = 2000000;
        $this->actingAs($su)->put('/settings', $payload)->assertSessionHasNoErrors();
        $this->assertEquals(2000000, \App\Models\Setting::get('supplier_po_approval_threshold'));
        $this->assertTrue(AuditLog::where('event', 'setting_changed')->exists());
    }

    public function test_all_pages_render_for_superuser(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $su = $this->userWithRoles(['superuser']);
        $c = Customer::first();
        $p = Product::first();
        $s = Supplier::first();
        foreach (['/', '/customers', '/customers/create', "/customers/{$c->id}", "/customers/{$c->id}/edit", '/suppliers', '/suppliers/create', "/suppliers/{$s->id}/edit",
            '/products', '/products/create', "/products/{$p->id}", "/products/{$p->id}/edit", '/brands', '/users', '/users/create', "/users/{$su->id}/edit",
            '/warehouses', '/settings', '/audit-log', '/password'] as $url) {
            $this->actingAs($su)->get($url)->assertOk();
        }
    }
}
