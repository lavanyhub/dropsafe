#!/usr/bin/env bash
# Runs ON THE SERVER over SSH. The live site is one symlink, so a release switches in an instant and can switch back.
#   deploy.sh <package.tar.gz> <base folder> <health url>
#   deploy.sh --rollback <base folder>
# Layout: base/releases/<time>   base/shared/.env   base/shared/{var,img}   base/current -> releases/<time>
# Point the web root at base/current/public.
set -euo pipefail
switch() { ln -sfn "$1" "$2/current.new" && mv -Tf "$2/current.new" "$2/current"; }
if [ "$1" = "--rollback" ]; then
  base="$2"; now="$(readlink -f "$base/current")"
  prev="$(ls -1d "$base"/releases/*/ | sed 's:/$::' | grep -vx "$now" | sort | tail -1)"
  [ -n "$prev" ] || { echo "No earlier release to go back to" >&2; exit 1; }
  switch "$prev" "$base"; echo "Back on $(basename "$prev")"; exit 0
fi
package="$1"; base="$2"; health="$3"; php="${PHP_BIN:-php}"
[ -f "$base/shared/.env" ] || { echo "Create $base/shared/.env first" >&2; exit 1; }
release="$base/releases/$(date +%Y%m%d%H%M%S)"; before="$(readlink -f "$base/current" 2>/dev/null || true)"
mkdir -p "$release" "$base"/shared/var/{log,cache,backups} "$base/shared/img"
tar -xzf "$package" -C "$release"
chmod 600 "$base/shared/.env"; ln -s "$base/shared/.env" "$release/.env"
rm -rf "${release:?}/var"; ln -s "$base/shared/var" "$release/var"
# Pictures uploaded in the admin must outlive a release.
tar -C "$release/public/img" -cf - . | tar -C "$base/shared/img" -xf - --skip-old-files; rm -rf "${release:?}/public/img"; ln -s "$base/shared/img" "$release/public/img"
"$php" "$release/bin/console" migrate        # migrations only add, so the old release keeps working while this runs
"$php" "$release/bin/console" preflight      # stops here, before visitors notice anything, if the settings are not safe
switch "$release" "$base"
sleep "${SETTLE:-2}"
if ! curl -fsS --max-time 10 "$health" > /dev/null; then
  echo "Health check failed" >&2
  [ -n "$before" ] && switch "$before" "$base" && echo "Went back to $(basename "$before")" >&2
  exit 1
fi
ls -1d "$base"/releases/*/ | sort | head -n -5 | xargs -r rm -rf --
echo "Live: $(basename "$release")"
