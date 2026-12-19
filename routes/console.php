<?php

use App\Services\ReminderService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('avos:reminders', function (ReminderService $reminders) {
    $r = $reminders->run();
    $this->info("Reminders: {$r['items']} item(s), {$r['emails']} email(s), {$r['whatsapp']} WhatsApp.");
})->purpose('Send the daily AVOS reminders (invoices, supplier dues, ETA, warranty, visits, bukti potong)');

// cPanel cron runs "php artisan schedule:run" every minute.
// Run in-process: Rumahweb disables proc_open, so Schedule::command (which spawns a PHP process) fails there.
Schedule::call(fn () => Artisan::call('avos:reminders'))->name('avos:reminders')->dailyAt('08:00')->timezone('Asia/Jakarta')->withoutOverlapping();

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

Artisan::command('avos:import-customer-pos {dir} {--user=admin : username that does the import}', function (\App\Services\Import\CustomerPoFileImporter $importer) {
    $user = \App\Models\User::where('username', $this->option('user'))->firstOrFail();
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(rtrim($this->argument('dir'), '/'), FilesystemIterator::SKIP_DOTS)) as $f) {
        if (preg_match('/\.('.\App\Services\Import\CustomerPoFileImporter::EXT.')$/i', $f->getFilename())) {
            $files[$f->getPathname()] = $f->getFilename();
        }
    }
    ksort($files);
    $batch = $importer->stage($files, $user, 'folder '.basename($this->argument('dir')));
    $this->info('Batch #'.$batch->id.': '.$batch->rows()->count().' files, '.$batch->rows()->whereNull('reason')->count().' matched. Check them in Data import.');
})->purpose('Read customer PO copies (PDF/JPG) from a folder and match them to orders/invoices');

// First installation on the server (cPanel Terminal): writes .env, creates the tables and base data,
// optionally creates users from a CSV, then caches config/routes/views. Safe to run again (keeps APP_KEY).
Artisan::command('avos:install {--users= : CSV file with users (see avos:users)}', function () {
    $envFile = base_path('.env');
    $old = file_exists($envFile) ? (\Dotenv\Dotenv::parse(file_get_contents($envFile)) ?: []) : [];
    $this->info('AVOS installation. Press Enter to keep the value in [brackets].');
    $url = $this->ask('Web address', $old['APP_URL'] ?? 'https://avos.avitek.co.id');
    $db = $this->ask('MySQL database name', $old['DB_DATABASE'] ?? 'avit2814_avos');
    $dbUser = $this->ask('MySQL user', $old['DB_USERNAME'] ?? 'avit2814_avos');
    $dbPass = $this->secret('MySQL password'.(isset($old['DB_PASSWORD']) ? ' (Enter = keep)' : '')) ?: ($old['DB_PASSWORD'] ?? '');
    $mailUser = $this->ask('Sender mailbox for reminders', $old['MAIL_USERNAME'] ?? 'avos@avitek.co.id');
    $mailPass = $this->secret('Mailbox password (Enter = '.(isset($old['MAIL_PASSWORD']) ? 'keep' : 'no email for now').')') ?: ($old['MAIL_PASSWORD'] ?? '');
    $mailHost = $this->ask('Mail server (SMTP)', $old['MAIL_HOST'] ?? 'mail.avitek.co.id');

    try {
        new PDO('mysql:host=localhost;dbname='.$db, $dbUser, $dbPass);
    } catch (\Throwable $e) {
        $this->error('Cannot connect to MySQL: '.$e->getMessage());

        return 1;
    }
    $q = fn ($v) => '"'.addcslashes((string) $v, "\"\\\$").'"';
    $vars = [
        'APP_NAME' => 'AVOS', 'APP_ENV' => 'production', 'APP_KEY' => $old['APP_KEY'] ?? 'base64:'.base64_encode(random_bytes(32)),
        'APP_DEBUG' => 'false', 'APP_URL' => $url, 'APP_LOCALE' => 'id', 'APP_FALLBACK_LOCALE' => 'en', 'APP_FAKER_LOCALE' => 'id_ID',
        'LOG_CHANNEL' => 'daily', 'LOG_LEVEL' => 'warning',
        'DB_CONNECTION' => 'mysql', 'DB_HOST' => 'localhost', 'DB_PORT' => '3306', 'DB_DATABASE' => $db, 'DB_USERNAME' => $dbUser, 'DB_PASSWORD' => $q($dbPass),
        'SESSION_DRIVER' => 'database', 'SESSION_LIFETIME' => '480', 'SESSION_SECURE_COOKIE' => 'true',
        'CACHE_STORE' => 'database', 'QUEUE_CONNECTION' => 'sync', 'FILESYSTEM_DISK' => 'local',
        'MAIL_MAILER' => $mailPass !== '' ? 'smtp' : 'log', 'MAIL_SCHEME' => 'smtps', 'MAIL_HOST' => $mailHost, 'MAIL_PORT' => '465',
        'MAIL_USERNAME' => $mailUser, 'MAIL_PASSWORD' => $q($mailPass), 'MAIL_FROM_ADDRESS' => $mailUser, 'MAIL_FROM_NAME' => 'AVOS',
        'WHATSAPP_DRIVER' => $old['WHATSAPP_DRIVER'] ?? 'log', 'WHATSAPP_TOKEN' => $q($old['WHATSAPP_TOKEN'] ?? ''), 'WHATSAPP_PHONE_NUMBER_ID' => $old['WHATSAPP_PHONE_NUMBER_ID'] ?? '',
        'AVOS_REQUIRE_2FA_SUPERUSER' => $old['AVOS_REQUIRE_2FA_SUPERUSER'] ?? 'true',
    ];
    file_put_contents($envFile, collect($vars)->map(fn ($v, $k) => "$k=$v")->implode("\n")."\n");
    @chmod($envFile, 0600);
    $this->info('.env written.');

    // Run the rest in this process (Rumahweb disables proc_open): point the
    // running config at the new database, then call the steps directly.
    config([
        'app.key' => $vars['APP_KEY'], 'database.default' => 'mysql',
        'database.connections.mysql.host' => 'localhost', 'database.connections.mysql.port' => '3306',
        'database.connections.mysql.database' => $db, 'database.connections.mysql.username' => $dbUser,
        'database.connections.mysql.password' => $dbPass,
    ]);
    \Illuminate\Support\Facades\DB::purge('mysql');
    $run = function (string $command, array $args = []) {
        if ($this->call($command, $args + ['--no-interaction' => true]) !== 0) {
            throw new RuntimeException('Step failed: artisan '.$command);
        }
    };
    $run('config:clear');
    $run('migrate', ['--force' => true, '--seed' => true]);
    if ($csv = $this->option('users')) {
        $run('avos:users', ['csv' => $csv]);
    }
    $run('optimize');
    $this->newLine();
    $this->info('Done. Cron job (every minute) in cPanel > Cron Jobs:');
    $this->line(PHP_BINARY.' '.base_path('artisan').' schedule:run >> /dev/null 2>&1');
})->purpose('Install or update AVOS settings on the server');

// Create or update users from a CSV: name,username,email,roles (separated by ;),commission_pct.
// New users get a temporary password (printed once) that must be changed at first sign-in. No email is sent.
Artisan::command('avos:users {csv}', function () {
    $fh = fopen($this->argument('csv'), 'r');
    $head = array_map(fn ($h) => strtolower(trim($h)), fgetcsv($fh));
    while (($row = fgetcsv($fh)) !== false) {
        if (! array_filter($row)) {
            continue;
        }
        $r = array_combine($head, array_map('trim', array_pad($row, count($head), '')));
        $roles = \App\Models\Role::whereIn('code', array_map('trim', explode(';', $r['roles'])))->pluck('id');
        $user = \App\Models\User::where('username', $r['username'])->orWhere('email', $r['email'])->first();
        $password = null;
        if (! $user) {
            $password = \Illuminate\Support\Str::password(10, symbols: false);
            $user = new \App\Models\User(['password' => $password, 'must_change_password' => true, 'is_active' => true, 'locale' => 'id']);
        }
        $user->fill(['name' => $r['name'], 'username' => $r['username'], 'email' => $r['email'] ?: null, 'commission_pct' => (float) ($r['commission_pct'] ?? 0)])->save();
        $user->roles()->sync($roles);
        $this->line(sprintf('%-10s %-28s %s', $user->username, implode(',', $user->roles()->pluck('code')->all()), $password ? 'temporary password: '.$password : 'updated'));
    }
})->purpose('Create or update AVOS users from a CSV file');
