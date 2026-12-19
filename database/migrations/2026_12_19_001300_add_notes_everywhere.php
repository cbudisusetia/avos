<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A free notes/remark column on every record people work with (Chris, 2026-12-19). */
    private array $tables = ['products', 'users', 'customer_sites', 'service_visits', 'stock_adjustments', 'supplier_payments',
        'supplier_credit_notes', 'customer_returns', 'tax_withholdings', 'demo_loans', 'commissions'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (! Schema::hasColumn($table, 'notes')) {
                Schema::table($table, fn (Blueprint $t) => $t->text('notes')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('notes'));
        }
    }
};
