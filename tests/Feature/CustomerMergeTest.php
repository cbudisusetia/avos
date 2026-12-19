<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ImportBatch;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerMergeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_superuser_merges_duplicate_customer(): void
    {
        $keep = Customer::create(['code' => 'KAP', 'name' => 'PT Karunia Artha Pratama']);
        $dup = Customer::create(['code' => 'KAP2', 'name' => 'KARUNIA ARTHA PRATAMA', 'npwp' => '0840706279012000', 'notes' => 'from faktur']);
        $inv = Invoice::create(['type' => 'invoice', 'number' => '04/INV-AVT/I/2026', 'customer_id' => $dup->id, 'date' => '2026-01-05', 'due_date' => '2026-01-19', 'status' => 'paid', 'total' => 1]);

        $ops = $this->userWithRoles(['operations']);
        $this->actingAs($ops)->post(route('customers.merge', $dup), ['into' => $keep->id])->assertForbidden();
        $this->actingAs($ops)->get(route('customers.show', $dup))->assertOk()->assertDontSee(__('Merge duplicate customer'));

        $su = $this->userWithRoles(['superuser'], ['email' => 'su@example.test']);
        $this->actingAs($su)->get(route('customers.show', $dup))->assertOk()->assertSee(__('Merge duplicate customer'));
        $this->actingAs($su)->post(route('customers.merge', $dup), ['into' => $keep->id])->assertRedirect(route('customers.show', $keep));

        $this->assertDatabaseMissing('customers', ['id' => $dup->id]);
        $this->assertSame($keep->id, $inv->fresh()->customer_id);
        $this->assertSame('0840706279012000', $keep->fresh()->npwp);
        $this->assertTrue(AuditLog::where('event', 'customer_merged')->exists());
    }

    public function test_faktur_relink_connects_invoice_and_merges_faktur_customer(): void
    {
        $su = $this->userWithRoles(['superuser']);
        $real = Customer::create(['code' => 'BIO', 'name' => 'PT Bio Inti']);
        $fromFaktur = Customer::create(['code' => 'WIK', 'name' => 'WIKAMTO', 'npwp' => '3306101811870006']);
        AuditLog::record('customer_auto_created', $fromFaktur, null, ['name' => 'WIKAMTO'], 'From faktur import');
        $batch = ImportBatch::create(['kind' => 'faktur', 'source' => 't', 'created_by' => $su->id]);
        $batch->rows()->create(['file_name' => 'FP Jan 26.xlsx', 'file_hash' => 'h', 'status' => 'imported', 'number' => '04002600004478429',
            'data' => ['faktur_no' => '04002600004478429', 'faktur_code' => '04', 'date' => '2026-01-12', 'invoice_number' => '07/INV-AVT/I/2026', 'invoice_id' => null, 'customer_id' => $fromFaktur->id]]);
        // The missing invoice is imported later, under the real customer.
        $inv = Invoice::create(['type' => 'invoice', 'number' => '07/INV-AVT/I/2026', 'customer_id' => $real->id, 'date' => '2026-01-12', 'due_date' => '2026-01-26', 'status' => 'paid', 'total' => 1]);

        $this->actingAs($su)->get(route('imports.show', [$batch, 'tab' => 'imported']))->assertOk()->assertSee(__('Connect to invoices again'));
        $this->actingAs($su)->post(route('imports.relink', $batch))->assertSessionHasNoErrors();

        $this->assertSame('04002600004478429', $inv->fresh()->faktur_no);
        $this->assertDatabaseMissing('customers', ['id' => $fromFaktur->id]);
        $this->assertSame('3306101811870006', $real->fresh()->npwp);
    }
}
