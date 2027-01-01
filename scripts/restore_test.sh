#!/usr/bin/env bash
# Proves the newest backup works: restores it into a scratch database, compares row counts, then drops the scratch copy.
# Cron, once a week: 0 4 * * 0 /path/current/scripts/restore_test.sh
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"; dir="${BACKUP_DIR:-$root/var/backups}"; key="${BACKUP_KEY_FILE:-$HOME/.dropsafe-backup.key}"
live="${DB_NAME:-dropsafe}"; scratch="${live}_restore_test"; file="$(ls -t "$dir"/*.sql.gz.enc | head -1)"
mysql -e "DROP DATABASE IF EXISTS \`$scratch\`; CREATE DATABASE \`$scratch\`"
trap 'mysql -e "DROP DATABASE IF EXISTS \`$scratch\`"' EXIT
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$key" -in "$file" | gunzip | mysql "$scratch"
for t in orders order_items variants stock_ledger; do
  a=$(mysql -N -e "SELECT COUNT(*) FROM \`$scratch\`.$t"); b=$(mysql -N -e "SELECT COUNT(*) FROM \`$live\`.$t")
  echo "$t: backup $a, live $b"; [ "$a" -gt 0 ] && [ "$a" -le "$b" ] || { echo "Restore does not look right" >&2; exit 1; }
done
echo "Restore works: $(basename "$file")"
