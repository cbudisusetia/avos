<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $t) {
            $t->string('cancel_status', 20)->nullable(); // pending, approved, rejected
            $t->text('cancel_reason')->nullable();
            $t->decimal('cancel_penalty', 18, 2)->default(0);
            $t->boolean('cancel_penalty_ppn')->default(false);
            $t->foreignId('cancel_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('penalty_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cancel_requested_by');
            $t->dropConstrainedForeignId('penalty_invoice_id');
            $t->dropColumn(['cancel_status', 'cancel_reason', 'cancel_penalty', 'cancel_penalty_ppn', 'cancelled_at']);
        });
    }
};
