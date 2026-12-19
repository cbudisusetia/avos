<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales through a reseller or contractor: the customer is billed, the end user is where the goods are used
 * (installed, under warranty). Both projects and customer POs carry it.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['projects', 'sales_orders'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->foreignId('end_user_id')->nullable()->after('customer_id')->constrained('customers')->nullOnDelete();
            });
        }
        Schema::table('projects', function (Blueprint $table) {
            $table->string('import_file')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('import_file'));
        foreach (['projects', 'sales_orders'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropConstrainedForeignId('end_user_id');
            });
        }
    }
};
