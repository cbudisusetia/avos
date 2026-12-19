<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ImportRow;
use App\Models\Invoice;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CustomerPoCopyTest extends TestCase
{
    use RefreshDatabase;

    public function test_po_copies_attach_to_matching_order_and_invoice(): void
    {
        $this->seedBase();
        $ops = $this->userWithRoles(['operations']);
        $c = Customer::create(['code' => 'ELM', 'name' => 'PT Contoh Elementa']);
        $so = SalesOrder::create(['customer_po_no' => 'PO2611-604', 'customer_po_date' => '2026-11-12', 'customer_id' => $c->id, 'sales_user_id' => $ops->id]);
        $inv = Invoice::create(['type' => 'invoice', 'number' => '05/INV-AVT/III/2026', 'customer_id' => $c->id, 'date' => '2026-03-05', 'due_date' => '2026-03-19',
            'status' => 'paid', 'total' => 1, 'notes' => "Imported\nPO customer: 4600093212"]);

        $this->actingAs($ops)->post(route('imports.store'), ['kind' => 'customer_po', 'files' => [
            UploadedFile::fake()->create('Revisi PO2611-604.pdf', 5, 'application/pdf'),
            UploadedFile::fake()->image('SO Vale 4600093212.jpg'),
            UploadedFile::fake()->create('PO 123.pdf', 5, 'application/pdf'),
        ]])->assertRedirect();

        $rows = ImportRow::orderBy('id')->get();
        $this->assertSame('PO2611-604', $rows[0]->number);
        $this->assertSame('4600093212', $rows[1]->number);
        $this->assertSame('unmatched', $rows[2]->reason);
        $batch = $rows[0]->batch;
        $this->actingAs($ops)->get(route('imports.show', $batch))->assertOk()->assertSee('PO2611-604');
        $this->actingAs($ops)->get(route('imports.row', $rows[0]))->assertOk();

        // Typing a PO number that exists links the leftover file.
        $this->actingAs($ops)->post(route('imports.rematch', $batch), ['row' => $rows[2]->id, 'po_no' => 'po 2611/604'])->assertRedirect();
        $this->assertSame('PO2611-604', $rows[2]->fresh()->number);

        $this->actingAs($ops)->post(route('imports.confirm', $batch), ['rows' => $rows->pluck('id')->all()])->assertRedirect();
        $this->assertSame(2, $so->attachments()->where('category', 'customer_po')->count());
        $this->assertSame(1, $inv->attachments()->where('category', 'customer_po')->count());
        $this->actingAs($ops)->get(route('invoices.pack', $inv))->assertOk()->assertSee('SO Vale 4600093212.jpg');

        // Same file again is recognised.
        $this->actingAs($ops)->post(route('imports.store'), ['kind' => 'customer_po', 'files' => [UploadedFile::fake()->create('Revisi PO2611-604.pdf', 5, 'application/pdf')]]);
        $this->assertSame('exists', ImportRow::latest('id')->first()->reason);
    }
}
