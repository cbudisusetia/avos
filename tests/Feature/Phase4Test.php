<?php

namespace Tests\Feature;

use App\Http\Controllers\ServiceContractController;
use App\Mail\ReminderMail;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ReminderLog;
use App\Models\SalesOrder;
use App\Models\ServiceContract;
use App\Models\Setting;
use App\Models\StockUnit;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Services\Messaging\CloudApiWhatsAppDriver;
use App\Services\ReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Phase4Test extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->customer = Customer::create(['code' => 'C1', 'name' => 'PT Pelanggan', 'npwp' => '01.234.567.8-901.000', 'tax_address' => 'Jl. Sudirman 1', 'payment_term_days' => 14]);
    }

    private function invoice(array $attrs = []): Invoice
    {
        $sales = $attrs['sales'] ?? $this->userWithRoles(['sales'], ['email' => 'sales@example.test', 'notify_email' => true]);
        unset($attrs['sales']);
        $so = SalesOrder::create(['customer_po_no' => 'PO-'.uniqid(), 'customer_po_date' => '2026-12-01', 'customer_id' => $this->customer->id, 'sales_user_id' => $sales->id]);

        return Invoice::create(array_merge(['type' => 'invoice', 'number' => '0'.rand(1, 9).'/INV-AVT/XII/2026', 'customer_id' => $this->customer->id, 'sales_order_id' => $so->id,
            'sales_user_id' => $sales->id, 'date' => '2026-12-01', 'due_date' => '2026-12-15', 'status' => 'issued', 'subtotal_product' => 10000000, 'dpp' => 10000000,
            'ppn' => 1100000, 'total' => 11100000, 'expected_payment' => 11100000, 'bill_to' => $this->customer->billToSnapshot(), 'issue_faktur' => true, 'faktur_code' => '04'], $attrs));
    }

    public function test_daily_reminders_email_once_per_stage(): void
    {
        Mail::fake();
        $ops = $this->userWithRoles(['operations'], ['email' => 'ops@example.test', 'notify_email' => true]);
        $inv = $this->invoice(['due_date' => '2026-12-11']); // 7 days overdue on 18 Dec
        $supplier = Supplier::create(['code' => 'S1', 'name' => 'Distributor']);
        SupplierInvoice::create(['supplier_id' => $supplier->id, 'number' => 'SI-1', 'date' => '2026-12-01', 'due_date' => '2026-12-21', 'subtotal' => 1000000, 'total' => 1110000]);

        $r = app(ReminderService::class)->run(Carbon::parse('2026-12-18'));
        Mail::assertSent(ReminderMail::class, fn ($m) => $m->hasTo('ops@example.test') && count($m->items) === 2);
        Mail::assertSent(ReminderMail::class, fn ($m) => $m->hasTo('sales@example.test') && count($m->items) === 1);
        $this->assertSame(2, $r['emails']);

        // Same day again: nothing new.
        Mail::fake();
        app(ReminderService::class)->run(Carbon::parse('2026-12-18'));
        Mail::assertNothingSent();
        $this->assertTrue(ReminderLog::where('type', 'invoice_due')->where('stage', 'd+7')->exists());
    }

    public function test_whatsapp_cloud_api_digest(): void
    {
        Mail::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        config(['avos.whatsapp' => ['driver' => 'cloud_api', 'token' => 'T', 'phone_number_id' => '123', 'api_version' => 'v23.0', 'language' => 'id']]);
        Setting::put('reminders_whatsapp_enabled', 1);
        $this->userWithRoles(['operations'], ['email' => 'ops@example.test', 'whatsapp' => '0812-3456-7890', 'notify_whatsapp' => true]);
        $this->invoice(['due_date' => '2026-12-18']);

        $r = app(ReminderService::class)->run(Carbon::parse('2026-12-18'));
        $this->assertSame(1, $r['whatsapp']);
        Http::assertSent(fn ($req) => str_contains($req->url(), '/v23.0/123/messages') && $req['to'] === '6281234567890' && $req['template']['name'] === 'avos_daily_reminder');
        $this->assertSame('6281234567890', CloudApiWhatsAppDriver::normalize('+62 812-3456-7890'));
    }

    public function test_service_contract_schedules_visits(): void
    {
        $dates = ServiceContractController::schedule(Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'), 4);
        $this->assertSame(['2027-02-15', '2027-05-17', '2027-08-17', '2027-11-16'], $dates);
        $this->assertSame([], ServiceContractController::schedule(Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'), 0));
    }

    public function test_service_contract_crud_and_warranty_list(): void
    {
        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->post('/service', ['customer_id' => $this->customer->id, 'name' => 'Maintenance 2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'visits_per_year' => 2])->assertRedirect();
        $c = ServiceContract::first();
        $this->assertSame(['2027-04-02', '2027-10-01'], $c->visits->pluck('scheduled_date')->map->toDateString()->all());
        $v = $c->visits->first();
        $this->actingAs($ops)->put("/service/{$c->id}/visits/{$v->id}", ['scheduled_date' => '2027-07-02', 'done_date' => '2027-07-02', 'technician' => 'Budi'])->assertRedirect();
        $this->assertSame('done', $v->fresh()->status);

        $p = Product::create(['part_no' => 'X50', 'name' => 'Studio X50']);
        StockUnit::create(['product_id' => $p->id, 'serial_no' => 'W1', 'status' => 'delivered', 'customer_id' => $this->customer->id, 'warranty_start' => now()->subYear(), 'warranty_end' => now()->addDays(20)]);
        $this->actingAs($ops)->get('/warranty')->assertOk()->assertSee('W1');
        $this->actingAs($this->userWithRoles(['warehouse']))->get('/service')->assertForbidden();
    }

    public function test_coretax_xml_export(): void
    {
        Setting::put('company_npwp', '0123456789012345');
        $ops = $this->userWithRoles(['operations']);
        $inv = $this->invoice();
        $inv->lines()->create(['item_group' => 'product', 'part_no' => 'X50', 'description' => 'Studio X50', 'qty' => 2, 'uom' => 'Unit', 'unit_price' => 5000000, 'line_total' => 10000000]);

        $this->actingAs($ops)->get('/coretax?month=2026-12')->assertOk()->assertSee($inv->number);
        $res = $this->actingAs($ops)->post('/coretax/download', ['ids' => [$inv->id]])->assertOk();
        $xml = simplexml_load_string($res->getContent());
        $this->assertSame('0123456789012345', (string) $xml->TIN);
        $ti = $xml->ListOfTaxInvoice->TaxInvoice[0];
        $this->assertSame('04', (string) $ti->TrxCode);
        $this->assertSame('012345678901000', (string) $ti->BuyerTin);
        $gs = $ti->ListOfGoodService->GoodService[0];
        $this->assertSame('10000000', (string) $gs->TaxBase);
        $this->assertSame('9166666.67', (string) $gs->OtherTaxBase);
        $this->assertSame('1100000', (string) $gs->VAT);
        $this->assertNotNull($inv->fresh()->faktur_exported_at);
        $this->actingAs($this->userWithRoles(['sales']))->get('/coretax')->assertForbidden();
    }

    public function test_dashboard_and_excel_exports(): void
    {
        $this->invoice(['due_date' => '2026-01-01']);
        $boss = $this->userWithRoles(['superuser']);
        $this->actingAs($boss)->get('/')->assertOk()->assertSee(__('Overdue invoices'));
        foreach (['receivables', 'stock', 'orders', 'warranty'] as $t) {
            $this->actingAs($boss)->get("/export/$t")->assertOk()->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');
        }
        $this->actingAs($this->userWithRoles(['warehouse']))->get('/export/receivables')->assertForbidden();
        $this->actingAs($this->userWithRoles(['sales']))->get('/')->assertOk();
    }
}
