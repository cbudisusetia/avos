# AVOS (Avitek Operations Suite)

Laravel 13 + MySQL app for PT Avion Visi Teknologi (Avitek): stock, supplier POs, customer orders/projects, DO, PI/invoice, warranty, reminders, Coretax faktur export. No accounting.

## Conventions
- Runs on Rumahweb shared cPanel hosting (PHP 8.3, MySQL/MariaDB, cron). No Node build step: plain CSS/JS in `public/css`, `public/js`. No queue worker; scheduled work runs from `php artisan schedule:run` via cron.
- Code and database in English; UI strings wrapped in `__()` with Indonesian in `lang/id.json` (default locale `id`). Add every new string to `lang/id.json`.
- Permissions: `config/avos.php` `permissions` map (permission => roles; superuser always allowed). Each becomes a Gate; protect routes with `can:` middleware and views with `@can`. Warehouse never sees prices/cost.
- Document numbers only via `App\Services\DocumentNumber` (`{no}/{TYPE}-AVT/{roman month}/{year}`, monthly reset; `PRJ-YYMM-NNN` yearly).
- Models that matter for audit use `App\Models\Concerns\Auditable`. Issued documents are never deleted, only cancelled.
- Documents keep JSON snapshots of bill-to / deliver-to addresses.
- Money: decimal(18,2) IDR. Qty: decimal(12,2).

## Commands
- Tests: `php artisan test` (SQLite in memory). Keep them green.
- Local DB: `php artisan migrate:fresh --seed && php artisan db:seed --class=DemoSeeder`.
