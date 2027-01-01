#!/usr/bin/env bash
# Runs the real client code for Claude, Amazon, Flipkart, Shiprocket, Notion and SMTP against local stand-ins.
set -euo pipefail
cd "$(dirname "$0")/../.."
python3 tests/fakes/services.py 9099 & one=$!
python3 -m aiosmtpd -n -l 127.0.0.1:9025 > /tmp/smtp.txt 2>&1 & two=$!
trap 'kill $one $two' EXIT; sleep 1.5
echo "--- Agent on the Claude API format"
ANTHROPIC_API_KEY=test-key ANTHROPIC_BASE_URL=http://127.0.0.1:9099 php bin/console agent | head -1
echo "--- Agent when the API is down"
ANTHROPIC_API_KEY=test-key ANTHROPIC_BASE_URL=http://127.0.0.1:1 php bin/console agent 2>/dev/null | cut -c1-90 | head -1
echo "--- Amazon and Flipkart: first run, then a repeat"
export AMAZON_CLIENT_ID=a AMAZON_CLIENT_SECRET=b AMAZON_REFRESH_TOKEN=c AMAZON_SELLER_ID=S1 AMAZON_API_URL=http://127.0.0.1:9099 AMAZON_AUTH_URL=http://127.0.0.1:9099/token
export FLIPKART_APP_ID=app FLIPKART_APP_SECRET=secret FLIPKART_LOCATION_ID=LOC1 FLIPKART_API_URL=http://127.0.0.1:9099
php -r 'require "vendor/autoload.php"; (new DropSafe\App(getcwd()))->db->run("UPDATE variants SET flipkart_fsn = ? WHERE sku = ?", ["ACCFAKEFAKE0001", "LOOP-6-GRAPHITE"]);'
php bin/console markets; php bin/console markets
echo "--- Shiprocket: rate, booking, pickup, new attempt, lookup, return"
SHIPROCKET_EMAIL=a SHIPROCKET_PASSWORD=b SHIPROCKET_API_URL=http://127.0.0.1:9099/ship WAREHOUSE_NAME=Nomara WAREHOUSE_PHONE=9876543210 \
  WAREHOUSE_ADDRESS="Plot 1" WAREHOUSE_CITY=Hyderabad WAREHOUSE_STATE=Telangana php tests/fakes/shiprocket.php
echo "--- Notion content calendar: first run, then a repeat"
export NOTION_TOKEN=t NOTION_DATA_SOURCE_ID=ds NOTION_API_URL=http://127.0.0.1:9099/notion
for i in 1 2; do php bin/console content | node scripts/content_calendar.mjs; done
echo "--- Email over SMTP"
SMTP_HOST=127.0.0.1 SMTP_PORT=9025 OWNER_EMAIL=owner@example.com php bin/console agent --mail > /dev/null
sleep .5; grep -aE "^(Subject|To|From):" /tmp/smtp.txt | head -3
