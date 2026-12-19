<?php

namespace Tests\Feature;

use App\Models\ImportRow;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockUnit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class OpeningStockTest extends TestCase
{
    use RefreshDatabase;

    private function sheet(array $rows): string
    {
        $s = new Spreadsheet;
        $s->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'os').'.xlsx';
        (new Xlsx($s))->save($path);

        return $path;
    }

    public function test_opname_plus_valuation_rows_are_staged_and_booked(): void
    {
        $this->seedBase();
        $ops = $this->userWithRoles(['operations']);
        $existing = Product::create(['part_no' => '8X228AA', 'name' => 'Poly Blackwire 3220', 'is_serial_tracked' => false]);

        $opname = $this->sheet([
            ['REAL Stock On-Hand 18 December 2026'], [],
            ['SKU', 'Material Description', 'QTY', 'Remark'],
            ['8X228AA', 'Poly Blackwire 3220 Stereo USB-C Headset', 56, null],
            ['9T9J5AA', 'Poly Voyager Focus 2 USB-C Headset', 3, '2 unit for Elementa'],
        ]);
        $valuation = $this->sheet([
            [null, 'PT. AVION VISI TEKNOLOGI'], [null, 'Inventory Valuation'], [],
            ['Item No.', 'Item Description', 'OB Qty', 'OB Value', 'Qty In', 'Value In', 'Qty Out', 'Value Out', 'Quantity', 'Bal Value'],
            ['8X228AA', 'POLY Blackwire 3220', '0,00', '0,00', '77,00', '31.520.000,00', '77,00', '31.520.000,00', '0,00', '0,00'],
            ['9T9J5AA#AC3', 'POLY Voyager Focus 2', '0,00', '0,00', '228,00', '515.136.057,00', '228,00', '515.136.057,00', '0,00', '0,00'],
            ['AP2-12', 'Astrogate POD', '0,00', '0,00', '4,00', '0,00', '0,00', '0,00', '4,00', '0,00'],
            ['AJ8V4AA', 'POLY Voyager Legend 50-M', '0,00', '0,00', '50,00', '82.500.000,00', '32,00', '52.800.000,00', '18,00', '29.700.000,00'],
            ['875L3AA', 'POLY Studio X70 Table Stand', '0,00', '0,00', '2,00', '3.532.000,00', '3,00', '5.298.000,00', '-1,00', '-1.766.000,00'],
            ['8X228AA#ABB', 'POLY Blackwire 3220 EU', '0,00', '0,00', '1,00', '0,00', '0,00', '0,00', '1,00', '0,00'],
        ]);

        $this->actingAs($ops)->post(route('imports.stock'), [
            'opname' => new UploadedFile($opname, 'opname.xlsx', null, null, true),
            'valuation' => new UploadedFile($valuation, 'inventory.xls', null, null, true),
        ])->assertRedirect();

        $rows = ImportRow::all()->keyBy('number');
        $this->assertSame('pending', $rows['8X228AA']->status);
        $this->assertEquals(409350.65, $rows['8X228AA']->data['unit_cost']); // 31.52 jt / 77
        $this->assertEquals(round(515136057 / 228, 2), $rows['9T9J5AA']->data['unit_cost']); // #AC3 matched to base part
        $this->assertSame('pending', $rows['AP2-12']->status); // qty left, balance value 0
        $this->assertSame('pending', $rows['AJ8V4AA']->status); // still in stock (Chris), cost from balance
        $this->assertEquals(1650000, $rows['AJ8V4AA']->data['unit_cost']);
        $this->assertSame('negative', $rows['875L3AA']->reason);
        $this->assertSame('in_opname', $rows['8X228AA#ABB']->reason);

        $batch = $rows['8X228AA']->batch;
        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk()->assertSee('Astrogate POD');
        $this->actingAs($ops)->post(route('imports.confirm', $batch), [
            'rows' => [$rows['8X228AA']->id, $rows['9T9J5AA']->id, $rows['AP2-12']->id], 'date' => '2026-12-18',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(56, StockUnit::where('product_id', $existing->id)->sum('qty'));
        $focus = Product::findByPartNo('9T9J5AA#AC3');
        $this->assertSame('9T9J5AA', $focus->part_no);
        $this->assertTrue($focus->needs_review);
        $units = StockUnit::where('product_id', $focus->id)->orderBy('id')->get();
        if ($focus->is_serial_tracked) {
            $this->assertCount(3, $units);
            $this->assertStringContainsString('Elementa', $units[0]->notes);
            $this->assertStringNotContainsString('Elementa', $units[2]->notes);
        }
        $this->assertEquals(3, $units->sum('qty'));
        $this->assertSame('2026-12-18', $units[0]->received_date->toDateString());
        $this->assertSame(1, StockAdjustment::count());
        $this->assertSame('imported', $rows['AP2-12']->fresh()->status);
    }
}
