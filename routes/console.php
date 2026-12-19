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

// Read a folder of supplier PO Excel files into an import batch (then check it in Data import).
Artisan::command('avos:import-pos {dir} {--user=admin : username that does the import} {--confirm : import every clean row as history right away}', function (\App\Services\Import\SupplierPoImporter $importer) {
    $user = \App\Models\User::where('username', $this->option('user'))->firstOrFail();
    $dir = rtrim($this->argument('dir'), '/');
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (preg_match('/\.xlsx?$/i', $f->getFilename()) && ! str_starts_with($f->getFilename(), '~$')) {
            $files[$f->getPathname()] = $f->getFilename();
        }
    }
    ksort($files);
    $batch = $importer->stage($files, $user, 'folder '.basename($dir));
    $counts = $batch->rows()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all();
    $this->info('Batch #'.$batch->id.': '.json_encode($counts));
    if ($this->option('confirm')) {
        $n = 0;
        foreach ($batch->rows()->where('status', 'pending')->get() as $row) {
            if (! $row->warnings) {
                $importer->confirm($row, $user);
                $n++;
            }
        }
        $this->info("$n PO(s) imported as history.");
    }
})->purpose('Read supplier PO Excel files from a folder for import');

// Read a folder of customer invoice Excel files (PDF and proforma files are left out).
Artisan::command('avos:import-invoices {dir} {--user=admin : username that does the import}', function (\App\Services\Import\CustomerInvoiceImporter $importer) {
    $user = \App\Models\User::where('username', $this->option('user'))->firstOrFail();
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(rtrim($this->argument('dir'), '/'), FilesystemIterator::SKIP_DOTS)) as $f) {
        if (preg_match('/\.xlsx?$/i', $f->getFilename()) && ! str_starts_with($f->getFilename(), '~$')) {
            $files[$f->getPathname()] = $f->getFilename();
        }
    }
    ksort($files);
    $batch = $importer->stage($files, $user, 'folder '.basename($this->argument('dir')));
    $this->info('Batch #'.$batch->id.': '.json_encode($batch->rows()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')));
})->purpose('Read customer invoice Excel files from a folder for import');
