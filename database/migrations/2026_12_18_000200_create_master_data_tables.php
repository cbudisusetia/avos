<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master data: warehouses, brands, categories, products, customers, suppliers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('pic_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Product group: product (hardware, material, software_license) or service
        // (professional_service, maintenance, warranty_support). Services carry PPh 23.
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('item_group', 10); // product | service
            $table->string('name_en');
            $table->string('name_id');
            $table->boolean('serial_tracked_default')->default(false);
            $table->boolean('pph23_default')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('part_no', 100)->unique();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('item_group', 10)->default('product'); // product | service
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('uom', 20)->default('Unit'); // Unit, Lot, Month, 12 Months...
            $table->boolean('is_serial_tracked')->default(false);
            $table->boolean('pph23_applicable')->default(false);
            $table->unsignedSmallInteger('subscription_months')->nullable(); // licences / support
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->string('coretax_code', 10)->nullable(); // 6-digit goods/service code
            $table->decimal('list_price', 18, 2)->nullable();
            $table->decimal('manual_cost', 18, 2)->nullable(); // before any purchase
            $table->date('manual_cost_date')->nullable();
            $table->boolean('needs_review')->default(false); // auto-created from supplier PO
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['brand_id', 'is_active']);
        });

        // Equivalent / alternate part numbers for stock matching.
        Schema::create('product_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('part_no', 100)->unique();
            $table->string('note')->nullable();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name'); // registered / legal name (bill-to)
            $table->string('customer_group')->nullable(); // e.g. group of companies
            $table->string('type', 20)->default('end_user'); // end_user, reseller, government, individual
            $table->string('npwp', 30)->nullable();
            $table->string('nik', 30)->nullable();
            $table->string('id_tku', 30)->nullable();
            $table->text('tax_address')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('withholds_pph23')->default(true);
            $table->boolean('is_wapu')->default(false); // BUMN / VAT collector
            $table->boolean('withholds_pph22')->default(false);
            $table->unsignedSmallInteger('payment_term_days')->default(0); // 0 = cash/DP -> proforma first
            $table->boolean('invoice_per_do')->default(false);
            $table->foreignId('sales_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });

        // Deliver-to sites, any number per customer.
        Schema::create('customer_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('address');
            $table->string('city', 100)->nullable();
            $table->string('pic_name')->nullable();
            $table->string('pic_phone', 50)->nullable();
            $table->string('pic_email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('type', 20)->default('distributor'); // distributor, partner, master_dealer, local
            $table->string('npwp', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('pic_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->unsignedSmallInteger('payment_term_days')->default(30);
            $table->string('bank_name')->nullable();
            $table->string('bank_account_no', 50)->nullable();
            $table->string('bank_account_name')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customer_sites');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('product_aliases');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('warehouses');
    }
};
