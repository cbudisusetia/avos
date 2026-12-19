<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Optional surat jalan (SJ-AVT) per DO, travels with the goods. */
    public function up(): void
    {
        Schema::table('delivery_orders', function (Blueprint $t) {
            $t->string('sj_number', 40)->nullable()->index();
            $t->date('sj_date')->nullable();
            $t->string('sj_vehicle', 100)->nullable(); // vehicle / courier and plate no.
            $t->string('sj_driver', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_orders', fn (Blueprint $t) => $t->dropColumn(['sj_number', 'sj_date', 'sj_vehicle', 'sj_driver']));
    }
};
