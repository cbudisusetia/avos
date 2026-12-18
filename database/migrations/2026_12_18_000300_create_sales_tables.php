<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales: projects, quotations (with approval + revisions), customer POs
 * (sales orders, simple order or project), payment schedules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // PRJ-2612-014
            $table->string('name');
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('site_id')->nullable()->constrained('customer_sites')->nullOnDelete();
            $table->foreignId('pm_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active'); // active, implementation, bast_signed, closed, cancelled
            $table->string('type_of_work')->nullable();
            $table->date('est_start_date')->nullable();
            $table->date('est_do_date')->nullable();
            $table->date('est_bast_date')->nullable();
            $table->date('est_final_payment_date')->nullable();
            $table->date('actual_start_date')->nullable();
            $table->date('bast_date')->nullable(); // warranty starts here for projects
            $table->decimal('support_pct', 5, 2)->default(1.5);
            $table->decimal('cost_of_money_pct_month', 5, 2)->default(1.0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Account managers on a project (commission split allowed).
        Schema::create('project_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->decimal('share_pct', 5, 2)->default(100);
            $table->decimal('commission_pct', 5, 2)->nullable(); // override of user's default
            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->index(); // assigned on approval: 31/QUO-AVT/XII/2026
            $table->unsignedSmallInteger('revision')->default(0);
            $table->foreignId('parent_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('site_id')->nullable()->constrained('customer_sites')->nullOnDelete();
            $table->string('attention')->nullable();
            $table->string('subject')->nullable();
            $table->foreignId('sales_user_id')->constrained('users');
            $table->date('date');
            $table->date('valid_until')->nullable();
            $table->string('status', 20)->default('draft'); // draft, submitted, approved, rejected, sent, won, lost, superseded
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_note')->nullable();
            $table->text('terms')->nullable(); // payment, franco, validity, warranty, penalty, exclusions
            $table->text('notes')->nullable();
            $table->decimal('discount_amount', 18, 2)->default(0); // total-level discount
            $table->decimal('subtotal_product', 18, 2)->default(0);
            $table->decimal('subtotal_service', 18, 2)->default(0);
            $table->decimal('dpp', 18, 2)->default(0);
            $table->decimal('ppn', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('cost_total', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete(); // null = free-typed
            $table->string('item_group', 10)->default('product');
            $table->string('category_code', 40)->nullable();
            $table->string('brand')->nullable();
            $table->string('part_no', 100)->nullable();
            $table->text('description');
            $table->decimal('qty', 12, 2);
            $table->string('uom', 20)->default('Unit');
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0); // per line
            $table->decimal('line_total', 18, 2);
            $table->decimal('unit_cost', 18, 2)->nullable();
            $table->string('cost_basis', 10)->nullable(); // avg, last, min, max, manual
            $table->date('cost_date')->nullable();
            $table->string('availability', 30)->nullable(); // Ready, Ready limited, Indent 6-8 weeks
            $table->boolean('pph23_applicable')->default(false);
        });

        // Customer PO = sales order. Kind: simple (PO/DO/INV, warranty from DO) or project.
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('customer_po_no', 100);
            $table->date('customer_po_date');
            $table->string('kind', 10)->default('simple'); // simple | project
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('site_id')->nullable()->constrained('customer_sites')->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete(); // null = repeat order
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_user_id')->constrained('users');
            $table->string('status', 20)->default('open'); // open, partial_delivered, delivered, invoiced, closed, cancelled
            $table->json('bill_to')->nullable(); // snapshot
            $table->boolean('overdue_override')->default(false);
            $table->text('notes')->nullable();
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('subtotal_product', 18, 2)->default(0);
            $table->decimal('subtotal_service', 18, 2)->default(0);
            $table->decimal('dpp', 18, 2)->default(0);
            $table->decimal('ppn', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['customer_id', 'customer_po_no']);
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quotation_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_group', 10)->default('product');
            $table->string('category_code', 40)->nullable();
            $table->string('brand')->nullable();
            $table->string('part_no', 100)->nullable();
            $table->text('description');
            $table->decimal('qty', 12, 2);
            $table->string('uom', 20)->default('Unit');
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_amount', 18, 2)->default(0);
            $table->decimal('line_total', 18, 2);
            $table->decimal('est_unit_cost', 18, 2)->nullable();
            $table->boolean('pph23_applicable')->default(false);
            $table->decimal('qty_delivered', 12, 2)->default(0);
            $table->decimal('qty_invoiced', 12, 2)->default(0);
            $table->date('subscription_start')->nullable();
            $table->date('subscription_end')->nullable(); // licences, support contracts
        });

        // Payment schedule for quotation or sales order.
        Schema::create('payment_terms', function (Blueprint $table) {
            $table->id();
            $table->morphs('termable');
            $table->unsignedSmallInteger('seq')->default(1);
            $table->string('label'); // DP 30%, Balance, Final after BAST
            $table->decimal('percent', 5, 2)->nullable();
            $table->decimal('amount', 18, 2)->nullable();
            $table->string('trigger', 20); // order, before_delivery, do, bast, fixed_date
            $table->unsignedSmallInteger('offset_days')->default(0);
            $table->date('fixed_date')->nullable();
            $table->boolean('is_down_payment')->default(false);
            $table->string('status', 20)->default('pending'); // pending, triggered, invoiced, paid
            $table->date('triggered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_terms');
        Schema::dropIfExists('sales_order_lines');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('quotation_lines');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('project_sales');
        Schema::dropIfExists('projects');
    }
};
