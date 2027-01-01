#!/usr/bin/env bash
# Nightly: 15 2 * * * /path/scripts/backup.sh   Keeps 14 days. Test a restore once a month.
set -euo pipefail
dir="$(cd "$(dirname "$0")/.." && pwd)/var/backups"; mkdir -p "$dir"
file="$dir/dropsafe-$(date +%F).sql.gz"
# Put user and password in ~/.my.cnf so they never show up in the process list.
mysqldump --single-transaction --quick "${DB_NAME:-dropsafe}" | gzip > "$file.part" && mv "$file.part" "$file"
gzip -t "$file"
find "$dir" -name '*.sql.gz' -mtime +14 -delete
echo "Saved $file"
