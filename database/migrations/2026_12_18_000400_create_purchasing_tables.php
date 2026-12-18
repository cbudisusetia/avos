<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchasing: supplier POs (stock, for an order, or drop ship), per-line ETA
 * with history, goods receipts, supplier invoices and payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->index(); // 21/PO-AVT/XII/2026, assigned on approval
            $table->foreignId('supplier_id')->constrained();
            $table->string('supplier_quote_no', 100)->nullable();
            $table->date('date');
            $table->string('status', 20)->default('draft'); // draft, pending_approval, approved, sent, partial, received, closed, cancelled
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_drop_ship')->default(false);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // drop ship / for order
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->json('ship_to')->nullable(); // snapshot for drop ship
            $table->unsignedSmallInteger('payment_term_days')->default(30);
            $table->string('payment_terms_text')->nullable();
            $table->decimal('dp_amount', 18, 2)->default(0); // DP to supplier
            $table->date('dp_paid_date')->nullable();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('ppn', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('product_id')->constrained();
            $table->foreignId('sales_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->decimal('qty', 12, 2);
            $table->string('uom', 20)->default('Unit');
            $table->decimal('unit_cost', 18, 2);
            $table->decimal('line_total', 18, 2);
            $table->decimal('qty_received', 12, 2)->default(0);
            $table->string('availability', 20)->default('ready'); // ready | indent
            $table->date('eta')->nullable(); // at Tanjung Duren warehouse
        });

        Schema::create('eta_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_line_id')->constrained()->cascadeOnDelete();
            $table->date('old_eta')->nullable();
            $table->date('new_eta')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained();
            $table->date('date');
            $table->string('supplier_do_no', 100)->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('goods_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty', 12, 2);
        });

        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 100);
            $table->date('date');
            $table->date('due_date');
            $table->decimal('subtotal', 18, 2);
            $table->decimal('ppn', 18, 2)->default(0);
            $table->decimal('total', 18, 2);
            $table->decimal('dp_deducted', 18, 2)->default(0);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->string('status', 20)->default('unpaid'); // unpaid, partial, paid, cancelled
            $table->string('tax_invoice_no', 50)->nullable(); // supplier's faktur
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'number']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('amount', 18, 2);
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('supplier_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 100);
            $table->date('date');
            $table->decimal('amount', 18, 2);
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_credit_notes');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('supplier_invoices');
        Schema::dropIfExists('goods_receipt_lines');
        Schema::dropIfExists('goods_receipts');
        Schema::dropIfExists('eta_changes');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
