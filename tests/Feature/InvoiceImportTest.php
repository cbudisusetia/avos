<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ImportRow;
use App\Models\Invoice;
use App\Services\DocumentNumber;
use App\Services\Import\CustomerInvoiceImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class InvoiceImportTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->dir = sys_get_temp_dir().'/avos-inv-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** Made-up invoice in the Avitek v4 layout. */
    private function make(string $file, array $o = []): string
    {
        $o += ['title' => 'INVOICE', 'label' => 'Invoice No. :', 'number' => '08/INV-AVT/X/2026', 'customer' => 'PT Pelanggan Contoh',
            'lines' => [['9T9J3AA', 'Poly Voyager Focus 2 Headset', 2, 2820000]], 'dp' => null, 'balance' => false, 'terms' => 'Full payment before delivery'];
        $s = (new Spreadsheet)->getActiveSheet();
        $s->fromArray([
            [null, null, 'PT Avion Visi Teknologi', null, $o['title']],
            [null, null, 'SCBD'], [null, null, 'Jakarta'],
            [null, null, 'Jakarta Selatan 12190', null, 'Date :', 46324],
            [null, null, null, null, $o['label'], $o['number']],
            [null, null, null, null, 'PO No. :', 'PO-123'],
            [null, null, null, null, 'Sales Rep. :', 'Inside Sales'],
            [],
            ['Bill To:', null, null, null, 'Delivered To:'],
            [$o['customer'], null, null, null, $o['customer']],
            ['Jl. Contoh 1', null, null, null, 'Jl. Kirim 2'],
            ['Jakarta', null, null, null, 'Jakarta'],
            ['Attn. To:', null, 'Ibu Finance', null, 'Attn. To:', 'Bpk. Gudang'],
            [null, null, 'finance@contoh.test'],
            [],
            ['No.', 'Part Number', null, 'Description', null, 'Quantity', 'Unit Price', 'Total'],
        ]);
        $r = 17;
        $sub = 0;
        foreach ($o['lines'] as $i => [$p, $d, $q, $u]) {
            $s->fromArray([$i + 1, $p, null, $d, null, $q, $u, $q * $u], null, 'A'.$r++);
            $sub += $q * $u;
        }
        $ppn = $sub * 0.11;
        $s->fromArray([null, null, null, null, null, null, 'Sub Total', $sub], null, 'A'.$r++);
        $s->fromArray([null, null, null, null, null, null, 'PPN 11%', $ppn], null, 'A'.$r++);
        $s->fromArray([null, null, null, null, null, null, 'Grand Total', $sub + $ppn], null, 'A'.$r++);
        if ($o['dp']) {
            $s->fromArray([null, null, null, null, null, null, 'DP '.$o['dp'].'%', ($sub + $ppn) * $o['dp'] / 100], null, 'A'.$r++);
            if ($o['balance']) {
                $s->fromArray([null, null, null, null, null, null, 'Balance to pay', ($sub + $ppn) * (100 - $o['dp']) / 100], null, 'A'.$r++);
            }
        }
        $s->setCellValue('A'.$r++, 'Terms and Conditions');
        $s->setCellValue('A'.$r++, '1. Payment terms : '.$o['terms']);
        $s->setCellValue('G'.$r, 'Authorized By');
        $s->setCellValue('G'.($r + 5), 'Indri');
        $path = $this->dir.'/'.$file;
        (new Xlsx($s->getParent()))->save($path);

        return $path;
    }

    public function test_invoices_are_staged_and_imported(): void
    {
        $ops = $this->userWithRoles(['operations']);
        Customer::create(['code' => 'DMK', 'name' => 'PT. Dheri', 'withholds_pph23' => true]); // matched despite "PT." vs "PT"
        $specs = [
            'ELT INV08 rev ProINV-23 Poly VF2 AVT 2609.xlsx' => [], // name says ProINV but the title says INVOICE
            'ELT ProINV-23 Poly VF2 AVT 2609.xlsx' => ['title' => 'PROFORMA INVOICE', 'label' => 'Proforma Invoice No. :', 'number' => '23/PI-AVT/IX/2026'],
            'Agoda INV09 Encorepro 2506 - Copy.xlsx' => ['number' => '09/INV-AVT/VI/2026', 'customer' => 'Agoda', 'terms' => '30 days after PO date'],
            'Agoda INV09 Encorepro 2506.xlsx' => ['number' => '09/INV-AVT/VI/2026', 'customer' => 'Agoda', 'terms' => '30 days after PO date'],
            'Collega INV-16 PolyV72 AVT 2611.xlsx' => ['number' => '16/INV-AVT/XI/2026', 'customer' => 'PT Collega', 'dp' => 50,
                'lines' => [[null, 'Video conference camera poly studio v72 include warranty', 1, 66000000]]],
            'DMK INV-16 Poly Mission615 2609 pelunasan.xlsx' => ['number' => '16/INV-AVT/IX/2026', 'customer' => 'PT Dheri', 'dp' => 50, 'balance' => true,
                'lines' => [['C01C3AA', 'Poly Mission 615', 100, 1630000], [null, 'Jasa instalasi', 1, 1000000]]],
        ];
        $files = [];
        foreach ($specs as $name => $o) {
            $files[$this->make($name, $o)] = $name;
        }
        $batch = app(CustomerInvoiceImporter::class)->stage($files, $ops);
        $rows = $batch->rows->keyBy('file_name');

        $this->assertSame('pending', $rows['ELT INV08 rev ProINV-23 Poly VF2 AVT 2609.xlsx']->status);
        $this->assertSame('proforma', $rows['ELT ProINV-23 Poly VF2 AVT 2609.xlsx']->reason);
        $this->assertContains($rows['Agoda INV09 Encorepro 2506 - Copy.xlsx']->reason, ['superseded', 'duplicate_file']);
        $this->assertSame('pending', $rows['Agoda INV09 Encorepro 2506.xlsx']->status);
        $this->assertSame('pending', $rows['Agoda INV09 Encorepro 2506.xlsx']->status);

        // The list of unpaid invoices ticks "Not paid yet" on the review page.
        $this->actingAs($ops)->post(route('imports.unpaid'), ['unpaid' => "9/INV-AVT/VI/2026 Agoda\n16/INV-AVT/XI/2026"])->assertSessionHasNoErrors();
        $this->assertSame(['09/INV-AVT/VI/2026', '16/INV-AVT/XI/2026'], CustomerInvoiceImporter::unpaidNumbers());
        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk()->assertSee('name="open[]" value="'.$rows['Agoda INV09 Encorepro 2506.xlsx']->id.'" form="confirm-form" checked', false);

        $ids = $batch->rows()->where('status', 'pending')->pluck('id')->all();
        $agoda = $rows['Agoda INV09 Encorepro 2506.xlsx'];
        $this->actingAs($ops)->post(route('imports.confirm', $batch), ['rows' => $ids, 'open' => [$agoda->id]])->assertSessionHasNoErrors();

        $paid = Invoice::where('number', '08/INV-AVT/X/2026')->firstOrFail();
        $this->assertSame('paid', $paid->status);
        $this->assertEquals(6260400, $paid->total);
        $this->assertEquals($paid->expected_payment, $paid->paid_amount);
        $this->assertNotNull($paid->faktur_exported_at); // history stays out of the Coretax export

        $open = Invoice::where('number', '09/INV-AVT/VI/2026')->firstOrFail();
        $this->assertSame('issued', $open->status);
        $this->assertEquals(6260400, $open->total);
        $this->assertSame('2026-11-28', $open->due_date->toDateString()); // 29 Oct + 30 days
        $this->assertEquals($open->total, $open->balance());

        $dp = Invoice::where('number', '16/INV-AVT/XI/2026')->firstOrFail();
        $this->assertSame('paid', $dp->status); // imported before being ticked
        $this->actingAs($ops)->post(route('imports.unpaid'), ['unpaid' => "09/INV-AVT/VI/2026\n16/INV-AVT/XI/2026"]);
        $dp->refresh();
        $this->assertSame('issued', $dp->status);
        $this->assertEquals(0, $dp->paid_amount);
        $this->assertSame('down_payment', $dp->kind);
        $this->assertEquals(36630000, $dp->total);
        $this->assertEquals(33000000, $dp->dpp);
        $this->assertCount(1, $dp->lines);

        $final = Invoice::where('number', '16/INV-AVT/IX/2026')->firstOrFail();
        $this->assertSame('final', $final->kind);
        $this->assertEquals(82000000, $final->dp_deduction);
        $this->assertEquals(round(164000000 * 1.11 / 2, 2), (float) $final->total);
        $this->assertEquals(10000, $final->pph23); // 2% of the service share left after DP (1 jt x 50%)

        $this->assertSame('DMK', $final->customer->code);
        $this->assertTrue(Customer::where('name', 'PT Pelanggan Contoh')->exists());
        $this->assertSame('17/INV-AVT/XI/2026', app(DocumentNumber::class)->next('INV', now()->setDate(2026, 11, 30)));
        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk();
        $this->actingAs($ops)->get(route('imports.row', $agoda))->assertOk()->assertSee('Agoda');
        $this->actingAs($ops)->get(route('invoices.show', $open))->assertOk();
        $this->actingAs($ops)->get(route('invoices.print', $final))->assertOk();
        $this->actingAs($ops)->get(route('invoices.index'))->assertOk();
    }

    public function test_invoice_number_used_twice_can_be_kept_with_suffix(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $c = \App\Models\Customer::create(['code' => 'X1', 'name' => 'PT Lama']);
        \App\Models\Invoice::create(['type' => 'invoice', 'number' => '08/INV-AVT/XI/2026', 'customer_id' => $c->id, 'date' => '2026-11-05', 'due_date' => '2026-11-19', 'status' => 'paid']);
        $batch = \App\Models\ImportBatch::create(['kind' => 'customer_invoice', 'source' => 't', 'created_by' => $ops->id]);
        $row = $batch->rows()->create(['file_name' => 'FWD INV-08.xlsx', 'file_hash' => 'h', 'number' => '08/INV-AVT/XI/2026', 'data' => ['number' => '08/INV-AVT/XI/2026', 'lines' => []]]);

        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk()->assertSee(__('Keep as -B'));
        $this->actingAs($ops)->post(route('imports.renumber', $row))->assertSessionHasNoErrors();
        $this->assertSame('08/INV-AVT/XI/2026-B', $row->fresh()->number);
    }

    public function test_invoice_made_from_pi_template_still_has_its_number(): void
    {
        $path = $this->make('Karunia INV Logitech2.xlsx', ['label' => 'PI No. :', 'number' => '04/INV-AVT/I/2026']);
        $d = app(\App\Services\Import\CustomerInvoiceParser::class)->parse($path, 'Karunia INV Logitech2.xlsx');
        $this->assertFalse($d['is_proforma']);
        $this->assertSame('04/INV-AVT/I/2026', $d['number']);
    }
}
