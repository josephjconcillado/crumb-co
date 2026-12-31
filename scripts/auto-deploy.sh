#!/usr/bin/env bash
# Runs on the Hostinger server from cron. When GitHub has a new commit on main, it builds that commit
# beside the live site and swaps it in only if everything works. Otherwise the live site stays as it is.
# Setup and recovery: docs/HOSTINGER_DEPLOYMENT.md
set -uo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"            # the folder that holds app/ and public_html/
PHP="${PHP:-/opt/alt/php83/usr/bin/php}"; COMPOSER="${COMPOSER_BIN:-/usr/local/bin/composer2}"
REPO="${REPO:-https://github.com/josephjconcillado/crumb-co.git}"; BRANCH="${BRANCH:-main}"
[ -d /opt/alt/alt-nodejs24/root/usr/bin ] && export PATH="/opt/alt/alt-nodejs24/root/usr/bin:$PATH"
export HOME="${HOME:-$(dirname "$(dirname "$ROOT")")}" COMPOSER_ALLOW_SUPERUSER=1 GIT_TERMINAL_PROMPT=0
export RAYON_NUM_THREADS=2 TOKIO_WORKER_THREADS=2 UV_THREADPOOL_SIZE=2   # stay gentle on the shared process limit
LOG="$ROOT/deploy.log"; NEXT="$ROOT/app-next"; PREV="$ROOT/app-previous"
umask 022
exec 9>"$ROOT/.deploy.lock"; flock -n 9 || exit 0

# Renaming the website in hPanel moves this folder. The cached settings then point at the old one and every page fails.
if [ -f "$ROOT/app/.env" ] && [ -f "$ROOT/app/artisan" ] && ! grep -qF "$(cd "$ROOT/app" && pwd -P)/" "$ROOT/app/bootstrap/cache/config.php" 2>/dev/null; then
  [ "$(basename "$(dirname "$ROOT")")" = domains ] && sed -i "s|^APP_URL=.*|APP_URL=https://$(basename "$ROOT")|" "$ROOT/app/.env"
  rm -f "$ROOT/app/bootstrap/cache/config.php" "$ROOT"/app/bootstrap/cache/routes-*.php
  if ( cd "$ROOT/app" && "$PHP" artisan config:cache && "$PHP" artisan route:cache && "$PHP" artisan view:clear && "$PHP" artisan view:cache ) >> "$LOG" 2>&1; then M="Settings rebuilt for"; else M="FAILED to rebuild settings for"; fi
  echo "$(date '+%F %T') $M $(basename "$ROOT")" >> "$LOG"
fi

NEW="$(git ls-remote "$REPO" "refs/heads/$BRANCH" 2>/dev/null | cut -f1)"
[ -n "$NEW" ] || exit 0                           # GitHub not reachable: try again next time
[ "$NEW" = "$(git -C "$ROOT/app" rev-parse HEAD 2>/dev/null)" ] && exit 0
[ "$NEW" = "$(cat "$ROOT/.deploy-failed" 2>/dev/null)" ] && exit 0   # already failed: wait for a new commit

say() { echo "$(date '+%F %T') $*" >> "$LOG"; }
fail() { say "FAILED ${NEW:0:7}: $* The previous version is still live."; echo "$NEW" > "$ROOT/.deploy-failed"; rm -rf "$NEXT"; exit 1; }
[ -f "$LOG" ] && [ "$(wc -c < "$LOG")" -gt 500000 ] && tail -c 100000 "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
say "Building ${NEW:0:7}"
rm -rf "$NEXT"
git clone -q --depth 1 -b "$BRANCH" "$REPO" "$NEXT" >> "$LOG" 2>&1 || fail "Could not download the code."
NEW="$(git -C "$NEXT" rev-parse HEAD)"
cp -p "$ROOT/app/.env" "$NEXT/.env" || fail "No .env file."
cd "$NEXT" || exit 1
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress >> "$LOG" 2>&1 || fail "composer install."
npm ci --no-fund --no-audit >> "$LOG" 2>&1 || fail "npm ci."
npm run build >> "$LOG" 2>&1 || fail "Front-end build."
rm -rf node_modules
"$PHP" artisan route:list > /dev/null 2>> "$LOG" || fail "The app does not start."
"$PHP" artisan migrate --force >> "$LOG" 2>&1 || fail "Database migration."

# Public files first. Old build files stay, so pages that are already open keep working.
cp -R public/build/assets/. "$ROOT/public_html/build/assets/" && find public -mindepth 1 -maxdepth 1 ! -name index.php ! -name build ! -name uploads ! -name hot -exec cp -R {} "$ROOT/public_html/" \; || fail "Copying public files."
cp -p "$ROOT/public_html/build/manifest.json" "$ROOT/.manifest-previous"
cd "$ROOT" && rm -rf "$PREV" "$NEXT/storage"
mv app/storage "$NEXT/storage" && mv app "$PREV" && mv "$NEXT" app || { say "Swap failed. See docs/HOSTINGER_DEPLOYMENT.md"; exit 1; }
cp app/public/build/manifest.json public_html/build/manifest.json
caches() { ( cd "$ROOT/app" && "$PHP" artisan config:cache && "$PHP" artisan route:cache && "$PHP" artisan view:clear && "$PHP" artisan view:cache ) >> "$LOG" 2>&1; }
caches; OK=$?

URL="${CHECK_URL:-$(sed -n 's/^APP_URL=//p' app/.env | tr -d '"')}"
sleep "${SETTLE:-8}"   # PHP keeps compiled files for a few seconds, so an instant check would test the old code
if [ $OK -eq 0 ]; then for u in /up /api/home; do curl -fsS -m 20 -o /dev/null "$URL$u" 2>> "$LOG" || OK=1; done; fi
if [ $OK -ne 0 ]; then
  rm -rf "$NEXT"; mv app/storage "$PREV/storage"; mv app "$NEXT"; mv "$PREV" app; cp "$ROOT/.manifest-previous" public_html/build/manifest.json; caches
  fail "The new version did not answer, so it was rolled back."
fi
rm -f "$ROOT/.deploy-failed"; find public_html/build/assets -type f -mtime +30 -delete 2>/dev/null
# Keep this script itself up to date. mv is atomic, so the running copy is not disturbed.
cp app/scripts/auto-deploy.sh "$ROOT/.auto-deploy.new" 2>/dev/null && mv "$ROOT/.auto-deploy.new" "$ROOT/auto-deploy.sh"
say "Live: ${NEW:0:7} $(git -C app log -1 --format=%s)"
