<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->decimal('credit_amount', 18, 2)->default(0)->after('paid_amount'); // nota retur credits (DPP + PPN)
        });
        Schema::table('customer_return_units', function (Blueprint $t) {
            $t->foreignId('replacement_unit_id')->nullable()->constrained('stock_units')->nullOnDelete();
            $t->string('result', 20)->nullable(); // back_to_customer, swapped, restock, write_off
            $t->date('resolved_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_return_units', function (Blueprint $t) {
            $t->dropConstrainedForeignId('replacement_unit_id');
            $t->dropColumn(['result', 'resolved_date']);
        });
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('credit_amount'));
    }
};
