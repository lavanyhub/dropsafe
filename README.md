# DropSafe

A PHP 8.3 and MySQL store that stays correct on its worst day: a sale, where hundreds of people want the last few bags.

Small shops lose money in four quiet ways when traffic spikes. They sell stock they do not have. A customer pays, the browser closes, and the order vanishes. Cash-on-delivery parcels come back unopened. And the ad platform learns from the wrong sales. DropSafe is a full storefront built around those four problems.

```
$ php bin/console race
60 shoppers, 5 bags
  Usual code: 60 orders accepted, oversold by 55
  DropSafe:    5 orders accepted, oversold by 0
```

## Run it

With Docker:

```bash
docker compose up -d --build
docker compose exec web php bin/console migrate
docker compose exec web php bin/console seed --demo
docker compose exec web php bin/console admin you@example.com   # prints a password once
```

Open http://localhost:8080 and http://localhost:8080/admin.

Without Docker you need PHP 8.2+, MySQL 8 or MariaDB 10.6+, and Composer:

```bash
cp .env.example .env && composer install
php bin/console migrate && php bin/console seed --demo
php -S localhost:8080 -t public public/index.php
```

No Razorpay keys? The payment page becomes a simulator. It signs its messages like the real gateway, so the same checking code runs. Press **Customer pays, then the browser closes** to see the webhook save the order.

## How each problem is solved

| Problem | What DropSafe does | Where |
|---|---|---|
| Two people buy the last bag | Checks and claims stock in one SQL statement, inside a transaction. A database `CHECK` is the last guard | `src/Service/Stock.php` |
| Stock stuck in abandoned carts | Holds items for 15 minutes, then a cron job puts them back | `Orders::expireHolds` |
| Paid, but the browser closed | The webhook confirms the order on its own | `src/Service/Webhooks.php` |
| The same webhook arrives twice | Row lock plus payment id: the second one changes nothing | `Orders::markPaid` |
| Money arrives after the hold ended | Wins the stock back if it can, otherwise refunds | `Orders::markPaid` |
| COD parcels refused at the door | Scores each order with plain rules. Risky ones wait for a WhatsApp yes | `src/Service/RtoRisk.php` |
| Meta counts a sale twice, or never | Browser and server events share one id. The server event retries until sent | `MetaCapi`, `Outbox` |
| GA4 and the shop disagree | `bin/console reconcile` lists every missing order against a 5% target | `src/Service/Reconciler.php` |

## Measured, on my machine

| Check | Result |
|---|---|
| Tests | 22 pass, including 40 processes racing for 2 bags |
| Lighthouse, mobile, home page | 99 performance, 100 accessibility, 100 best practices, 100 SEO |
| Lighthouse, mobile, product page | 96, 100, 100, 100 |
| LCP, home and product page | 2.0 s and 1.8 s (target 2.5 s) |
| CLS | 0 |
| PSR-12 | 0 errors |

These are lab numbers on localhost. INP needs real visitors, so it is not claimed here.

## Security

Prepared statements only, output escaping in every template, CSRF tokens, Argon2id passwords, rate limits on login and all form posts, strict session cookies, a nonce-based content security policy, and CSV exports that cannot run as Excel formulas. HSTS switches on when `APP_URL` is https.

## Jobs to schedule

```
* * * * *  php /app/bin/console work
* * * * *  php /app/bin/console expire
15 2 * * * /app/scripts/backup.sh
0 * * * *  python3 /app/scripts/sheets_sync.py
```

## What is not proven yet

- Razorpay, Shiprocket, WhatsApp and Meta clients are written from their API formats but have not been run against live accounts. Only the simulator path is tested.
- Docker and the GitHub Actions file have not been run yet. Local tests ran on MariaDB 10.11 with PHPUnit 9.6.
- The COD risk weights are guesses. They need real delivered and returned orders to tune.
- A COD order confirmed later by WhatsApp never returns to the thank-you page, so GA4 misses it. The fix is the GA4 Measurement Protocol, sent from the outbox.

Nomara is a fictional brand. The product pictures are 3D models made for this project.

Font: Archivo, SIL Open Font License.
