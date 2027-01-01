#!/usr/bin/env bash
# Nightly encrypted backup. Cron: 15 2 * * * /path/current/scripts/backup.sh
# BACKUP_KEY_FILE must exist, be readable only by you, and ALSO be kept somewhere else: without it a backup is useless.
set -euo pipefail
umask 077
root="$(cd "$(dirname "$0")/.." && pwd)"; dir="${BACKUP_DIR:-$root/var/backups}"; key="${BACKUP_KEY_FILE:-$HOME/.dropsafe-backup.key}"
mkdir -p "$dir"
[ -s "$key" ] || { echo "No key at $key. Create one: openssl rand -base64 48 > $key && chmod 600 $key" >&2; exit 1; }
file="$dir/dropsafe-$(date +%F-%H%M).sql.gz.enc"
# Put the database user and password in ~/.my.cnf so they never show up in the process list.
mysqldump --single-transaction --quick --routines "${DB_NAME:-dropsafe}" | gzip \
  | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:$key" -out "$file.part"
mv "$file.part" "$file"
find "$dir" -name '*.sql.gz.enc' -mtime +14 -delete
# A backup on the same server dies with the server. Set RCLONE_REMOTE, such as gdrive:dropsafe, to copy it away.
if [ -n "${RCLONE_REMOTE:-}" ]; then rclone copy "$file" "$RCLONE_REMOTE"; fi
echo "Saved $(basename "$file")"
