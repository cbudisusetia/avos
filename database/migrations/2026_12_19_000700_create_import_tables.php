<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30)->default('supplier_po');
            $table->string('source')->nullable(); // "upload" or a folder path
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One file read during an import, waiting to be checked and confirmed.
        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->string('file_hash', 64)->nullable();
            $table->string('number', 40)->nullable()->index(); // PO number found in the file
            $table->date('date')->nullable();
            $table->string('supplier_name')->nullable();
            $table->decimal('total', 18, 2)->nullable();
            // pending (to check), skipped, imported, error
            $table->string('status', 20)->default('pending');
            $table->string('reason', 40)->nullable(); // cancelled, superseded, exists, unnumbered, unreadable
            $table->json('warnings')->nullable();
            $table->json('data')->nullable();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['import_batch_id', 'status']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->string('import_file')->nullable()->after('notes'); // original Excel file name for imported POs
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropColumn('import_file'));
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_batches');
    }
};
