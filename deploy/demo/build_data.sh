#!/usr/bin/env bash
# Runs once, while the image is built: a month of sample orders, so the demo starts quickly.
set -euo pipefail
cd "$(dirname "$0")/../.."
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
[ -d /var/lib/mysql/mysql ] || mariadb-install-db --user=mysql --datadir=/var/lib/mysql > /dev/null
mariadbd --user=mysql & db=$!
for _ in $(seq 60); do mariadb-admin ping > /dev/null 2>&1 && break; sleep 1; done
mariadb -e "CREATE DATABASE dropsafe CHARACTER SET utf8mb4; CREATE USER app@127.0.0.1 IDENTIFIED BY 'app', app@localhost IDENTIFIED BY 'app';
  GRANT ALL ON dropsafe.* TO app@127.0.0.1; GRANT ALL ON dropsafe.* TO app@localhost;"
php bin/console migrate
php bin/console seed --demo
php bin/console real-data
rm -rf var/cache/* var/log/*
mariadb-admin shutdown
wait "$db"
