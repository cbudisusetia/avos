<?php

use App\Services\ReminderService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('avos:reminders', function (ReminderService $reminders) {
    $r = $reminders->run();
    $this->info("Reminders: {$r['items']} item(s), {$r['emails']} email(s), {$r['whatsapp']} WhatsApp.");
})->purpose('Send the daily AVOS reminders (invoices, supplier dues, ETA, warranty, visits, bukti potong)');

// cPanel cron runs "php artisan schedule:run" every minute.
Schedule::command('avos:reminders')->dailyAt('08:00')->timezone('Asia/Jakarta')->withoutOverlapping();
