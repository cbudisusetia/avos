# AVOS · Avitek Operations Suite

Internal operations system for PT Avion Visi Teknologi (Avitek): customers, suppliers, products, supplier POs, stock with serial numbers, quotations, customer POs and projects, delivery orders, proforma and tax invoices, payments, warranty and service reminders, and Coretax faktur export.

Stack: Laravel 13, PHP 8.3, MySQL / MariaDB. No Node build needed.

## Status

| Phase | Scope | Status |
|---|---|---|
| 1 | Database schema (all modules), sign-in, users and roles, EN/ID UI, master data | done |
| 2 | Supplier POs with approval and ETA, goods receipt with serials, stock, supplier invoices | done |
| 3 | Quotations with approval, customer POs, projects, DO (incl. drop ship), PI, invoices, payments, BAST | done |
| 4 | Warranty/service, reminders (email, WhatsApp Cloud API), Coretax XML export, dashboard, Excel export | done |
| 5 | Excel data import, go-live, 2FA | next |

## Local setup

```sh
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed          # prints the first superuser's temporary password
php artisan db:seed --class=DemoSeeder   # optional sample data
php artisan serve
php artisan test
```

## Deploying to Rumahweb (cPanel)

Not done yet; needs the owner's go-ahead. Planned layout:

- App code in `/home/avit2814/avos` (outside `public_html`).
- Document root `public_html/avos.avitek.co.id` holds only the contents of `public/`, with `index.php` paths pointed at `/home/avit2814/avos`.
- MySQL database and user created in cPanel; `.env` with `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://avos.avitek.co.id`, `SESSION_LIFETIME=480`, `SESSION_SECURE_COOKIE=true`, SMTP for `avos@avitek.co.id`.
- Cron every minute: `cd /home/avit2814/avos && php artisan schedule:run >> /dev/null 2>&1`.
- `php artisan migrate --force --seed`, then `php artisan config:cache route:cache view:cache`.
