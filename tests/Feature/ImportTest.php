<?php

namespace Tests\Feature;

use App\Models\DocumentSequence;
use App\Models\ImportRow;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\DocumentNumber;
use App\Services\Import\SupplierPoImporter;
use App\Services\Import\SupplierPoParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->dir = sys_get_temp_dir().'/avos-import-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** A made-up PO in the Avitek template layout. */
    private function makePo(string $file, array $o = []): string
    {
        $o += ['number' => '04/PO-AVT/XII/2026', 'date' => '2 December 2026', 'supplier' => 'PT Contoh Distribusi', 'deliver' => 'PT Avion Visi Teknologi',
            'drop' => false, 'lines' => [['Poly B22X6AA', 'Poly Studio A2 Table Microphone', 2, 1000000]], 'terms' => '30 days net after goods delivery'];
        $s = (new Spreadsheet)->getActiveSheet();
        $s->fromArray([
            ['PURCHASE ORDER'],
            [null, null, null, 'Date :', $o['date']],
            [null, null, null, 'PO No. :', $o['number']],
            [null, null, null, 'Quote No. :', 'Q-123'],
            ['To:', null, null, $o['drop'] ? 'Deliver To  (DROP SHIP):' : 'Deliver To:'],
            [$o['supplier'], null, null, null, $o['deliver']],
            ['Jl. Distributor 1', null, null, null, 'Jl. Tanjung Duren Timur V No. 10'],
            ['Jakarta', null, null, null, 'Jakarta Barat 11470'],
            ['Attn:', 'Ibu Sales', null, null, 'Bpk. Gudang'],
            ['sales@contoh.test'],
            [],
            ['No.', 'Brand / Part Number', 'Description', 'Quantity', 'Unit Price', 'Total'],
        ]);
        $r = 13;
        $sub = 0;
        foreach ($o['lines'] as $i => [$part, $desc, $qty, $price]) {
            $s->fromArray([$i + 1, $part, $desc, $qty, $price, $qty * $price], null, 'A'.$r++);
            $sub += $qty * $price;
        }
        $s->fromArray([null, null, null, null, 'Sub Total', $sub], null, 'A'.$r++);
        $s->fromArray([null, null, null, null, 'PPN 11%', $sub * 0.11], null, 'A'.$r++);
        $s->fromArray([null, null, null, null, 'Grand Total', $sub * 1.11], null, 'A'.$r++);
        $s->setCellValue('A'.$r++, 'Terms:');
        $s->setCellValue('A'.$r++, '- Terms of Payment : '.$o['terms']);
        $s->setCellValue('A'.$r++, '- HP Deal ID : 48529368');
        $s->setCellValue('A'.($r + 2), 'Authorized By');
        $s->setCellValue('A'.($r + 5), 'Christian B');
        $path = $this->dir.'/'.$file;
        (new Xlsx($s->getParent()))->save($path);

        return $path;
    }

    public function test_parser_reads_the_template(): void
    {
        $d = (new SupplierPoParser)->parse($this->makePo('IMI PO-04 Poly A2 AVT 2612.xlsx'));
        $this->assertSame('04/PO-AVT/XII/2026', $d['number']);
        $this->assertSame('2026-12-02', $d['date']);
        $this->assertSame('IMI', $d['supplier_code']);
        $this->assertSame('PT Contoh Distribusi', $d['supplier_name']);
        $this->assertSame('Ibu Sales', $d['supplier_attn']);
        $this->assertFalse($d['is_drop_ship']);
        $this->assertCount(1, $d['lines']);
        $this->assertSame('Poly', $d['lines'][0]['brand']);
        $this->assertSame('B22X6AA', $d['lines'][0]['part_no']);
        $this->assertEquals(2000000, $d['subtotal']);
        $this->assertSame('30 days net after goods delivery', $d['payment_terms']);
        $this->assertSame('48529368', $d['deal_id']);
        $this->assertSame([], $d['warnings']);

        $ds = (new SupplierPoParser)->parse($this->makePo('SPI PO-08 X AVT 2610 DS.xlsx', ['date' => '15-April-26', 'drop' => true, 'deliver' => 'PT Pelanggan Akhir']));
        $this->assertTrue($ds['is_drop_ship']);
        $this->assertSame('2026-04-15', $ds['date']);
    }

    public function test_stage_classifies_files_and_confirm_creates_pos(): void
    {
        $admin = $this->userWithRoles(['operations']);
        $files = [];
        foreach ([
            ['IMI PO-04 Poly A2 AVT 2612.xlsx', []],
            ['IMI PO-04 Poly A2 AVT 2612 rev1.xlsx', ['lines' => [['Poly B22X6AA', 'Poly Studio A2 Table Microphone', 3, 1000000]]]],
            ['IMI PO-05 Poly AVT 2612 cancelled.xlsx', ['number' => '05/PO-AVT/XII/2026']],
            ['IMI PO-XX Poly AVT 2612.xlsx', ['number' => '…../PO-AVT/XII/2026']],
            ['MML PO SVC AVT 2603.xlsx', ['number' => '7/PO-AVT/III/2026', 'date' => '17-March-26', 'supplier' => 'PT. Mitra Jasa', 'lines' => [[null, 'Install and setting Yealink system', 1, 5000000], [null, 'Cable pulling', 1, 1000000]], 'terms' => 'Full payment after BAST']],
        ] as [$name, $opts]) {
            $files[$this->makePo($name, $opts)] = $name;
        }

        $batch = app(SupplierPoImporter::class)->stage($files, $admin);
        $rows = $batch->rows->keyBy('file_name');
        $this->assertSame('superseded', $rows['IMI PO-04 Poly A2 AVT 2612.xlsx']->reason);
        $this->assertSame('pending', $rows['IMI PO-04 Poly A2 AVT 2612 rev1.xlsx']->status);
        $this->assertSame('cancelled', $rows['IMI PO-05 Poly AVT 2612 cancelled.xlsx']->reason);
        $this->assertSame('unnumbered', $rows['IMI PO-XX Poly AVT 2612.xlsx']->reason);
        $this->assertSame('07/PO-AVT/III/2026', $rows['MML PO SVC AVT 2603.xlsx']->number);
        $this->assertTrue($rows['MML PO SVC AVT 2603.xlsx']->data['is_service']);

        // Open PO through the screen: ticked rows, one marked still open.
        $rev = $rows['IMI PO-04 Poly A2 AVT 2612 rev1.xlsx'];
        $svc = $rows['MML PO SVC AVT 2603.xlsx'];
        $this->actingAs($admin)->post(route('imports.confirm', $batch), ['rows' => [$rev->id, $svc->id], 'open' => [$rev->id]])->assertSessionHasNoErrors();

        $po = PurchaseOrder::where('number', '04/PO-AVT/XII/2026')->firstOrFail();
        $this->assertSame('approved', $po->status);
        $this->assertEquals(3, $po->lines[0]->qty);
        $this->assertEquals(0, $po->lines[0]->qty_received);
        $this->assertTrue(Product::where('part_no', 'B22X6AA')->first()->needs_review);
        $this->assertSame('IMI', $po->supplier->code);

        $hist = PurchaseOrder::where('number', '07/PO-AVT/III/2026')->firstOrFail();
        $this->assertSame('received', $hist->status);
        $this->assertEquals(1, $hist->lines[0]->qty_received);
        $this->assertSame('service', $hist->lines[0]->product->item_group);
        $this->assertSame(30, $hist->payment_term_days);

        // Sequence moved past the imported numbers: next December PO is 05.
        $this->assertSame(4, DocumentSequence::where(['doc_type' => 'PO', 'year' => 2026, 'month' => 12])->value('last_number'));
        $this->assertSame('05/PO-AVT/XII/2026', app(DocumentNumber::class)->next('PO', now()->setDate(2026, 12, 20)));

        // Same file again in a new batch: already in AVOS.
        $again = app(SupplierPoImporter::class)->stage([array_search('IMI PO-04 Poly A2 AVT 2612 rev1.xlsx', $files) => 'IMI PO-04 Poly A2 AVT 2612 rev1.xlsx'], $admin);
        $this->assertSame('exists', $again->rows->first()->reason);

        // An unnumbered file can still be imported on purpose (no number).
        $xx = $rows['IMI PO-XX Poly AVT 2612.xlsx'];
        $this->actingAs($admin)->post(route('imports.restore', $xx));
        $this->actingAs($admin)->post(route('imports.confirm', $batch), ['rows' => [$xx->id]]);
        $this->assertNotNull($xx->fresh()->purchase_order_id);
        $this->assertNull($xx->fresh()->purchaseOrder->number);
        $this->assertSame(2, Supplier::count()); // IMI + Mitra Jasa
    }

    public function test_zip_upload_and_permissions(): void
    {
        $this->makePo('SPI PO-08 A AVT 2610.xlsx', ['number' => '08/PO-AVT/X/2026']);
        $this->makePo('SPI PO-09 B AVT 2610.xlsx', ['number' => '09/PO-AVT/X/2026']);
        $zipPath = $this->dir.'/folder.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFile($this->dir.'/SPI PO-08 A AVT 2610.xlsx', 'PO 2026/SPI PO-08 A AVT 2610.xlsx');
        $zip->addFile($this->dir.'/SPI PO-09 B AVT 2610.xlsx', '../evil/SPI PO-09 B AVT 2610.xlsx');
        $zip->addFromString('notes.txt', 'x');
        $zip->close();

        $sales = $this->userWithRoles(['sales'], ['email' => 's@example.test']);
        $this->actingAs($sales)->get(route('imports.index'))->assertForbidden();

        $ops = $this->userWithRoles(['operations'], ['email' => 'o@example.test']);
        $this->actingAs($ops)->get(route('imports.index'))->assertOk();
        $res = $this->actingAs($ops)->post(route('imports.store'), ['files' => [new UploadedFile($zipPath, 'folder.zip', 'application/zip', null, true)]]);
        $row = ImportRow::latest('id')->first();
        $res->assertRedirect(route('imports.show', $row->import_batch_id));
        $this->assertSame(2, ImportRow::where('import_batch_id', $row->import_batch_id)->where('status', 'pending')->count());
        $this->assertDirectoryDoesNotExist(storage_path('app/evil'));
        $this->actingAs($ops)->get(route('imports.show', $row->import_batch_id))->assertOk()->assertSee('09/PO-AVT/X/2026');
        $this->actingAs($ops)->get(route('imports.row', $row))->assertOk();
    }

    public function test_unused_batch_can_be_deleted_but_not_one_with_imports(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $empty = \App\Models\ImportBatch::create(['kind' => 'supplier_po', 'source' => 'folder x', 'created_by' => $ops->id]);
        $empty->rows()->create(['file_name' => 'a.xlsx', 'file_hash' => 'h1']);
        $this->actingAs($ops)->get(route('imports.index'))->assertOk()->assertSee(__('Delete'));
        $this->actingAs($ops)->delete(route('imports.destroy', $empty))->assertRedirect(route('imports.index'));
        $this->assertDatabaseMissing('import_batches', ['id' => $empty->id]);
        $this->assertDatabaseCount('import_rows', 0);

        $used = \App\Models\ImportBatch::create(['kind' => 'supplier_po', 'source' => 'folder y', 'created_by' => $ops->id]);
        $used->rows()->create(['file_name' => 'b.xlsx', 'file_hash' => 'h2', 'status' => 'imported']);
        $this->actingAs($ops)->delete(route('imports.destroy', $used))->assertStatus(422);
        $this->assertDatabaseHas('import_batches', ['id' => $used->id]);
    }

    public function test_po_number_used_twice_can_be_kept_with_suffix(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $sup = Supplier::create(['name' => 'PT Lain', 'code' => 'LAIN']);
        PurchaseOrder::create(['number' => '08/PO-AVT/II/2026', 'supplier_id' => $sup->id, 'date' => '2026-02-13', 'status' => 'received', 'warehouse_id' => \App\Models\Warehouse::first()->id]);
        $batch = \App\Models\ImportBatch::create(['kind' => 'supplier_po', 'source' => 't', 'created_by' => $ops->id]);
        $row = $batch->rows()->create(['file_name' => 'SPI.xlsx', 'file_hash' => 'h', 'number' => '08/PO-AVT/II/2026',
            'warnings' => ['Another file has the same PO number for a different supplier.'], 'data' => ['lines' => []]]);

        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk()->assertSee(__('Keep as -B'));
        $this->actingAs($ops)->post(route('imports.renumber', $row))->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame('08/PO-AVT/II/2026-B', $row->number);
        $this->assertSame([], $row->warnings);
        $this->assertSame('08/PO-AVT/II/2026', $row->data['original_number']);
    }
}
