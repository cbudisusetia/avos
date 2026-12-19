<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Project;
use App\Services\Import\ProjectImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProjectImportTest extends TestCase
{
    use RefreshDatabase;

    /** Made-up workbook in the "AVT Project Costing 3.5" layout. */
    private function costing(string $account, string $terms, array $rows, array $header = []): string
    {
        $s = (new Spreadsheet)->getActiveSheet();
        $s->setTitle('Costing');
        $s->fromArray([
            ['AVT Project Costing 3.5'], [],
            ['Account/Project Name :', null, null, $account, null, 'Date PO (Est.) :', null, $header['po'] ?? null],
            ['Account Contact Name / Email:', null, null, 'Budi', null, 'Date DO (Est.) :', null, $header['do'] ?? null],
            ['AVT Sales Account Manager :', null, null, 'Rina', null, 'Date BAST (Est.) :', null, $header['bast'] ?? null],
            ['Terms of Payment :', null, null, $terms, null, 'Date Final Payment/PL :'],
            ['Note :', null, null, null, null, 'Invoice No. :', null, $header['inv'] ?? null],
            [],
            ['No.', 'Brand', 'SKU/Part No.', 'Product Description', 'Quantity', 'Price to AVT', 'Total Price AVT', 'Margin', null, 'Quote to Cust.', 'Total Quote', null, 'Distri', 'Terms'],
        ]);
        $r = 10;
        foreach ($rows as $row) {
            $s->fromArray($row, null, 'A'.$r++);
        }
        $s->fromArray([null, null, null, null, null, 'TOTAL', 1, null, null, 'TOTAL', 1], null, 'A'.$r++);
        $s->fromArray([null, null, 'Overhead Cost', 'Shipment / Courier Delivery (Document, Goods)', null, null, 250000], null, 'A'.$r++);
        $s->fromArray([null, null, null, null, 'AVT Sales Comm.', null, 100000], null, 'A'.$r);
        $path = tempnam(sys_get_temp_dir(), 'pc').'.xlsx';
        (new Xlsx($s->getParent()))->save($path);

        return $path;
    }

    public function test_running_projects_are_imported(): void
    {
        $this->seedBase();
        $ops = $this->userWithRoles(['operations']);
        $c = Customer::create(['code' => 'TSG', 'name' => 'Tiga Sisi Group (3SG)']);
        $dp = Invoice::create(['type' => 'invoice', 'number' => '38/INV-AVT/X/2026', 'customer_id' => $c->id, 'date' => '2026-10-05', 'due_date' => '2026-10-05', 'status' => 'paid', 'total' => 1]);

        $done = $this->costing('TIGA SISI GROUP (3SG) / LAPP Kabel Indonesia', 'DP 50%; PL 50% after BAST', [
            ['Hardware'],
            [1, 'Poly', 'A9DD8AA', 'Poly Studio V12', 3, 10800000, null, null, null, 15250000, null, null, 'SPI', '30 days'],
            [2, null, null, 'Local Material I (cables)', 1, 1851347, null, null, null, null, 0, null, 'Tokopedia'],
            ['Professional Services (Implementation / Support / Manage Service)'],
            [1, null, 'AVT-IMP01', 'Implementation Services', 1, 3000000, null, null, null, 3000000],
        ], ['po' => 46297, 'bast' => 46338, 'inv' => "DP 50% : 38/INV-AVT/X/2026\nPL 50% : 13/INV-AVT/XI/2026"]);
        $indent = $this->costing('Vale', '30 days', [
            ['Hardware'],
            ['STM-SO26-018 - SUMBAWA'],
            [1, 'Poly', 'AV1E3AA', 'Poly Studio V72', 2, 56587281, null, null, null, 66200000, null, null, 'IMI'],
            [2, 'Poly', 'U98X3PV', '3 Year Partner Poly+ Studio V72', 2, 6505932, null, null, null, 9600000, null, null, 'IMI'],
            ['VEI-SO26-006 - JAKARTA'],
            [1, 'Poly', 'AV1E3AA', 'Poly Studio V72', 1, 56587281, null, null, null, 66200000, null, null, 'IMI'],
        ]);

        $batch = app(ProjectImporter::class)->stage([$done => 'PC 3SG LAPP.xlsx', $indent => 'PC Vale.xlsx'], $ops);
        $rows = $batch->rows->keyBy('file_name');
        $tsg = $rows['PC 3SG LAPP.xlsx'];
        $vale = $rows['PC Vale.xlsx'];
        $this->assertSame('bast_signed', $tsg->data['options']['status']);
        $this->assertSame('LAPP Kabel Indonesia', $tsg->data['options']['end_user']);
        $this->assertSame(['STM-SO26-018 - SUMBAWA', 'VEI-SO26-006 - JAKARTA'], $vale->data['groups']);

        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk()->assertSee('Vale');
        $this->actingAs($ops)->get(route('imports.row', $vale))->assertOk()->assertSee('STM-SO26-018');

        // Vale: one customer per site PO, paid 30 days after BAST.
        $this->actingAs($ops)->post(route('imports.options', $vale), [
            'name' => 'Vale VC rooms', 'customer' => 'PT Vale Eksplorasi Indonesia', 'end_user' => '', 'status' => 'active',
            'dp_pct' => 0, 'trigger' => 'bast', 'days' => 30,
            'groups' => [
                ['po_no' => 'STM-SO26-018', 'po_date' => '2026-11-20', 'customer' => 'PT Sumbawa Timur Mining'],
                ['po_no' => 'VEI-SO26-006', 'po_date' => '2026-11-21', 'customer' => ''],
            ],
            'import' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $p = Project::where('import_file', 'PC Vale.xlsx')->firstOrFail();
        $this->assertSame('active', $p->status);
        $this->assertCount(2, $p->salesOrders);
        $stm = $p->salesOrders->firstWhere('customer_po_no', 'STM-SO26-018');
        $this->assertSame('PT Sumbawa Timur Mining', $stm->customer->name);
        $this->assertSame('PT Vale Eksplorasi Indonesia', $p->salesOrders->firstWhere('customer_po_no', 'VEI-SO26-006')->customer->name);
        $this->assertEquals(151600000, $stm->dpp);
        $this->assertSame('service', $stm->lines->firstWhere('part_no', 'U98X3PV')->item_group); // Poly+ = service (PPh 23)
        $this->assertEquals(56587281, $stm->lines->firstWhere('part_no', 'AV1E3AA')->est_unit_cost);
        $this->assertSame('bast', $stm->paymentTerms->first()->trigger);
        $this->assertSame(30, (int) $stm->paymentTerms->first()->offset_days);
        $this->assertSame('open', $stm->status);

        // Imported with the wrong settings: undo, then import again with invoice 20 linked to the Sumbawa PO.
        $stmCust = $stm->customer;
        $inv20 = Invoice::create(['type' => 'invoice', 'number' => '20/INV-AVT/XII/2026', 'customer_id' => $stmCust->id, 'date' => '2026-12-10', 'due_date' => '2027-01-09', 'status' => 'issued', 'total' => 1]);
        $this->actingAs($ops)->get(route('imports.row', $vale))->assertSee(__('Undo this project import'));
        $this->actingAs($ops)->post(route('imports.undo-project', $vale))->assertSessionHasNoErrors();
        $this->assertNull(Project::find($p->id));
        $this->assertSame('pending', $vale->fresh()->status);
        $this->assertDatabaseMissing('sales_orders', ['customer_po_no' => 'STM-SO26-018']);
        $this->actingAs($ops)->post(route('imports.options', $vale), [
            'name' => 'Vale VC rooms', 'customer' => 'PT Vale Eksplorasi Indonesia', 'end_user' => '', 'status' => 'implementation',
            'dp_pct' => 0, 'trigger' => 'bast', 'days' => 30, 'extra_invoices' => '20/INV-AVT/XII/2026',
            'groups' => [
                ['po_no' => 'STM-SO26-018', 'po_date' => '2026-11-20', 'customer' => 'PT Sumbawa Timur Mining'],
                ['po_no' => 'VEI-SO26-006', 'po_date' => '2026-11-21', 'customer' => ''],
            ],
            'import' => 1,
        ])->assertSessionHasNoErrors();
        $p = Project::where('import_file', 'PC Vale.xlsx')->firstOrFail();
        $stm = $p->salesOrders()->where('customer_po_no', 'STM-SO26-018')->first();
        $this->assertSame($p->id, $inv20->fresh()->project_id);
        $this->assertSame($stm->id, $inv20->fresh()->sales_order_id);
        $this->assertSame('open', $stm->status); // goods not delivered yet: DO still to come

        // 3SG: done, BAST signed, end user LAPP, DP invoice linked, local material as project cost.
        $this->actingAs($ops)->post(route('imports.confirm', $batch), ['rows' => [$tsg->id]])->assertSessionHasNoErrors();
        $p2 = Project::where('import_file', 'PC 3SG LAPP.xlsx')->firstOrFail();
        $this->assertSame('bast_signed', $p2->status);
        $this->assertSame('2026-10-02', $p2->est_start_date->toDateString());
        $this->assertSame('2026-11-12', $p2->bast_date->toDateString());
        $this->assertSame('TSG', $p2->customer->code);
        $this->assertSame('reseller', $p2->customer->fresh()->type);
        $this->assertSame('LAPP Kabel Indonesia', $p2->endUser->name);
        $order = $p2->salesOrders->first();
        $this->assertSame('invoiced', $order->status);
        $this->assertEquals(48750000, $order->dpp);
        $this->assertCount(2, $order->lines);
        $this->assertSame($p2->id, $dp->fresh()->project_id);
        $this->assertSame(['local_material', 'shipment'], $p2->costLines->pluck('category')->sort()->values()->all());
        $this->assertSame([50.0, 50.0], $order->paymentTerms->pluck('percent')->map(fn ($x) => (float) $x)->all());

        $this->actingAs($ops)->get(route('projects.show', $p2))->assertOk()->assertSee('LAPP Kabel Indonesia')->assertSee('Margin bersih');
        $this->actingAs($ops)->get(route('projects.index', ['q' => 'LAPP']))->assertOk()->assertSee($p2->code);
        $this->actingAs($ops)->get(route('orders.show', $order))->assertOk();
    }
}
