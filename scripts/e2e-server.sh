#!/usr/bin/env sh
# Starts a fresh, seeded app on http://127.0.0.1:$E2E_PORT (default 8001) for Playwright.
# Uses its own .env.e2e and database/e2e.sqlite so dev data is untouched.
# Run `npm run build` first: the E2E server serves the built assets.
set -e
cd "$(dirname "$0")/.."
ROOT="$(pwd)"
PORT="${E2E_PORT:-8001}"

rm -f public/hot

cat > .env.e2e <<ENV
APP_NAME=StoreManagement
APP_ENV=e2e
APP_KEY=
APP_DEBUG=true
APP_URL=http://127.0.0.1:$PORT
APP_TIMEZONE=Asia/Ho_Chi_Minh
LOG_CHANNEL=stderr
DB_CONNECTION=sqlite
DB_DATABASE=$ROOT/database/e2e.sqlite
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
SANCTUM_STATEFUL_DOMAINS=127.0.0.1:$PORT,localhost:$PORT
SEED_ADMIN_NAME=Administrator
SEED_ADMIN_EMAIL=admin@example.com
SEED_ADMIN_PASSWORD=password
SEED_STAFF_NAME="Staff Member"
SEED_STAFF_EMAIL=staff@example.com
SEED_STAFF_PASSWORD=password
STORE_LOW_STOCK_THRESHOLD=5
STORE_LOGIN_ATTEMPTS_PER_MINUTE=1000
ENV

php artisan key:generate --env=e2e --force --no-interaction
rm -f database/e2e.sqlite
touch database/e2e.sqlite
php artisan migrate:fresh --seed --force --env=e2e --no-interaction
php artisan cache:clear --env=e2e --no-interaction >/dev/null
exec php artisan serve --env=e2e --host=127.0.0.1 --port="$PORT"
