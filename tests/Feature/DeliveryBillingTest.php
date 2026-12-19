<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockUnit;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryBillingTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;
    private Product $x50;
    private Product $cable;
    private User $ops;
    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->customer = Customer::create(['code' => 'C1', 'name' => 'PT Pelanggan', 'payment_term_days' => 14, 'withholds_pph23' => true]);
        $hw = ProductCategory::where('code', 'hardware')->value('id');
        $this->x50 = Product::create(['part_no' => 'X50', 'name' => 'Studio X50', 'is_serial_tracked' => true, 'warranty_months' => 12, 'category_id' => $hw]);
        $this->cable = Product::create(['part_no' => 'CAB', 'name' => 'HDMI cable', 'is_serial_tracked' => false, 'category_id' => $hw]);
        $this->ops = $this->userWithRoles(['operations']);
        $this->boss = $this->userWithRoles(['superuser']);
    }

    private function stock(Product $p, array $serials, float $cost, ?string $date = '2026-11-01', array $extra = []): void
    {
        if ($serials) {
            foreach ($serials as $s) {
                StockUnit::create(array_merge(['product_id' => $p->id, 'serial_no' => $s, 'qty' => 1, 'status' => 'in_stock', 'unit_cost' => $cost, 'received_date' => $date], $extra));
            }
        }
    }

    private function order(string $kind = 'simple', array $terms = [], ?float $priceX50 = 30000000): SalesOrder
    {
        $lines = [
            ['item_group' => 'product', 'part_no' => 'X50', 'description' => 'Studio X50', 'qty' => 2, 'uom' => 'Unit', 'unit_price' => $priceX50],
            ['item_group' => 'product', 'part_no' => 'CAB', 'description' => 'HDMI cable', 'qty' => 10, 'uom' => 'Unit', 'unit_price' => 100000],
            ['item_group' => 'service', 'description' => 'Installation', 'qty' => 1, 'uom' => 'Lot', 'unit_price' => 5000000],
        ];

        return app(SalesService::class)->createOrder(['customer_id' => $this->customer->id, 'customer_po_no' => 'PO-'.uniqid(), 'customer_po_date' => '2026-12-18', 'kind' => $kind],
            null, $lines, $terms ?: [['label' => 'Full 14 days after DO', 'percent' => 100, 'trigger' => 'do', 'offset_days' => 14]], $this->ops);
    }

    private function line(SalesOrder $o, string $part) { return $o->lines->firstWhere('part_no', $part); }

    public function test_do_picks_fifo_and_issues_number_with_warranty(): void
    {
        $this->stock($this->x50, ['SN-NEW'], 25000000, '2026-12-01');
        $this->stock($this->x50, ['SN-OLD1', 'SN-OLD2'], 24000000, '2026-10-01');
        StockUnit::create(['product_id' => $this->cable->id, 'qty' => 6, 'status' => 'in_stock', 'unit_cost' => 50000, 'received_date' => '2026-09-01']);
        StockUnit::create(['product_id' => $this->cable->id, 'qty' => 20, 'status' => 'in_stock', 'unit_cost' => 60000, 'received_date' => '2026-11-01']);
        $o = $this->order();

        $this->actingAs($this->ops)->post('/delivery', [
            'sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct',
            'lines' => [$this->line($o, 'X50')->id => ['qty' => 2, 'serials' => ''], $this->line($o, 'CAB')->id => ['qty' => 10]],
        ])->assertRedirect();

        $do = DeliveryOrder::first();
        $this->assertSame('01/DO-AVT/XII/2026', $do->number);
        $this->actingAs($this->ops)->post(route('delivery.sj.store', $do), ['sj_date' => '2026-12-18', 'sj_vehicle' => 'Grandmax B 1234 XYZ', 'sj_driver' => 'Joko'])->assertRedirect(route('delivery.sj', $do));
        $this->assertSame('01/SJ-AVT/XII/2026', $do->fresh()->sj_number);
        $this->actingAs($this->ops)->get(route('delivery.sj', $do))->assertOk()->assertSee('SURAT JALAN')->assertSee('Joko');
        $this->assertSame('issued', $do->status);
        $sold = StockUnit::where('status', 'delivered')->where('product_id', $this->x50->id)->pluck('serial_no')->sort()->values()->all();
        $this->assertSame(['SN-OLD1', 'SN-OLD2'], $sold);
        $unit = StockUnit::where('serial_no', 'SN-OLD1')->first();
        $this->assertSame('2026-12-18', $unit->warranty_start->toDateString());
        $this->assertSame('2027-12-18', $unit->warranty_end->toDateString());
        // Cable: 6 from the old lot + 4 split from the new lot.
        $this->assertEquals(16, StockUnit::where('product_id', $this->cable->id)->where('status', 'in_stock')->sum('qty'));
        $this->assertEquals(6 * 50000 + 4 * 60000, $do->lines->firstWhere('part_no', 'CAB')->cost_total);
        $this->assertSame('delivered', $o->fresh()->status);
        $this->actingAs($this->ops)->get("/delivery/{$do->id}/print")->assertOk()->assertSee('SN-OLD1');
    }

    public function test_reserved_units_of_other_projects_are_not_picked(): void
    {
        $other = Project::create(['code' => 'PRJ-2612-099', 'name' => 'Other', 'customer_id' => $this->customer->id]);
        $this->stock($this->x50, ['SN-RES'], 24000000, '2026-10-01', ['status' => 'reserved', 'reserved_project_id' => $other->id]);
        $this->stock($this->x50, ['SN-FREE'], 24000000);
        $o = $this->order();
        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct',
            'lines' => [$this->line($o, 'X50')->id => ['qty' => 2]]])->assertSessionHasErrors();
        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct',
            'lines' => [$this->line($o, 'X50')->id => ['qty' => 1, 'serials' => 'SN-RES']]])->assertSessionHasErrors();
        $this->assertSame('reserved', StockUnit::where('serial_no', 'SN-RES')->value('status'));
        $this->assertSame(0, DeliveryOrder::where('status', 'issued')->count());
    }

    public function test_below_cost_needs_superuser_approval(): void
    {
        $this->stock($this->x50, ['SN1'], 31000000);
        $o = $this->order('simple', [], 30000000);
        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct',
            'lines' => [$this->line($o, 'X50')->id => ['qty' => 1, 'serials' => 'SN1']]])->assertRedirect();
        $do = DeliveryOrder::first();
        $this->assertSame('pending_approval', $do->status);
        $this->assertNull($do->number);
        $this->assertSame(1, ApprovalRequest::where('type', 'do_below_cost')->where('status', 'pending')->count());

        $this->actingAs($this->ops)->post("/delivery/{$do->id}/approve")->assertForbidden();
        $this->actingAs($this->boss)->post("/delivery/{$do->id}/approve")->assertRedirect();
        $this->assertSame('issued', $do->fresh()->status);
        $this->assertSame('delivered', StockUnit::where('serial_no', 'SN1')->value('status'));
    }

    public function test_payment_before_delivery_blocks_do_without_override(): void
    {
        $this->stock($this->x50, ['SN1', 'SN2'], 20000000);
        $o = $this->order('simple', [['label' => 'Full before delivery', 'percent' => 100, 'trigger' => 'before_delivery', 'offset_days' => 0]]);
        $payload = ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct', 'lines' => [$this->line($o, 'X50')->id => ['qty' => 1]]];
        $this->actingAs($this->ops)->post('/delivery', $payload)->assertSessionHasErrors('unpaid_override');
        $this->actingAs($this->ops)->post('/delivery', $payload + ['unpaid_override' => 1])->assertSessionHasErrors('unpaid_override');

        // PI paid in full → DO allowed.
        $this->actingAs($this->ops)->post("/orders/{$o->id}/proforma", ['payment_term_id' => $o->paymentTerms->first()->id, 'date' => '2026-12-18'])->assertRedirect();
        $pi = Invoice::where('type', 'proforma')->first();
        $this->assertSame('01/PI-AVT/XII/2026', $pi->number);
        $this->actingAs($this->ops)->post('/payments', ['customer_id' => $this->customer->id, 'date' => '2026-12-18', 'amount' => $pi->expected_payment,
            'allocations' => [$pi->id => ['amount' => $pi->expected_payment]]])->assertRedirect();
        $this->assertSame('paid', $pi->fresh()->status);
        $this->actingAs($this->ops)->post('/delivery', $payload)->assertRedirect();
        $this->assertSame(1, DeliveryOrder::where('status', 'issued')->count());
    }

    public function test_invoice_once_per_po_with_pph23_and_payment_of_several_invoices(): void
    {
        $this->stock($this->x50, ['A1', 'A2', 'B1', 'B2'], 20000000);
        StockUnit::create(['product_id' => $this->cable->id, 'qty' => 50, 'status' => 'in_stock', 'unit_cost' => 50000, 'received_date' => '2026-09-01']);
        $o = $this->order();
        $x = $this->line($o, 'X50')->id;
        $c = $this->line($o, 'CAB')->id;
        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct', 'lines' => [$x => ['qty' => 1]]]);

        // Partial delivery: no invoice yet for this customer.
        $this->actingAs($this->ops)->post("/orders/{$o->id}/invoice", ['date' => '2026-12-18'])->assertSessionHasErrors('order');

        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-19', 'method' => 'direct', 'lines' => [$x => ['qty' => 1], $c => ['qty' => 10]]]);
        $this->actingAs($this->ops)->post("/orders/{$o->id}/invoice", ['date' => '2026-12-19'])->assertRedirect();
        $inv = Invoice::where('type', 'invoice')->first();
        $this->assertSame('01/INV-AVT/XII/2026', $inv->number);
        $this->assertSame('final', $inv->kind);
        $this->assertEquals(61000000 + 5000000, $inv->dpp);
        $this->assertEquals(round(66000000 * 0.11), $inv->ppn);
        $this->assertEquals(100000, $inv->pph23); // 2% of 5,000,000 service
        $this->assertEquals($inv->total - 100000, $inv->expected_payment);
        $this->assertTrue($inv->meterai_needed);
        $this->assertSame('2027-01-02', $inv->due_date->toDateString());
        $this->assertSame('invoiced', $o->fresh()->status);
        $this->assertSame(1, $inv->withholdings()->where('tax_type', 'pph23')->count());

        // Second order, then one transfer pays both invoices.
        $o2 = $this->order();
        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o2->id, 'date' => '2026-12-19', 'method' => 'direct',
            'lines' => [$this->line($o2, 'X50')->id => ['qty' => 2], $this->line($o2, 'CAB')->id => ['qty' => 10]]]);
        $this->actingAs($this->ops)->post("/orders/{$o2->id}/invoice", ['date' => '2026-12-19'])->assertRedirect();
        $inv2 = Invoice::where('type', 'invoice')->latest('id')->first();
        $sum = $inv->expected_payment + $inv2->expected_payment - 1000;
        $this->actingAs($this->ops)->post('/payments', ['customer_id' => $this->customer->id, 'date' => '2026-12-28', 'amount' => $sum, 'reference' => 'TRF-1',
            'allocations' => [$inv->id => ['amount' => $inv->expected_payment], $inv2->id => ['amount' => $inv2->expected_payment - 1000, 'write_off' => 1000, 'note' => 'bank fee']]])->assertRedirect();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame('paid', $inv2->fresh()->status);
    }

    public function test_dp_invoice_is_deducted_from_final_invoice_and_wapu(): void
    {
        $this->customer->update(['is_wapu' => true, 'withholds_pph22' => true, 'withholds_pph23' => false]);
        $this->stock($this->x50, ['A1', 'A2'], 20000000);
        StockUnit::create(['product_id' => $this->cable->id, 'qty' => 50, 'status' => 'in_stock', 'unit_cost' => 50000, 'received_date' => '2026-09-01']);
        $o = $this->order('simple', [
            ['label' => 'DP 30%', 'percent' => 30, 'trigger' => 'order', 'offset_days' => 0, 'is_down_payment' => true],
            ['label' => 'Balance', 'percent' => 70, 'trigger' => 'do', 'offset_days' => 14],
        ]);
        $dpTerm = $o->paymentTerms->firstWhere('is_down_payment', true);
        $this->actingAs($this->ops)->post("/orders/{$o->id}/proforma", ['payment_term_id' => $dpTerm->id, 'date' => '2026-12-18']);
        $pi = Invoice::where('type', 'proforma')->first();
        $this->assertEquals(round(66000000 * 0.3), $pi->dpp);
        $this->actingAs($this->ops)->post('/payments', ['customer_id' => $this->customer->id, 'date' => '2026-12-18', 'amount' => $pi->expected_payment,
            'allocations' => [$pi->id => ['amount' => $pi->expected_payment]]]);
        $this->actingAs($this->ops)->post("/invoices/{$pi->id}/convert", ['date' => '2026-12-18', 'issue_faktur' => 0])->assertRedirect();
        $dpInv = Invoice::where('type', 'invoice')->where('kind', 'down_payment')->first();
        $this->assertSame('paid', $dpInv->status);
        $this->assertFalse($dpInv->issue_faktur);
        $this->assertSame('converted', $pi->fresh()->status);

        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-19', 'method' => 'direct',
            'lines' => [$this->line($o, 'X50')->id => ['qty' => 2], $this->line($o, 'CAB')->id => ['qty' => 10]]])->assertRedirect();
        $this->actingAs($this->ops)->post("/orders/{$o->id}/invoice", ['date' => '2026-12-19'])->assertRedirect();
        $final = Invoice::where('type', 'invoice')->where('kind', 'final')->first();
        $this->assertEquals(66000000 * 0.3, $final->dp_deduction);
        $this->assertEquals(66000000 * 0.7, $final->dpp);
        $this->assertEquals($final->ppn, $final->ppn_collected_by_customer);
        $this->assertSame('03', $final->faktur_code);
        $this->assertEquals(round(66000000 * 0.7 * 61 / 66 * 0.015), $final->pph22);
        $this->assertEquals($final->dpp - $final->pph22, $final->expected_payment);
    }

    public function test_drop_ship_do_records_serials_without_touching_stock(): void
    {
        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Distributor']);
        $o = $this->order();
        $po = PurchaseOrder::create(['supplier_id' => $supplier->id, 'date' => '2026-12-18', 'status' => 'approved', 'number' => '01/PO-AVT/XII/2026', 'is_drop_ship' => true, 'sales_order_id' => $o->id]);
        $po->lines()->create(['product_id' => $this->x50->id, 'sales_order_line_id' => $this->line($o, 'X50')->id, 'description' => 'Studio X50', 'qty' => 2, 'unit_cost' => 24000000, 'line_total' => 48000000]);

        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'drop_ship', 'purchase_order_id' => $po->id,
            'lines' => [$this->line($o, 'X50')->id => ['qty' => 2, 'serials' => "DS1\nDS2"]]])->assertRedirect();
        $do = DeliveryOrder::first();
        $this->assertTrue($do->is_drop_ship);
        $this->assertSame('issued', $do->status);
        $this->assertSame(2, StockUnit::where('status', 'delivered')->whereIn('serial_no', ['DS1', 'DS2'])->count());
        $this->assertSame(0, StockUnit::where('status', 'in_stock')->count());
        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_bast_only_by_pm_and_starts_project_warranty(): void
    {
        $pm = $this->userWithRoles(['project_manager']);
        $sales = $this->userWithRoles(['sales']);
        $this->stock($this->x50, ['P1', 'P2'], 20000000);
        $o = $this->order('project');
        $o->project->update(['pm_user_id' => $pm->id]);
        $this->actingAs($pm)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct', 'lines' => [$this->line($o, 'X50')->id => ['qty' => 2]]])->assertRedirect();
        $this->assertNull(StockUnit::where('serial_no', 'P1')->value('warranty_start'));

        $this->actingAs($sales)->get("/projects/{$o->project_id}/bast/create")->assertForbidden();
        $this->actingAs($pm)->post("/projects/{$o->project_id}/bast", ['date' => '2027-01-10', 'scope' => "Install video bar\nTraining"])->assertRedirect();
        $bast = $o->project->basts()->first();
        $this->assertSame('01/BAST-AVT/I/2027', $bast->number);
        $this->actingAs($pm)->post("/bast/{$bast->id}/sign", ['signed_date' => '2027-01-12'])->assertRedirect();
        $u = StockUnit::where('serial_no', 'P1')->first();
        $this->assertSame('2027-01-12', $u->warranty_start->toDateString());
        $this->assertSame('2028-01-12', $u->warranty_end->toDateString());
        $this->assertSame('bast_signed', $o->project->fresh()->status);
        $this->assertEquals(1, $o->fresh()->lines->firstWhere('item_group', 'service')->qty_delivered);
    }

    public function test_project_with_two_customer_pos_and_bast_per_po(): void
    {
        $pm = $this->userWithRoles(['project_manager']);
        $this->stock($this->x50, ['J1', 'J2', 'S1', 'S2'], 20000000);
        StockUnit::create(['product_id' => $this->cable->id, 'qty' => 10, 'status' => 'in_stock', 'unit_cost' => 50000, 'received_date' => '2026-09-01']);
        $jkt = $this->order('project');
        $jkt->project->update(['pm_user_id' => $pm->id]);
        $sby = app(SalesService::class)->createOrder(['customer_id' => $this->customer->id, 'customer_po_no' => 'PO-SITE-2', 'customer_po_date' => '2026-12-18', 'kind' => 'project', 'project_id' => $jkt->project_id],
            null, [['item_group' => 'product', 'part_no' => 'X50', 'description' => 'Studio X50', 'qty' => 2, 'uom' => 'Unit', 'unit_price' => 30000000],
                ['item_group' => 'service', 'description' => 'Installation site 2', 'qty' => 1, 'uom' => 'Lot', 'unit_price' => 5000000]],
            [['label' => 'Full 30 days after BAST', 'percent' => 100, 'trigger' => 'bast', 'offset_days' => 30]], $this->ops);
        $this->assertSame($jkt->project_id, $sby->project_id);
        $this->assertSame(2, $jkt->project->salesOrders()->count());

        $this->actingAs($pm)->post('/delivery', ['sales_order_id' => $jkt->id, 'date' => '2026-12-18', 'method' => 'direct', 'lines' => [$this->line($jkt, 'X50')->id => ['qty' => 2, 'serials' => "J1\nJ2"], $this->line($jkt, 'CAB')->id => ['qty' => 10]]])->assertRedirect();
        $this->actingAs($pm)->post('/delivery', ['sales_order_id' => $sby->id, 'date' => '2026-12-19', 'method' => 'direct', 'lines' => [$sby->lines->firstWhere('part_no', 'X50')->id => ['qty' => 2, 'serials' => "S1\nS2"]]])->assertRedirect();

        // BAST for the first PO only: its units get warranty, the second PO's do not, project not yet complete.
        $this->actingAs($pm)->post("/projects/{$jkt->project_id}/bast", ['date' => '2027-01-10', 'sales_order_id' => $jkt->id, 'scope' => 'Site 1'])->assertRedirect();
        $b1 = $jkt->project->basts()->first();
        $this->actingAs($pm)->post("/bast/{$b1->id}/sign", ['signed_date' => '2027-01-12'])->assertRedirect();
        $this->assertNotNull(StockUnit::where('serial_no', 'J1')->value('warranty_start'));
        $this->assertNull(StockUnit::where('serial_no', 'S1')->value('warranty_start'));
        $this->assertNotSame('bast_signed', $jkt->project->fresh()->status);
        $this->assertEquals(0, $sby->fresh()->lines->firstWhere('item_group', 'service')->qty_delivered);

        $this->actingAs($pm)->post("/projects/{$jkt->project_id}/bast", ['date' => '2027-02-01', 'sales_order_id' => $sby->id, 'scope' => 'Site 2'])->assertRedirect();
        $b2 = $jkt->project->basts()->latest('id')->first();
        $this->actingAs($pm)->post("/bast/{$b2->id}/sign", ['signed_date' => '2027-02-03'])->assertRedirect();
        $this->assertSame('2027-02-03', StockUnit::where('serial_no', 'S1')->first()->warranty_start->toDateString());
        $this->assertSame('bast_signed', $jkt->project->fresh()->status);

        // Each PO is invoiced on its own.
        $this->actingAs($this->ops)->post("/orders/{$jkt->id}/invoice", ['date' => '2027-01-12'])->assertRedirect();
        $this->actingAs($this->ops)->post("/orders/{$sby->id}/invoice", ['date' => '2027-02-03'])->assertRedirect();
        $this->assertSame(2, Invoice::where('type', 'invoice')->where('project_id', $jkt->project_id)->count());

        // Billing pack: invoice, kuitansi, letter, DO and BAST of that PO print together.
        $inv = Invoice::where('sales_order_id', $sby->id)->firstOrFail();
        $do = DeliveryOrder::where('sales_order_id', $sby->id)->firstOrFail();
        $this->actingAs($this->ops)->get(route('invoices.pack', $inv))->assertOk()->assertSee($do->number)->assertSee($b2->number)->assertDontSee($b1->number);
        $this->actingAs($this->ops)->get(route('invoices.pack.print', [$inv, 'docs' => ['invoice', 'kuitansi', 'letter', 'do:'.$do->id, 'bast:'.$b2->id, 'bast:'.$b1->id]]))
            ->assertOk()->assertSee('KUITANSI')->assertSee('SURAT PERMOHONAN PEMBAYARAN')->assertSee('DELIVERY ORDER')->assertSee($b2->number)->assertDontSee($b1->number)->assertSee('rupiah');
        $this->actingAs($this->ops)->post(route('invoices.files', $inv), ['category' => 'faktur_pajak', 'file' => \Illuminate\Http\UploadedFile::fake()->create('FP.pdf', 20, 'application/pdf')])->assertRedirect();
        $this->actingAs($this->ops)->get(route('invoices.pack', $inv))->assertSee('FP.pdf');
    }

    public function test_returns_rma_replace_and_credit_note(): void
    {
        $this->stock($this->x50, ['A1', 'A2'], 20000000, '2026-10-01');
        $this->stock($this->x50, ['S1'], 20000000, '2026-11-15');
        StockUnit::create(['product_id' => $this->cable->id, 'qty' => 50, 'status' => 'in_stock', 'unit_cost' => 50000, 'received_date' => '2026-09-01']);
        $o = $this->order();
        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct',
            'lines' => [$this->line($o, 'X50')->id => ['qty' => 2], $this->line($o, 'CAB')->id => ['qty' => 10]]])->assertRedirect();
        $do = DeliveryOrder::first();
        $this->actingAs($this->ops)->post("/orders/{$o->id}/invoice", ['date' => '2026-12-18'])->assertRedirect();
        $inv = Invoice::where('type', 'invoice')->first();
        $a1 = StockUnit::where('serial_no', 'A1')->first();
        $a2 = StockUnit::where('serial_no', 'A2')->first();
        $s1 = StockUnit::where('serial_no', 'S1')->first();
        $this->assertSame(['delivered', 'delivered', 'in_stock'], [$a1->status, $a2->status, $s1->status]);

        // RMA: A1 taken in, principal swaps it for a new serial that goes back to the customer.
        $this->actingAs($this->ops)->post('/returns', ['delivery_order_id' => $do->id, 'date' => '2026-12-20', 'resolution' => 'rma', 'reason' => 'Mati total',
            'items' => [$a1->id => 1]])->assertRedirect();
        $rma = \App\Models\CustomerReturn::firstOrFail();
        $this->assertSame('01/RET-AVT/XII/2026', $rma->number);
        $this->assertSame(['in_service', 'open'], [$a1->fresh()->status, $rma->status]);
        $row = $rma->units()->first();
        $this->actingAs($this->ops)->post(route('returns.resolve', [$rma, $row]), ['result' => 'swapped', 'serial_no' => 'NEW1', 'resolved_date' => '2027-01-10'])->assertRedirect();
        $new = StockUnit::where('serial_no', 'NEW1')->firstOrFail();
        $this->assertSame(['delivered', $this->customer->id], [$new->status, $new->customer_id]);
        $this->assertSame('written_off', $a1->fresh()->status);
        $this->assertSame('closed', $rma->fresh()->status);

        // Replace now: A2 swapped with S1 from stock, same warranty end; A2 waits for the claim.
        $this->actingAs($this->ops)->post('/returns', ['delivery_order_id' => $do->id, 'date' => '2026-12-21', 'resolution' => 'replace', 'reason' => 'Dead pixel',
            'items' => [$a2->id => 1], 'replacement' => [$a2->id => $s1->id]])->assertRedirect();
        $s1->refresh();
        $this->assertSame(['delivered', $this->customer->id, $a2->warranty_end?->toDateString()], [$s1->status, $s1->customer_id, $s1->warranty_end?->toDateString()]);
        $this->assertSame(['in_service', null], [$a2->fresh()->status, $a2->fresh()->customer_id]);

        // Credit: 3 of the 10 cables back to stock, nota retur on the invoice. Warehouse may not credit.
        $cable = StockUnit::where('product_id', $this->cable->id)->where('status', 'delivered')->firstOrFail();
        $wh = $this->userWithRoles(['warehouse']);
        $this->actingAs($wh)->post('/returns', ['delivery_order_id' => $do->id, 'date' => '2026-12-22', 'resolution' => 'credit', 'reason' => 'Lebih',
            'items' => [$cable->id => 3], 'invoice_id' => $inv->id])->assertForbidden();
        $balance = $inv->balance();
        $this->actingAs($this->ops)->post('/returns', ['delivery_order_id' => $do->id, 'date' => '2026-12-22', 'resolution' => 'credit', 'reason' => 'Lebih',
            'items' => [$cable->id => 3], 'invoice_id' => $inv->id])->assertRedirect();
        $this->assertEquals(7, $cable->fresh()->qty);
        $this->assertEquals(1, StockUnit::where('product_id', $this->cable->id)->where('status', 'in_stock')->where('qty', 3)->count());
        $ret = \App\Models\CustomerReturn::where('resolution', 'credit')->firstOrFail();
        $this->assertEquals(300000, $ret->credit_amount);
        $this->assertEquals(33000, $ret->credit_ppn); // 11% effective
        $this->assertEquals(round($balance - 333000, 2), $inv->fresh()->balance());
        $this->actingAs($this->ops)->get(route('returns.print', $ret))->assertOk()->assertSee('NOTA RETUR');
        $this->actingAs($this->ops)->get(route('returns.index'))->assertOk();
    }

    public function test_cancel_customer_po_needs_superuser_and_issues_30_pct_penalty(): void
    {
        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Distributor']);
        $o = $this->order();
        $po = PurchaseOrder::create(['supplier_id' => $supplier->id, 'date' => '2026-12-18', 'status' => 'approved', 'number' => '01/PO-AVT/XII/2026', 'sales_order_id' => $o->id]);
        $po->lines()->create(['product_id' => $this->x50->id, 'sales_order_line_id' => $this->line($o, 'X50')->id, 'description' => 'Studio X50', 'qty' => 2, 'unit_cost' => 24000000, 'line_total' => 48000000]);
        $this->stock($this->x50, ['R1'], 20000000, '2026-11-01', ['status' => 'reserved', 'reserved_sales_order_line_id' => $this->line($o, 'X50')->id]);

        $sug = app(\App\Services\OrderCancellation::class)->suggest($o->fresh('lines'));
        $this->assertEquals(18000000, $sug['penalty']); // 30% of 2 x 30,000,000 indent

        $this->actingAs($this->ops)->post(route('orders.cancel', $o), ['reason' => 'Customer batal proyek', 'penalty' => 18000000])->assertRedirect();
        $this->assertSame(['pending', 'open'], [$o->fresh()->cancel_status, $o->fresh()->status]);
        $this->actingAs($this->ops)->post(route('orders.cancel.decide', $o), ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($this->boss)->post(route('orders.cancel.decide', $o), ['decision' => 'approve'])->assertRedirect();
        $o->refresh();
        $this->assertSame(['cancelled', 'approved'], [$o->status, $o->cancel_status]);
        $this->assertSame('in_stock', StockUnit::where('serial_no', 'R1')->value('status'));
        $pen = Invoice::findOrFail($o->penalty_invoice_id);
        $this->assertSame(['penalty', 0.0, 18000000.0, false], [$pen->kind, (float) $pen->ppn, (float) $pen->expected_payment, (bool) $pen->issue_faktur]);
        $this->assertSame(0, $o->paymentTerms()->whereIn('status', ['pending', 'triggered'])->count());
        $this->actingAs($this->ops)->get(route('orders.show', $o))->assertOk()->assertSee($pen->number);
    }

    public function test_cancel_do_returns_units_superuser_only(): void
    {
        $this->stock($this->x50, ['C1'], 20000000);
        $o = $this->order();
        $this->actingAs($this->ops)->post('/delivery', ['sales_order_id' => $o->id, 'date' => '2026-12-18', 'method' => 'direct', 'lines' => [$this->line($o, 'X50')->id => ['qty' => 1]]]);
        $do = DeliveryOrder::first();
        $this->actingAs($this->ops)->post("/delivery/{$do->id}/cancel", ['reason' => 'wrong'])->assertForbidden();
        $this->actingAs($this->boss)->post("/delivery/{$do->id}/cancel", ['reason' => 'wrong'])->assertRedirect();
        $this->assertSame('cancelled', $do->fresh()->status);
        $this->assertSame('01/DO-AVT/XII/2026', $do->fresh()->number);
        $this->assertSame('in_stock', StockUnit::where('serial_no', 'C1')->value('status'));
        $this->assertEquals(0, $this->line($o->fresh('lines'), 'X50')->qty_delivered);
    }
}
