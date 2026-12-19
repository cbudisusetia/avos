# Deploy on Rumahweb cPanel

1. cPanel > Manage My Databases: create database `avit2814_avos` and user `avit2814_avos`, add the user to the database with ALL PRIVILEGES.
2. cPanel > Email Accounts: create `avos@avitek.co.id` (reminder sender).
3. Build `avos-release.zip` with `deploy/build-release.sh`, upload it to the home folder (`/home/avit2814`) in File Manager and Extract. It creates `avos/` (app) and `public_html/avos.avitek.co.id/` (web root files).
4. Upload the users CSV to `avos/storage/app/users.csv`.
5. cPanel > Terminal:
   ```
   cd ~/avos && /opt/cpanel/ea-php83/root/usr/bin/php artisan avos:install --users=storage/app/users.csv
   ```
   Note the temporary passwords it prints, then delete `storage/app/users.csv`.
6. cPanel > Cron Jobs: add the line printed at the end (every minute).
7. cPanel > Domains: Force HTTPS on for avos.avitek.co.id.

Update: build a new zip, extract over the old one (keeps `.env` and `storage`), then run
`/opt/cpanel/ea-php83/root/usr/bin/php artisan migrate --force && /opt/cpanel/ea-php83/root/usr/bin/php artisan optimize` in `~/avos`.
