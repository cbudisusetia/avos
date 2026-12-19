<?php

namespace Tests\Feature;

use App\Models\DemoLoan;
use App\Models\Product;
use App\Models\StockUnit;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DemoLoanTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_pool_loan_and_return(): void
    {
        $this->seedBase();
        $sales = $this->userWithRoles(['sales']);
        $wh = $this->userWithRoles(['warehouse']);
        $p = Product::create(['part_no' => 'STUDIO-X50', 'name' => 'Poly Studio X50', 'uom' => 'unit', 'is_serial_tracked' => true]);
        $a = StockUnit::create(['product_id' => $p->id, 'serial_no' => 'SN-A', 'qty' => 1, 'status' => 'in_stock', 'unit_cost' => 10000000]);
        $b = StockUnit::create(['product_id' => $p->id, 'serial_no' => 'SN-B', 'qty' => 1, 'status' => 'in_stock', 'unit_cost' => 10000000]);

        $this->actingAs($wh)->post(route('demo.units.mark'), ['units' => [$a->id]])->assertRedirect();
        $this->assertSame('demo', $a->fresh()->status);
        $this->assertTrue($a->fresh()->is_demo);
        $this->assertCount(1, StockUnit::available()->get()); // demo unit not offered for sale

        $this->actingAs($sales)->post(route('demo.store'), [
            'borrower_name' => 'Budi', 'borrower_company' => 'PT Contoh', 'location' => 'Ruang rapat lt. 12',
            'loan_date' => '2026-12-01', 'planned_return_date' => '2026-12-15', 'units' => [$a->id, $b->id], 'accessories' => [$a->id => 'Remote'],
        ])->assertRedirect();
        $loan = DemoLoan::firstOrFail();
        $this->assertSame('01/GEN-AVT/XII/2026', $loan->number);
        $this->assertSame(['loaned', 'loaned'], [$a->fresh()->status, $b->fresh()->status]);
        $this->actingAs($sales)->get(route('demo.print', $loan))->assertOk()->assertSee('SN-A')->assertSee('Remote');

        // Overdue reminder the day after the return date.
        $items = app(ReminderService::class)->collect(Carbon::parse('2026-12-16'));
        $this->assertTrue($items->contains(fn ($i) => $i['type'] === 'demo_return' && $i['urgent']));

        $this->actingAs($wh)->post(route('demo.return', $loan), ['returned_date' => '2026-12-16', 'return' => [$a->id => 1], 'condition' => [$a->id => 'Baik']])->assertRedirect();
        $this->assertSame('demo', $a->fresh()->status);
        $this->assertSame('partially_returned', $loan->fresh()->status);
        $this->actingAs($wh)->post(route('demo.return', $loan), ['returned_date' => '2026-12-17', 'return' => [$b->id => 1]])->assertRedirect();
        $this->assertSame('in_stock', $b->fresh()->status);
        $this->assertSame('returned', $loan->fresh()->status);

        $this->actingAs($wh)->post(route('demo.units.release', $a))->assertRedirect();
        $a->refresh();
        $this->assertSame(['in_stock', false, true], [$a->status, $a->is_demo, $a->is_ex_demo]);

        $this->actingAs($sales)->get(route('demo.index', ['tab' => 'done']))->assertOk()->assertSee('01/GEN-AVT/XII/2026');
        $this->actingAs($sales)->get(route('demo.index', ['tab' => 'units']))->assertOk();
    }
}
