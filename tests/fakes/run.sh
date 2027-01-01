#!/usr/bin/env bash
# Runs the Claude agent, the Amazon sync and real SMTP delivery against local stand-ins.
set -euo pipefail
cd "$(dirname "$0")/../.."
python3 tests/fakes/services.py 9099 & one=$!
python3 -m aiosmtpd -n -l 127.0.0.1:9025 > /tmp/smtp.txt 2>&1 & two=$!
trap 'kill $one $two' EXIT; sleep 1.5
echo "--- Agent on the Claude API format"
ANTHROPIC_API_KEY=test-key ANTHROPIC_BASE_URL=http://127.0.0.1:9099 php bin/console agent | head -1
echo "--- Agent when the API is down"
ANTHROPIC_API_KEY=test-key ANTHROPIC_BASE_URL=http://127.0.0.1:1 php bin/console agent 2>/dev/null | cut -c1-90 | head -1
echo "--- Amazon: first run, then a repeat"
export AMAZON_CLIENT_ID=a AMAZON_CLIENT_SECRET=b AMAZON_REFRESH_TOKEN=c AMAZON_SELLER_ID=S1 AMAZON_API_URL=http://127.0.0.1:9099 AMAZON_AUTH_URL=http://127.0.0.1:9099/token
php bin/console amazon; php bin/console amazon
echo "--- Email over SMTP"
SMTP_HOST=127.0.0.1 SMTP_PORT=9025 OWNER_EMAIL=owner@example.com php bin/console agent --mail > /dev/null
sleep .5; grep -aE "^(Subject|To|From):" /tmp/smtp.txt | head -3
