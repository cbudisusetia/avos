<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery orders (incl. drop ship), BAST, stock units (serial or lot),
 * stock movements, demo loans, stock opname, customer returns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->index(); // 25/DO-AVT/XII/2026
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained('customer_sites')->nullOnDelete();
            $table->json('sold_to')->nullable(); // snapshot
            $table->json('deliver_to')->nullable(); // snapshot (site or one-off address)
            $table->date('date');
            $table->string('method', 20)->default('direct'); // direct, courier, expedition, drop_ship
            $table->string('courier_ref', 100)->nullable();
            $table->boolean('is_drop_ship')->default(false);
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete(); // drop ship source
            $table->string('status', 20)->default('draft'); // draft, issued, shipped, signed, cancelled
            $table->date('signed_date')->nullable();
            $table->string('received_by_name')->nullable();
            $table->boolean('below_cost_approved')->default(false);
            $table->boolean('unpaid_override')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('delivery_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('part_no', 100)->nullable();
            $table->text('description');
            $table->decimal('qty', 12, 2);
            $table->string('uom', 20)->default('Unit');
            $table->decimal('cost_total', 18, 2)->default(0); // actual cost of picked units
        });

        Schema::create('basts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->index(); // 10/BAST-AVT/IV/2026
            $table->foreignId('project_id')->constrained();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('site')->nullable();
            $table->string('type_of_work')->nullable();
            $table->json('scope_items')->nullable(); // checklist
            $table->string('customer_signer_name')->nullable();
            $table->string('customer_signer_title')->nullable();
            $table->string('status', 20)->default('draft'); // draft, issued, signed, cancelled
            $table->date('signed_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One row per serial (qty = 1) or per lot of non-serial items (qty = remaining).
        Schema::create('stock_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->string('serial_no', 100)->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('qty', 12, 2)->default(1);
            $table->string('status', 20)->default('in_stock'); // in_stock, reserved, demo, loaned, in_service, delivered, written_off
            $table->boolean('is_demo')->default(false);
            $table->boolean('is_ex_demo')->default(false);
            $table->decimal('unit_cost', 18, 2)->default(0); // actual purchase cost
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('goods_receipt_line_id')->nullable()->constrained()->nullOnDelete();
            $table->date('received_date')->nullable();
            // Reservation / allocation
            $table->foreignId('reserved_sales_order_line_id')->nullable()->constrained('sales_order_lines')->nullOnDelete();
            $table->foreignId('reserved_project_id')->nullable()->constrained('projects')->nullOnDelete();
            // Delivery and warranty
            $table->foreignId('delivery_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->date('delivered_date')->nullable();
            $table->date('warranty_start')->nullable();
            $table->date('warranty_end')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'status']);
            $table->index('serial_no');
            $table->index('warranty_end');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('stock_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // receive, reserve, unreserve, deliver, loan_out, loan_return, service_out, service_in, adjust, return, drop_ship
            $table->decimal('qty', 12, 2); // + in, - out
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->nullableMorphs('reference');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['product_id', 'created_at']);
        });

        Schema::create('demo_loans', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->index(); // GEN-AVT
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('borrower_name');
            $table->string('borrower_company')->nullable();
            $table->string('borrower_phone', 50)->nullable();
            $table->text('location')->nullable();
            $table->foreignId('sales_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('loan_date');
            $table->date('planned_return_date');
            $table->date('returned_date')->nullable();
            $table->string('status', 20)->default('out'); // out, returned, partially_returned, sold
            $table->text('purpose')->nullable();
            $table->text('return_condition')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('demo_loan_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demo_loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_unit_id')->constrained();
            $table->string('accessories')->nullable();
            $table->date('returned_date')->nullable();
            $table->string('return_condition')->nullable();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('reason');
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('stock_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial_no', 100)->nullable();
            $table->decimal('system_qty', 12, 2);
            $table->decimal('counted_qty', 12, 2);
            $table->decimal('unit_cost', 18, 2)->default(0);
        });

        // Customer returns / DOA / RMA (nota retur).
        Schema::create('customer_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->index();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('delivery_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('invoice_id')->nullable(); // FK added after invoices table
            $table->date('date');
            $table->string('resolution', 20); // restock, rma, replace, credit
            $table->text('reason')->nullable();
            $table->decimal('credit_amount', 18, 2)->default(0);
            $table->decimal('credit_ppn', 18, 2)->default(0);
            $table->string('status', 20)->default('open');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('customer_return_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty', 12, 2)->default(1);
            $table->string('condition')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_return_units');
        Schema::dropIfExists('customer_returns');
        Schema::dropIfExists('stock_adjustment_lines');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('demo_loan_units');
        Schema::dropIfExists('demo_loans');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_units');
        Schema::dropIfExists('basts');
        Schema::dropIfExists('delivery_order_lines');
        Schema::dropIfExists('delivery_orders');
    }
};
