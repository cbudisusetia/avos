<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\StockUnit;
use App\Models\Supplier;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;
    private Product $x50;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->supplier = Supplier::create(['code' => 'S1', 'name' => 'PT Distributor', 'payment_term_days' => 30]);
        $this->x50 = Product::create(['part_no' => 'X50', 'name' => 'Studio X50', 'is_serial_tracked' => true, 'category_id' => ProductCategory::where('code', 'hardware')->value('id')]);
    }

    private function payload(array $lines, array $extra = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id, 'date' => '2026-12-18', 'payment_term_days' => 30,
            'warehouse_id' => Warehouse::value('id'), 'lines' => $lines,
        ], $extra);
    }

    public function test_small_po_is_approved_and_numbered_on_submit(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->post('/purchase-orders', $this->payload([
            ['part_no' => 'CABLE-1', 'brand' => 'Generic', 'description' => 'HDMI cable', 'qty' => 2, 'uom' => 'Unit', 'unit_cost' => 250000, 'availability' => 'ready'],
        ], ['action' => 'submit']))->assertRedirect();

        $po = PurchaseOrder::first();
        $this->assertSame('approved', $po->status);
        $this->assertSame('01/PO-AVT/XII/2026', $po->number);
        $this->assertEquals(500000, $po->subtotal);
        $this->assertEquals(55000, $po->ppn);

        // Unknown part number became a product flagged for review, with its brand.
        $p = Product::where('part_no', 'CABLE-1')->first();
        $this->assertTrue($p->needs_review);
        $this->assertSame('Generic', $p->brand->name);
    }

    public function test_large_po_needs_superuser_approval(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->post('/purchase-orders', $this->payload([
            ['part_no' => 'X50', 'qty' => 2, 'unit_cost' => 30000000, 'availability' => 'indent', 'eta' => '2027-01-20'],
        ], ['action' => 'submit']))->assertRedirect();

        $po = PurchaseOrder::first();
        $this->assertSame('pending_approval', $po->status);
        $this->assertNull($po->number);
        $this->assertSame(1, ApprovalRequest::where('status', 'pending')->count());

        // Operations cannot approve.
        $this->actingAs($ops)->post("/purchase-orders/{$po->id}/approve")->assertForbidden();

        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->get('/approvals')->assertOk()->assertSee('PT Distributor');
        $this->actingAs($su)->post("/purchase-orders/{$po->id}/approve")->assertRedirect();
        $this->assertSame('approved', $po->fresh()->status);
        $this->assertNotNull($po->fresh()->number);
        $this->assertSame(0, ApprovalRequest::where('status', 'pending')->count());
    }

    public function test_superuser_po_is_auto_approved(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([
            ['part_no' => 'X50', 'qty' => 5, 'unit_cost' => 30000000, 'availability' => 'ready'],
        ], ['action' => 'submit']));
        $this->assertSame('approved', PurchaseOrder::first()->status);
    }

    public function test_indent_line_needs_eta(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->post('/purchase-orders', $this->payload([
            ['part_no' => 'X50', 'qty' => 1, 'unit_cost' => 1000, 'availability' => 'indent'],
        ]))->assertSessionHasErrors('lines.0.eta');
    }

    public function test_reject_returns_po_to_draft_for_changes(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->post('/purchase-orders', $this->payload([['part_no' => 'X50', 'qty' => 1, 'unit_cost' => 5000000, 'availability' => 'ready']], ['action' => 'submit']));
        $po = PurchaseOrder::first();
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post("/purchase-orders/{$po->id}/reject", ['note' => 'Price too high'])->assertRedirect();
        $this->assertSame('rejected', $po->fresh()->status);
        $this->actingAs($ops)->get("/purchase-orders/{$po->id}/edit")->assertOk();
    }

    public function test_eta_change_keeps_history(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([['part_no' => 'X50', 'qty' => 1, 'unit_cost' => 5000000, 'availability' => 'indent', 'eta' => '2027-01-10']], ['action' => 'submit']));
        $line = PurchaseOrder::first()->lines->first();
        $this->actingAs($su)->put("/purchase-orders/{$line->purchase_order_id}/lines/{$line->id}/eta", ['eta' => '2027-01-24', 'reason' => 'Supplier delay'])->assertRedirect();
        $this->assertSame('2027-01-24', $line->fresh()->eta->toDateString());
        $this->assertSame(1, $line->etaChanges()->count());
        $this->assertSame('2027-01-10', $line->etaChanges()->first()->old_eta->toDateString());
    }

    public function test_receive_with_serials_creates_stock_and_partial_status(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([
            ['part_no' => 'X50', 'qty' => 3, 'unit_cost' => 30000000, 'availability' => 'ready'],
            ['part_no' => 'CABLE-1', 'qty' => 10, 'unit_cost' => 100000, 'availability' => 'ready'],
        ], ['action' => 'submit']));
        $po = PurchaseOrder::with('lines')->first();
        [$xLine, $cLine] = [$po->lines[0], $po->lines[1]];
        Product::where('part_no', 'CABLE-1')->update(['is_serial_tracked' => false]);

        $wh = $this->userWithRoles(['warehouse']);
        $this->actingAs($wh)->get("/receiving/{$po->id}")->assertOk()->assertDontSee('30.000.000');

        // Wrong number of serials is rejected.
        $this->actingAs($wh)->post("/receiving/{$po->id}", ['date' => now()->toDateString(), 'lines' => [$xLine->id => ['qty' => 2, 'serials' => "SN1"]]])
            ->assertSessionHasErrors("lines.{$xLine->id}.serials");

        $this->actingAs($wh)->post("/receiving/{$po->id}", ['date' => now()->toDateString(), 'supplier_do_no' => 'SJ-77', 'lines' => [
            $xLine->id => ['qty' => 2, 'serials' => "SN1\nSN2"],
            $cLine->id => ['qty' => 10],
        ]])->assertRedirect();

        $this->assertSame('partial', $po->fresh()->status);
        $this->assertSame(2, StockUnit::where('product_id', $this->x50->id)->where('status', 'in_stock')->count());
        $this->assertEquals(10, StockUnit::whereHas('product', fn ($q) => $q->where('part_no', 'CABLE-1'))->sum('qty'));
        $this->assertEquals(30000000, StockUnit::where('serial_no', 'SN1')->value('unit_cost'));

        // Same serial cannot be received twice.
        $this->actingAs($wh)->post("/receiving/{$po->id}", ['date' => now()->toDateString(), 'lines' => [$xLine->id => ['qty' => 1, 'serials' => 'SN2']]])
            ->assertSessionHasErrors("lines.{$xLine->id}.serials");
        // Cannot receive more than ordered.
        $this->actingAs($wh)->post("/receiving/{$po->id}", ['date' => now()->toDateString(), 'lines' => [$xLine->id => ['qty' => 2, 'serials' => "SN3\nSN4"]]])
            ->assertSessionHasErrors("lines.{$xLine->id}.qty");

        $this->actingAs($wh)->post("/receiving/{$po->id}", ['date' => now()->toDateString(), 'lines' => [$xLine->id => ['qty' => 1, 'serials' => 'SN3']]])->assertRedirect();
        $this->assertSame('received', $po->fresh()->status);

        $summary = $this->x50->stockSummary();
        $this->assertEquals(3, $summary['free']);

        // Stock list and serial search for warehouse; sales cannot browse.
        $this->actingAs($wh)->get('/stock')->assertOk()->assertSee('X50');
        $this->actingAs($wh)->get('/stock/serial?q=SN2')->assertOk()->assertSee($po->number);
        $this->actingAs($this->userWithRoles(['sales']))->get('/stock')->assertForbidden();
    }

    public function test_project_po_reserves_received_goods(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $customer = \App\Models\Customer::create(['code' => 'C1', 'name' => 'PT A']);
        $project = \App\Models\Project::create(['code' => 'PRJ-2612-001', 'name' => 'Meeting rooms', 'customer_id' => $customer->id]);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([['part_no' => 'X50', 'qty' => 1, 'unit_cost' => 30000000, 'availability' => 'ready']], ['project_id' => $project->id, 'action' => 'submit']));
        $po = PurchaseOrder::first();
        $this->actingAs($su)->post("/receiving/{$po->id}", ['date' => now()->toDateString(), 'lines' => [$po->lines->first()->id => ['qty' => 1, 'serials' => 'SNP1']]]);
        $unit = StockUnit::where('serial_no', 'SNP1')->first();
        $this->assertSame('reserved', $unit->status);
        $this->assertSame($project->id, $unit->reserved_project_id);
    }

    public function test_drop_ship_po_cannot_be_received_into_warehouse(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([['part_no' => 'X50', 'qty' => 1, 'unit_cost' => 30000000, 'availability' => 'ready']], [
            'is_drop_ship' => 1, 'ship_to_name' => 'PT Customer', 'ship_to_address' => 'Jl. Customer 1', 'action' => 'submit',
        ]));
        $po = PurchaseOrder::first();
        $this->assertTrue($po->is_drop_ship);
        $this->assertNull($po->warehouse_id);
        $this->actingAs($su)->get("/receiving/{$po->id}")->assertNotFound();
        $this->actingAs($su)->get("/purchase-orders/{$po->id}/print")->assertOk()->assertSee('Drop ship');
    }

    public function test_supplier_invoice_and_payment(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([['part_no' => 'X50', 'qty' => 1, 'unit_cost' => 10000000, 'availability' => 'ready']], ['action' => 'submit']));
        $po = PurchaseOrder::first();
        $this->actingAs($su)->post("/purchase-orders/{$po->id}/supplier-invoices", ['number' => 'INV-9', 'date' => '2026-12-20', 'subtotal' => 10000000, 'ppn' => 1100000])->assertSessionHasNoErrors();
        $si = $po->supplierInvoices()->first();
        $this->assertSame('2027-01-19', $si->due_date->toDateString()); // + 30 days
        $this->actingAs($su)->post("/supplier-invoices/{$si->id}/payments", ['date' => '2027-01-10', 'amount' => 5000000])->assertSessionHasNoErrors();
        $this->assertSame('partial', $si->fresh()->status);
        $this->actingAs($su)->post("/supplier-invoices/{$si->id}/payments", ['date' => '2027-01-11', 'amount' => 6100000])->assertSessionHasNoErrors();
        $this->assertSame('paid', $si->fresh()->status);
        $this->actingAs($su)->post("/supplier-invoices/{$si->id}/payments", ['date' => '2027-01-12', 'amount' => 1])->assertSessionHasErrors('amount');
    }

    public function test_cost_average_uses_approved_po(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([['part_no' => 'X50', 'qty' => 4, 'unit_cost' => 30000000, 'availability' => 'ready']], ['date' => now()->toDateString(), 'action' => 'submit']));
        $this->assertEquals(30000000, $this->x50->costStats()['avg']);
    }

    public function test_pages_render(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $this->actingAs($su)->post('/purchase-orders', $this->payload([['part_no' => 'X50', 'qty' => 1, 'unit_cost' => 30000000, 'availability' => 'indent', 'eta' => now()->subDay()->toDateString()]], ['action' => 'submit']));
        $po = PurchaseOrder::first();
        foreach (['/', '/purchase-orders', '/purchase-orders/create', "/purchase-orders/{$po->id}", "/purchase-orders/{$po->id}/print", '/receiving', "/receiving/{$po->id}",
            '/stock', '/stock?all=1', "/stock/{$this->x50->id}", '/stock/incoming', '/stock/incoming?overdue=1', '/stock/serial', '/supplier-invoices', '/approvals'] as $url) {
            $this->actingAs($su)->get($url)->assertOk();
        }
        $this->actingAs($su)->get('/')->assertSee('X50'); // overdue ETA on dashboard
    }
}
