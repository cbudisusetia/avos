<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_only_superuser_manages_users_settings_and_audit(): void
    {
        foreach (['operations', 'sales', 'warehouse', 'project_manager'] as $role) {
            $u = $this->userWithRoles([$role]);
            $this->actingAs($u)->get('/users')->assertForbidden();
            $this->actingAs($u)->get('/settings')->assertForbidden();
            $this->actingAs($u)->get('/audit-log')->assertForbidden();
            $this->actingAs($u)->post('/users', [])->assertForbidden();
        }
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->get('/users')->assertOk();
        $this->actingAs($su)->get('/settings')->assertOk();
        $this->actingAs($su)->get('/audit-log')->assertOk();
    }

    public function test_warehouse_sees_products_but_never_cost(): void
    {
        $p = Product::create(['part_no' => 'X50', 'name' => 'Studio X50', 'manual_cost' => 31000000, 'list_price' => 40000000]);
        $wh = $this->userWithRoles(['warehouse']);
        $this->actingAs($wh)->get("/products/{$p->id}")->assertOk()->assertDontSee('31.000.000')->assertDontSee('40.000.000');
        $this->actingAs($wh)->getJson('/products/lookup?q=X50')->assertOk()->assertJsonPath('0.cost', null)->assertJsonPath('0.list_price', null);
        $this->actingAs($wh)->get('/customers')->assertForbidden();

        $sales = $this->userWithRoles(['sales']);
        $this->actingAs($sales)->get("/products/{$p->id}")->assertOk()->assertSee('31.000.000');
    }

    public function test_sales_can_manage_customers_but_not_suppliers_or_products(): void
    {
        $sales = $this->userWithRoles(['sales']);
        $this->actingAs($sales)->get('/customers/create')->assertOk();
        $this->actingAs($sales)->get('/suppliers')->assertOk();
        $this->actingAs($sales)->get('/suppliers/create')->assertForbidden();
        $this->actingAs($sales)->get('/products/create')->assertForbidden();
        $this->actingAs($sales)->post('/brands', ['name' => 'Poly'])->assertForbidden();
        $this->assertSame(0, Brand::count());
    }

    public function test_project_manager_only_can_view_customers(): void
    {
        $pm = $this->userWithRoles(['project_manager']);
        $this->actingAs($pm)->get('/customers')->assertOk();
        $this->actingAs($pm)->get('/customers/create')->assertForbidden();
    }

    public function test_combined_roles_get_both_rights(): void
    {
        $u = $this->userWithRoles(['sales', 'warehouse']);
        $this->assertTrue($u->canDo('stock.receive'));
        $this->assertTrue($u->canDo('quotations.manage'));
        $this->assertFalse($u->canDo('users.manage'));
    }
}
