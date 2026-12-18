<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * System tables: settings, document numbering, audit log, attachments,
 * approval requests and reminder log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Running numbers: {no}/{TYPE}-AVT/{roman month}/{year}, restarts monthly per type.
        // Project codes (PRJ) restart yearly: month = 0.
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('doc_type', 10); // QUO, PO, DO, PI, INV, BAST, GEN, RET, PRJ
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month'); // 0 for yearly sequences
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['doc_type', 'year', 'month']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 50); // created, updated, deleted, login, login_failed, approved, cancelled...
            $table->nullableMorphs('auditable');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('note')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->string('category', 30)->nullable(); // customer_po, signed_do, signed_bast, supplier_invoice, bukti_potong, photo
            $table->string('original_name');
            $table->string('disk', 20)->default('local'); // local (private) now, sharepoint later
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Generic approval requests: supplier PO > Rp1jt, document cancellation,
        // DO below cost, overdue override, stock adjustment, reserved stock move.
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->string('type', 40);
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->index(['status', 'type']);
        });

        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40); // invoice_due, supplier_due, warranty_end, eta, loan_return...
            $table->nullableMorphs('remindable');
            $table->string('stage', 30); // d-7, d0, weekly-2026-51...
            $table->string('channel', 20); // email, whatsapp, dashboard
            $table->string('recipient')->nullable();
            $table->timestamp('sent_at')->useCurrent();
            $table->unique(['type', 'remindable_type', 'remindable_id', 'stage', 'channel', 'recipient'], 'reminder_dedupe');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_logs');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('settings');
    }
};
