<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Reminder emails and WhatsApp messages are opt-in per user (Chris, 2026-12-19); reminders always show in AVOS. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_email')->default(false)->after('whatsapp');
            $table->boolean('notify_whatsapp')->default(false)->after('notify_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['notify_email', 'notify_whatsapp']));
    }
};
