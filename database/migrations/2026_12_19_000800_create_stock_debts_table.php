<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Goods Avitek owes back: spare, backup or borrowed units used before stock arrived (negative stock).
    public function up(): void
    {
        Schema::create('stock_debts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->decimal('qty', 12, 2);
            $table->text('note')->nullable(); // borrowed from whom / used for what
            $table->string('source', 20)->default('manual'); // manual | import
            $table->string('status', 20)->default('open'); // open | settled
            $table->text('settled_note')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_debts');
    }
};
