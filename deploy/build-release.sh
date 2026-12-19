#!/usr/bin/env bash
# Builds avos-release.zip for Rumahweb cPanel (no Composer/Node needed on the server).
# Extract the zip in the home folder (/home/avit2814): it creates
#   avos/                              app code (outside the web root)
#   public_html/avos.avitek.co.id/     web root: index.php, .htaccess, css, js
set -euo pipefail
SRC="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$SRC/avos-release.zip}"
WORK="$(mktemp -d)"
DOCROOT="public_html/avos.avitek.co.id"
mkdir -p "$WORK/avos" "$WORK/$DOCROOT"
git -C "$SRC" archive HEAD | tar -x -C "$WORK/avos"
(cd "$WORK/avos" && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --quiet && find vendor -name .git -type d -prune -exec rm -rf {} + \
  && find vendor -mindepth 3 -maxdepth 3 -type d \( -iname tests -o -iname docs -o -iname doc -o -iname samples -o -iname examples -o -name .github -o -name dev-tools \) -prune -exec rm -rf {} +)
rm -rf "$WORK/avos/tests" "$WORK/avos/deploy" "$WORK/avos/database/database.sqlite"
cp -r "$WORK/avos/public/." "$WORK/$DOCROOT/"
cat > "$WORK/$DOCROOT/index.php" <<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$base = dirname(__DIR__, 2).'/avos';

if (file_exists($maintenance = $base.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $base.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $base.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
PHP
mkdir -p "$WORK/avos/storage/app/private" "$WORK/avos/storage/framework/"{cache/data,sessions,views} "$WORK/avos/storage/logs" "$WORK/avos/bootstrap/cache"
rm -f "$OUT"
(cd "$WORK" && zip -qr "$OUT" avos "$DOCROOT")
rm -rf "$WORK"
echo "Built $OUT"
