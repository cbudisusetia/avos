<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_proposes_and_superuser_approves(): void
    {
        $this->seedBase();
        $wh = $this->userWithRoles(['warehouse']);
        $boss = $this->userWithRoles(['superuser']);
        $cam = Product::create(['part_no' => 'CAM', 'name' => 'Camera', 'uom' => 'unit', 'is_serial_tracked' => true]);
        $cab = Product::create(['part_no' => 'CAB', 'name' => 'Cable', 'uom' => 'pcs']);
        StockUnit::create(['product_id' => $cam->id, 'serial_no' => 'C1', 'qty' => 1, 'status' => 'in_stock', 'unit_cost' => 1000]);
        StockUnit::create(['product_id' => $cab->id, 'qty' => 6, 'status' => 'in_stock', 'unit_cost' => 10, 'received_date' => '2026-01-01']);
        StockUnit::create(['product_id' => $cab->id, 'qty' => 4, 'status' => 'in_stock', 'unit_cost' => 12, 'received_date' => '2026-06-01']);

        $this->actingAs($wh)->post(route('stock-adjustments.store'), ['date' => '2026-12-19', 'reason' => 'Opname Des', 'rows' => [
            ['part_no' => 'CAM', 'missing' => 'C1', 'found' => 'C9'],
            ['part_no' => 'CAB', 'counted' => 7],
        ]])->assertRedirect();
        $adj = StockAdjustment::firstOrFail();
        $this->assertSame('pending', $adj->status);
        $this->assertSame(3, $adj->lines()->count());
        $this->assertSame('in_stock', StockUnit::where('serial_no', 'C1')->value('status')); // unchanged until approved
        $this->assertSame(1, ApprovalRequest::where('type', 'stock_adjustment')->where('status', 'pending')->count());

        $this->actingAs($wh)->post(route('stock-adjustments.decide', $adj), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($boss)->post(route('stock-adjustments.decide', $adj), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $adj->fresh()->status);
        $this->assertSame('written_off', StockUnit::where('serial_no', 'C1')->value('status'));
        $this->assertSame('in_stock', StockUnit::where('serial_no', 'C9')->value('status'));
        $this->assertEquals(7, StockUnit::where('product_id', $cab->id)->where('status', 'in_stock')->sum('qty'));
        $this->assertEquals(3, StockUnit::where('product_id', $cab->id)->where('status', 'written_off')->sum('qty')); // oldest lot first
        $this->assertEquals(3, StockUnit::where('product_id', $cab->id)->where('status', 'in_stock')->where('unit_cost', 10)->sum('qty'));

        $this->actingAs($boss)->get(route('stock-adjustments.show', $adj))->assertOk();
        $this->actingAs($wh)->get(route('stock-adjustments.index'))->assertOk();
        $this->actingAs($boss)->get(route('approvals.index'))->assertOk();
    }
}
