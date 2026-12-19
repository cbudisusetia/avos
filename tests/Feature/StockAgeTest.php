<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockUnit;
use App\Models\Supplier;
use App\Services\StockAge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StockAgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_age_and_sales_history(): void
    {
        $this->seedBase();
        Carbon::setTestNow('2026-12-19');
        $p = Product::create(['part_no' => 'VF2', 'name' => 'Voyager Focus 2']);
        $sup = Supplier::create(['code' => 'S1', 'name' => 'Distributor']);
        $po = PurchaseOrder::create(['number' => '05/PO-AVT/IX/2026', 'supplier_id' => $sup->id, 'date' => '2026-09-10', 'status' => 'received']);
        $po->lines()->create(['product_id' => $p->id, 'description' => 'VF2', 'qty' => 10, 'unit_cost' => 1, 'line_total' => 10]);
        $po2 = PurchaseOrder::create(['number' => '01/PO-AVT/XII/2026', 'supplier_id' => $sup->id, 'date' => '2026-12-28', 'status' => 'approved']);
        $po2->lines()->create(['product_id' => $p->id, 'description' => 'VF2', 'qty' => 5, 'unit_cost' => 1, 'line_total' => 5]);

        // Opening stock (no goods receipt): age comes from the last PO on or before the stock-take date.
        StockUnit::create(['product_id' => $p->id, 'qty' => 3, 'status' => 'in_stock', 'unit_cost' => 100, 'received_date' => '2026-12-18']);
        StockUnit::create(['product_id' => $p->id, 'qty' => 1, 'status' => 'delivered', 'unit_cost' => 100, 'received_date' => '2026-12-18', 'delivered_date' => '2026-10-02']);

        $c = Customer::create(['code' => 'C1', 'name' => 'PT Pembeli']);
        $inv = Invoice::create(['type' => 'invoice', 'number' => '07/INV-AVT/XI/2026', 'customer_id' => $c->id, 'date' => '2026-11-20', 'due_date' => '2026-11-20', 'status' => 'paid', 'total' => 3000000]);
        $inv->lines()->create(['product_id' => $p->id, 'part_no' => 'VF2', 'description' => 'VF2', 'qty' => 2, 'unit_price' => 1500000, 'line_total' => 3000000]);
        $pi = Invoice::create(['type' => 'proforma', 'number' => '09/PI-AVT/XII/2026', 'customer_id' => $c->id, 'date' => '2026-12-10', 'due_date' => '2026-12-10', 'status' => 'issued', 'total' => 1]);
        $pi->lines()->create(['product_id' => $p->id, 'description' => 'VF2', 'qty' => 1, 'unit_price' => 1, 'line_total' => 1]);

        $a = app(StockAge::class)->forProducts([$p->id])[$p->id];
        $this->assertSame('2026-09-10', $a['oldest']->toDateString());
        $this->assertTrue($a['estimated']);
        $this->assertSame(100, $a['days']);
        $this->assertSame('2026-11-20', $a['last_sold']->toDateString()); // proforma ignored
        $this->assertSame('07/INV-AVT/XI/2026', $a['last_invoice']);

        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->get(route('stock.index'))->assertOk()->assertSee('100 hari*')->assertSee('07/INV-AVT/XI/2026');
        $this->actingAs($ops)->get(route('stock.show', $p))->assertOk()->assertSee('Riwayat penjualan')->assertSee('PT Pembeli')->assertSee('1.500.000')->assertDontSee('09/PI-AVT/XII/2026');

        // A part sold on an imported invoice before it existed in AVOS is linked once the product is created.
        $old = Invoice::create(['type' => 'invoice', 'number' => '02/INV-AVT/III/2026', 'customer_id' => $c->id, 'date' => '2026-03-02', 'due_date' => '2026-03-02', 'status' => 'paid', 'total' => 1]);
        $line = $old->lines()->create(['part_no' => '875L3AA#ABB', 'description' => 'Table stand', 'qty' => 1, 'unit_price' => 1, 'line_total' => 1]);
        $stand = Product::create(['part_no' => '875L3AA', 'name' => 'X70 Table Stand']);
        $this->assertSame($stand->id, $line->fresh()->product_id);

        $wh = $this->userWithRoles(['warehouse']);
        $this->actingAs($wh)->get(route('stock.show', $p))->assertOk()->assertSee('PT Pembeli')->assertDontSee('1.500.000');
    }
}
