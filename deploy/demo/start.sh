#!/usr/bin/env bash
# Starts the database, brings the sample dates up to today, then serves the shop.
set -euo pipefail
cd "$(dirname "$0")/../.."
export PORT="${PORT:-10000}" APP_ENV=demo
# The host tells us our own address.
if [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then APP_URL="https://$RAILWAY_PUBLIC_DOMAIN"; fi
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost:$PORT}}"
: "${DEMO_ADMIN_PASSWORD:?Set DEMO_ADMIN_PASSWORD}"
# The data starts fresh every time, so these secrets can too.
fresh() { php -r 'echo bin2hex(random_bytes(32));'; }
export APP_KEY="${APP_KEY:-$(fresh)}" RAZORPAY_WEBHOOK_SECRET="${RAZORPAY_WEBHOOK_SECRET:-$(fresh)}"
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
mariadbd --user=mysql &
for _ in $(seq 120); do mariadb-admin ping > /dev/null 2>&1 && break; sleep 1; done
php bin/console demo
if [ "$(id -u)" = 0 ] && id www-data > /dev/null 2>&1; then chown -R www-data:www-data var; fi
(while true; do php bin/console work; php bin/console expire; sleep 45; done) > /dev/null 2>&1 &
if [ "$PORT" != 80 ] && [ -f /etc/apache2/ports.conf ]; then echo "Listen $PORT" > /etc/apache2/ports.conf; fi
exec "${@:-apache2-foreground}"
