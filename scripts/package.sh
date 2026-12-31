#!/usr/bin/env bash
# Builds release/crumb-release.zip for Hostinger: app/ (private code) and public_html/ (web root).
# Run on your own computer from the project folder:  bash scripts/package.sh
set -euo pipefail
cd "$(dirname "$0")/.."
export COMPOSER_ALLOW_SUPERUSER=1
command -v zip >/dev/null || { echo "Install zip first."; exit 1; }
[ "${SKIP_NPM:-}" = 1 ] || npm ci
npm run build
rm -rf release && mkdir -p release/app release/public_html
cp -R app bootstrap config database resources routes artisan composer.json composer.lock .env.example release/app/
rm -rf release/app/resources/js release/app/resources/css release/app/bootstrap/cache/*.php
mkdir -p release/app/storage/{app/public,logs,framework/{cache/data,sessions,views}}
find release/app/storage -type d -empty -exec touch {}/.gitkeep \;
(cd release/app && composer install --no-dev --optimize-autoloader --no-interaction --no-progress)
rm -f release/app/bootstrap/cache/config.php release/app/bootstrap/cache/routes-v7.php
cp -R public/. release/public_html/
rm -rf release/public_html/uploads release/public_html/hot && mkdir -p release/public_html/uploads
cat > release/public_html/uploads/.htaccess <<'H'
# Uploaded files are pictures. Never run code from here.
<FilesMatch "\.(php|phtml|phar|cgi|pl|py|sh)$">
  Require all denied
</FilesMatch>
Options -ExecCGI -Indexes
H
cat > release/public_html/index.php <<'P'
<?php
// The application code lives next to public_html, outside the web root.
define('LARAVEL_START', microtime(true));
$app = __DIR__.'/../app';
if (file_exists($m = $app.'/storage/framework/maintenance.php')) require $m;
require $app.'/vendor/autoload.php';
$laravel = require_once $app.'/bootstrap/app.php';
$laravel->usePublicPath(__DIR__);
$laravel->handleRequest(Illuminate\Http\Request::capture());
P
(cd release && zip -qr crumb-release.zip app public_html)
echo "Ready: release/crumb-release.zip ($(du -h release/crumb-release.zip | cut -f1))"
