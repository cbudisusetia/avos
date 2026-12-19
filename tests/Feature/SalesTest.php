<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->customer = Customer::create(['code' => 'C1', 'name' => 'PT Pelanggan', 'payment_term_days' => 14]);
    }

    private function quotePayload(array $extra = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id, 'date' => '2026-12-18', 'subject' => 'Meeting room',
            'lines' => [
                ['item_group' => 'product', 'part_no' => 'X50', 'brand' => 'Poly', 'description' => 'Studio X50', 'qty' => 2, 'uom' => 'Unit', 'unit_price' => 30000000, 'unit_cost' => 24000000],
                ['item_group' => 'service', 'description' => 'Installation', 'qty' => 1, 'uom' => 'Lot', 'unit_price' => 5000000, 'unit_cost' => 2000000],
            ],
            'pterms' => [['label' => 'Full payment', 'percent' => 100, 'trigger' => 'do', 'offset_days' => 14]],
        ], $extra);
    }

    private function approvedQuote(): Quotation
    {
        $sales = $this->userWithRoles(['sales']);
        $this->actingAs($sales)->post('/quotations', $this->quotePayload(['action' => 'submit']))->assertRedirect();
        $q = Quotation::first();
        $boss = $this->userWithRoles(['superuser']);
        $this->actingAs($boss)->post("/quotations/{$q->id}/approve")->assertRedirect();

        return $q->fresh();
    }

    public function test_sales_quotation_waits_for_approval_and_gets_number(): void
    {
        $sales = $this->userWithRoles(['sales']);
        $this->actingAs($sales)->post('/quotations', $this->quotePayload(['action' => 'submit']))->assertRedirect();
        $q = Quotation::first();
        $this->assertSame('submitted', $q->status);
        $this->assertNull($q->number);
        $this->assertEquals(65000000, $q->subtotal_product + $q->subtotal_service);
        $this->assertEquals(50000000, $q->cost_total);
        $this->assertSame(1, ApprovalRequest::where('status', 'pending')->count());

        // Sales cannot approve.
        $this->actingAs($sales)->post("/quotations/{$q->id}/approve")->assertForbidden();

        $boss = $this->userWithRoles(['superuser']);
        $this->actingAs($boss)->get('/approvals')->assertOk()->assertSee('PT Pelanggan');
        $this->actingAs($boss)->post("/quotations/{$q->id}/approve")->assertRedirect();
        $q->refresh();
        $this->assertSame('approved', $q->status);
        $this->assertSame('01/QUO-AVT/XII/2026', $q->number);
        $this->actingAs($sales)->get("/quotations/{$q->id}/print")->assertOk()->assertSee('01/QUO-AVT/XII/2026');
        $this->actingAs($sales)->get("/quotations/{$q->id}/excel")->assertOk();
    }

    public function test_payment_terms_must_total_100(): void
    {
        $sales = $this->userWithRoles(['sales']);
        $this->actingAs($sales)->post('/quotations', $this->quotePayload(['pterms' => [['label' => 'DP', 'percent' => 30, 'trigger' => 'order']]]))
            ->assertSessionHasErrors('pterms');
    }

    public function test_sales_sees_only_own_quotations(): void
    {
        $q = $this->approvedQuote();
        $other = $this->userWithRoles(['sales']);
        $this->actingAs($other)->get("/quotations/{$q->id}")->assertForbidden();
        $this->actingAs($q->sales)->get("/quotations/{$q->id}")->assertOk();
    }

    public function test_revision_supersedes_original(): void
    {
        $q = $this->approvedQuote();
        $this->actingAs($q->sales)->post("/quotations/{$q->id}/revise")->assertRedirect();
        $rev = Quotation::where('parent_id', $q->id)->first();
        $this->assertSame(1, $rev->revision);
        $this->assertSame('draft', $rev->status);
        $this->assertCount(2, $rev->lines);
    }

    public function test_project_order_from_quotation_creates_project_code(): void
    {
        $q = $this->approvedQuote();
        $this->actingAs($q->sales)->post('/orders', [
            'quotation_id' => $q->id, 'customer_id' => $q->customer_id, 'customer_po_no' => 'PO-CUST-1',
            'customer_po_date' => '2026-12-18', 'kind' => 'project', 'project_name' => 'Ruang rapat lt. 5',
            'est_start_date' => '2026-12-20',
        ])->assertRedirect();

        $order = SalesOrder::first();
        $this->assertSame('project', $order->kind);
        $this->assertCount(2, $order->lines);
        $this->assertEquals($q->total, $order->total);
        $this->assertSame('PRJ-2612-001', $order->project->code);
        $this->assertTrue($order->project->accountManagers->contains($q->sales));
        $this->assertSame('won', $q->fresh()->status);
        $this->actingAs($q->sales)->get("/projects/{$order->project_id}")->assertOk()->assertSee('PRJ-2612-001');

        // Same customer PO number cannot be entered twice.
        $this->actingAs($q->sales)->post('/orders', [
            'customer_id' => $q->customer_id, 'customer_po_no' => 'PO-CUST-1', 'customer_po_date' => '2026-12-18', 'kind' => 'simple',
            'lines' => [['item_group' => 'product', 'description' => 'x', 'qty' => 1, 'unit_price' => 1]],
        ])->assertSessionHasErrors('customer_po_no');
    }

    public function test_repeat_order_without_quotation(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->post('/orders', [
            'customer_id' => $this->customer->id, 'customer_po_no' => 'PO-77', 'customer_po_date' => '2026-12-18', 'kind' => 'simple',
            'lines' => [['item_group' => 'product', 'part_no' => 'CAB', 'description' => 'Cable', 'qty' => 3, 'uom' => 'Unit', 'unit_price' => 100000]],
            'pterms' => [['label' => 'Full', 'percent' => 100, 'trigger' => 'do', 'offset_days' => 14]],
        ])->assertRedirect();
        $o = SalesOrder::first();
        $this->assertNull($o->project_id);
        $this->assertEquals(300000, $o->subtotal_product);
        $this->assertEquals(333000, $o->total);
    }

    public function test_order_can_add_a_new_delivery_site_and_rejects_other_customers_site(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $other = \App\Models\Customer::create(['code' => 'OTH', 'name' => 'Other']);
        $foreign = $other->sites()->create(['name' => 'HQ', 'address' => 'Somewhere']);
        $base = ['customer_id' => $this->customer->id, 'customer_po_date' => '2026-12-18', 'kind' => 'simple',
            'lines' => [['item_group' => 'product', 'description' => 'Cable', 'qty' => 1, 'unit_price' => 1000]]];
        $this->actingAs($ops)->get('/orders/create')->assertOk()->assertSee(__('New delivery site'));
        $this->actingAs($ops)->post('/orders', $base + ['customer_po_no' => 'PO-S1', 'site_id' => $foreign->id])->assertSessionHasErrors('site_id');
        $this->actingAs($ops)->post('/orders', $base + ['customer_po_no' => 'PO-S2', 'site_id' => 'new', 'new_site_name' => 'Bali office', 'new_site_address' => 'Jl. Bali 1'])->assertRedirect();
        $o = SalesOrder::where('customer_po_no', 'PO-S2')->first();
        $this->assertSame('Bali office', $o->site->name);
        $this->assertSame($this->customer->id, $o->site->customer_id);
    }

    public function test_overdue_customer_needs_superuser_override(): void
    {
        $sales = $this->userWithRoles(['sales']);
        $sales2 = $this->userWithRoles(['superuser']);
        $so = SalesOrder::create(['customer_po_no' => 'OLD', 'customer_po_date' => '2026-10-01', 'customer_id' => $this->customer->id, 'sales_user_id' => $sales->id]);
        Invoice::create(['type' => 'invoice', 'number' => '01/INV-AVT/X/2026', 'customer_id' => $this->customer->id, 'sales_order_id' => $so->id, 'date' => '2026-10-01', 'due_date' => '2026-10-15', 'status' => 'issued', 'total' => 1000000]);

        $payload = ['customer_id' => $this->customer->id, 'customer_po_no' => 'NEW', 'customer_po_date' => '2026-12-18', 'kind' => 'simple',
            'lines' => [['item_group' => 'product', 'description' => 'x', 'qty' => 1, 'unit_price' => 1000]]];
        $this->actingAs($sales)->post('/orders', $payload)->assertSessionHasErrors('customer_id');
        $this->actingAs($sales)->post('/orders', $payload + ['overdue_override' => 1])->assertSessionHasErrors('overdue_override');
        $this->actingAs($sales2)->post('/orders', $payload + ['overdue_override' => 1])->assertRedirect();
        $this->assertTrue(SalesOrder::where('customer_po_no', 'NEW')->first()->overdue_override);
    }

    public function test_warehouse_cannot_open_orders(): void
    {
        $wh = $this->userWithRoles(['warehouse']);
        $this->actingAs($wh)->get('/orders')->assertForbidden();
        $this->actingAs($wh)->get('/quotations')->assertForbidden();
        $this->actingAs($wh)->get('/projects')->assertForbidden();
    }
}
