<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Billing (PI, invoice, payments, bukti potong, faktur), service contracts,
 * project costing (cost lines, fees, commissions).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Proforma (PI-AVT) and tax invoice (INV-AVT) share one table.
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10); // proforma | invoice
            $table->string('number', 40)->nullable()->index();
            $table->string('kind', 20)->default('regular'); // down_payment, regular, final, penalty
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_term_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('proforma_id')->nullable()->constrained('invoices')->nullOnDelete(); // PI converted to this invoice
            $table->foreignId('delivery_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('date');
            $table->date('due_date');
            $table->string('status', 20)->default('draft'); // draft, issued, partial, paid, cancelled
            $table->json('bill_to')->nullable(); // snapshot
            $table->json('deliver_to')->nullable();
            $table->decimal('subtotal_product', 18, 2)->default(0);
            $table->decimal('subtotal_service', 18, 2)->default(0);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('dp_deduction', 18, 2)->default(0); // earlier DP invoices deducted
            $table->decimal('dpp', 18, 2)->default(0);
            $table->decimal('dpp_other', 18, 2)->default(0); // DPP nilai lain (11/12) for Coretax
            $table->decimal('ppn_rate', 5, 2)->default(11);
            $table->decimal('ppn', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('pph23', 18, 2)->default(0); // withheld by customer on services
            $table->decimal('pph22', 18, 2)->default(0); // WAPU on goods
            $table->decimal('ppn_collected_by_customer', 18, 2)->default(0); // WAPU
            $table->decimal('expected_payment', 18, 2)->default(0);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->boolean('meterai_needed')->default(false); // > Rp5jt
            $table->boolean('issue_faktur')->default(true); // optional for DP
            $table->string('faktur_code', 5)->nullable(); // 04 / 03 (WAPU) ...
            $table->string('faktur_no', 50)->nullable();
            $table->date('faktur_date')->nullable();
            $table->timestamp('faktur_exported_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'due_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('sales_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_group', 10)->default('product');
            $table->string('part_no', 100)->nullable();
            $table->text('description');
            $table->decimal('qty', 12, 2);
            $table->string('uom', 20)->default('Unit');
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->boolean('pph23_applicable')->default(false);
            $table->string('coretax_code', 10)->nullable();
        });

        Schema::table('customer_returns', function (Blueprint $table) {
            $table->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
        });

        // One transfer can pay several invoices.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->date('date');
            $table->decimal('amount', 18, 2);
            $table->string('bank_account', 100)->nullable();
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained();
            $table->decimal('amount', 18, 2);
            $table->decimal('write_off', 18, 2)->default(0); // small difference closed with note
            $table->string('note')->nullable();
        });

        // Bukti potong PPh 23 / PPh 22 from customers.
        Schema::create('tax_withholdings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('tax_type', 10); // pph23 | pph22
            $table->decimal('amount', 18, 2);
            $table->string('certificate_no', 100)->nullable();
            $table->date('certificate_date')->nullable();
            $table->string('status', 20)->default('awaiting'); // awaiting, received
            $table->timestamps();
        });

        Schema::create('service_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('visits_per_year')->default(0);
            $table->foreignId('sales_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('service_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_contract_id')->constrained()->cascadeOnDelete();
            $table->date('scheduled_date');
            $table->date('done_date')->nullable();
            $table->string('technician')->nullable();
            $table->text('report')->nullable();
            $table->string('status', 20)->default('scheduled');
            $table->timestamps();
        });

        // Project/order costing: overheads, local material, shipment, misc.
        Schema::create('cost_lines', function (Blueprint $table) {
            $table->id();
            $table->morphs('costable'); // project or sales order
            $table->string('category', 30); // shipment, support, cost_of_money, local_material, misc
            $table->string('description');
            $table->decimal('estimate', 18, 2)->default(0);
            $table->decimal('actual', 18, 2)->default(0);
            $table->date('date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Fees (CB) to consultants / end-user PIC / referrals. Names superuser-only.
        Schema::create('project_fees', function (Blueprint $table) {
            $table->id();
            $table->morphs('feeable'); // project or sales order
            $table->string('recipient_name');
            $table->string('recipient_type', 20); // consultant, end_user, referral
            $table->boolean('is_company')->default(false);
            $table->decimal('amount', 18, 2);
            $table->string('withholding_type', 10)->nullable(); // pph21 | pph23
            $table->decimal('withholding_amount', 18, 2)->default(0);
            $table->decimal('net_paid', 18, 2)->default(0);
            $table->date('due_date')->nullable();
            $table->date('paid_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->morphs('commissionable'); // project or sales order
            $table->foreignId('user_id')->constrained();
            $table->decimal('net_margin_base', 18, 2);
            $table->decimal('share_pct', 5, 2)->default(100);
            $table->decimal('commission_pct', 5, 2);
            $table->decimal('amount', 18, 2);
            $table->decimal('adjustment', 18, 2)->default(0); // returns / bad debt
            $table->string('status', 20)->default('earned'); // earned, payable, paid
            $table->date('payable_date')->nullable();
            $table->date('paid_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commissions');
        Schema::dropIfExists('project_fees');
        Schema::dropIfExists('cost_lines');
        Schema::dropIfExists('service_visits');
        Schema::dropIfExists('service_contracts');
        Schema::dropIfExists('tax_withholdings');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::table('customer_returns', fn (Blueprint $t) => $t->dropForeign(['invoice_id']));
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
