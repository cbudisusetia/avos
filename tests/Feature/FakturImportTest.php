<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Services\Import\FakturImporter;
use App\Services\Import\FakturPdfParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FakturImportTest extends TestCase
{
    use RefreshDatabase;

    /** Text as extracted from a Coretax Faktur Pajak PDF (made-up buyer). */
    private function text(string $no, string $date, string $ref, string $buyer = 'CONTOH MAJU SENTOSA'): string
    {
        return "Faktur Pajak\nNama: AVION VISI TEKNOLOGI\n#1000000001344707000000\nKode dan Nomor Seri Faktur Pajak: $no\nPengusaha Kena Pajak:\nNama : AVION VISI TEKNOLOGI\nNPWP : 1000000001344707\n"
            ."Pembeli Barang Kena Pajak/Penerima Jasa Kena Pajak:\nNama : $buyer\nAlamat : JL CONTOH NO 1 ,  RT 000,  RW 000, ANCOL,\nPADEMANGAN, KOTA ADM. JAKARTA UTARA, DKI JAKARTA 14430 #0123456789012000000000\n"
            ."NPWP : 0123456789012000\nNIK : -\nNomor Paspor : -\nEmail: -\nHarga Jual / Penggantian / Uang Muka / Termin\t43.410.000,00\nDasar Pengenaan Pajak\t39.792.500,00\n"
            ."Jumlah PPN (Pajak Pertambahan Nilai)\t4.775.100,00\nKOTA ADM. JAKARTA SELATAN\t, $date\nDitandatangani secara elektronik\n(Referensi: $ref\t)\n1 dari 1";
    }

    public function test_faktur_fills_customer_tax_identity_and_invoice_faktur_number(): void
    {
        $this->seedBase();
        $ops = $this->userWithRoles(['operations']);
        $c = Customer::create(['code' => 'CMS', 'name' => 'PT. Contoh Maju Sentosa']);
        $inv = Invoice::create(['type' => 'invoice', 'number' => '21/INV-AVT/VI/2026', 'customer_id' => $c->id, 'date' => '2026-06-30', 'due_date' => '2026-06-30', 'status' => 'paid', 'total' => 1]);

        $parser = $this->createMock(FakturPdfParser::class);
        $real = new FakturPdfParser;
        $texts = [
            'a.pdf' => $this->text('04002600243937066', '30 Juni 2026', '21/INV-AVT/VI/2026'),
            'b.pdf' => $this->text('04012600243937066', "01 Juli\n2026", '21/INV-AVT/VI/2026'),
            'c.pdf' => $this->text('04002500339155587', '20 Oktober 2025', '47/INV-AVT/X/2025', 'BUYER BARU'),
        ];
        $parser->method('parse')->willReturnCallback(fn ($path, $name) => $real->parseText($texts[$name], $name));
        $this->app->instance(FakturPdfParser::class, $parser);

        $files = [];
        foreach ($texts as $name => $t) {
            $p = tempnam(sys_get_temp_dir(), 'fp');
            file_put_contents($p, $name);
            $files[$p] = $name;
        }
        $batch = app(FakturImporter::class)->stage($files, $ops);
        $rows = $batch->rows->keyBy('file_name');
        $this->assertSame('superseded', $rows['a.pdf']->reason); // replaced by 0401...
        $this->assertSame('pending', $rows['b.pdf']->status);
        $this->assertEquals(4775100, $rows['b.pdf']->data['ppn']);
        $this->assertSame('2026-07-01', $rows['b.pdf']->data['date']);
        $this->assertSame($c->id, $rows['b.pdf']->data['customer_id']);
        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk()->assertSee('0123456789012000000000');

        $this->actingAs($ops)->post(route('imports.confirm', $batch), ['rows' => [$rows['b.pdf']->id, $rows['c.pdf']->id]])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame('0123456789012000', $c->npwp);
        $this->assertSame('0123456789012000000000', $c->id_tku);
        $this->assertStringStartsWith('JL CONTOH NO 1, RT 000, RW 000, ANCOL, PADEMANGAN', $c->tax_address);
        $this->assertSame('PT. Contoh Maju Sentosa', $c->name); // name kept
        $inv->refresh();
        $this->assertSame('04012600243937066', $inv->faktur_no);
        $this->assertSame('2026-07-01', $inv->faktur_date->toDateString());
        $this->assertTrue(Customer::where('name', 'BUYER BARU')->where('npwp', '0123456789012000')->exists());
    }
}
