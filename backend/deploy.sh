#!/bin/bash
set -e

echo ""
echo "=============================="
echo "  EcoStore API — Deploy"
echo "=============================="
echo ""

# 1. Composer
echo "→ Installing PHP dependencies..."
composer install --no-dev --optimize-autoloader --quiet
echo "  Done."

# 2. App key (only if not already set)
if grep -q "^APP_KEY=$" .env 2>/dev/null; then
    echo "→ Generating app key..."
    php artisan key:generate --force
fi

# 3. Migrations
echo "→ Running database migrations..."
php artisan migrate --force
echo "  Done."

# 4. Cache config, routes & views (speeds up every request)
# Must run as www-data: storage/bootstrap/cache are www-data-owned, and
# touch()'s utime() syscall needs real ownership, not just group-write via
# setgid — running these as `deploy` leaves files `www-data` can't later
# refresh, which 500s the live site with "Utime failed: Operation not
# permitted" (hit twice already, see CLAUDE.md).
echo "→ Caching config, routes & views (as www-data)..."
sudo -u www-data php artisan optimize:clear
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
sudo -u www-data php artisan view:cache
echo "  Done."

# 5. Storage ownership (not just permissions — see note above)
echo "→ Setting ownership..."
sudo chown -R www-data:www-data storage bootstrap/cache
echo "  Done."

# 6. Restart the queue worker — PHP can't hot-reload a class already loaded
# into a long-running process, so any deploy that doesn't restart it leaves
# queued jobs (exports, imports, notifications) silently running the OLD
# code indefinitely. Hit 2026-10-20: an 18-day-old worker kept exporting
# with a pre-change column list, exporting 0 successful rows every time.
echo "→ Restarting queue worker..."
pm2 restart ecostore-queue
echo "  Done."

echo ""
echo "=============================="
echo "  Deploy complete!"
echo "=============================="
echo ""
