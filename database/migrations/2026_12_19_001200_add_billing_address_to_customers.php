<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bill-to address printed on invoices/DOs, separate from the NPWP (DJP) address used for Coretax. */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->text('billing_address')->nullable()->after('tax_address');
        });
        DB::table('customers')->whereNull('billing_address')->update(['billing_address' => DB::raw('tax_address')]);
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('billing_address'));
    }
};
