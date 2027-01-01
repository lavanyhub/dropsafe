# DropSafe

**Live demo:** https://lavanyhub.github.io/dropsafe/ and its [dashboard](https://lavanyhub.github.io/dropsafe/admin/). GitHub Pages cannot run PHP, so the demo is a copy of the real pages, rebuilt every night, with cart, payment and delivery played in the browser. 
**The real app:** https://dropsafe-nomara-production.up.railway.app/ runs the PHP code and its database on Railway, with sample data and pretend payments. It sleeps when nobody is there, so the first page can take a few seconds.

A PHP 8.3 and MySQL store that stays correct on its worst day: a sale, where hundreds of people want the last few bags.

Small shops lose money in four quiet ways when traffic spikes. They sell stock they do not have. A customer pays, the browser closes, and the order vanishes. Cash-on-delivery parcels come back unopened. And the ad platform learns from the wrong sales. DropSafe is a full storefront built around those four problems.

```
$ php bin/console race
60 shoppers, 5 bags
  Usual code: 60 orders accepted, oversold by 55
  DropSafe:    5 orders accepted, oversold by 0
```

## Real data and training

The dashboard also runs on 99,441 real orders that Olist, a marketplace in Brazil, published. The app learned from them which parcels will come late: checking the riskiest 10% finds 42% of all late ones, on months it never learned from. The model is trained in Python and runs in plain PHP. A second real dataset, 1,067,371 sales rows, shows what the right indexes do: one customer's history went from 151 ms to 3 ms.

Where the data comes from, how it was checked and where the model is weak: [ml/README.md](ml/README.md).

## Run it

With Docker:

```bash
docker compose up -d --build
docker compose exec web php bin/console migrate
docker compose exec web php bin/console seed --demo
docker compose exec web php bin/console real-data     # 99,441 real orders, for the Real data and Training pages
docker compose exec web php bin/console admin you@example.com   # prints a password once
```

Open http://localhost:8080 and http://localhost:8080/admin.

As a free public demo: `railway.json` (or `render.yaml`) puts the shop and its database in one container, with sample data and pretend payments.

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
| Meta counts a sale twice, or never | The browser pixel and the server event share one id. The server event retries | `app.js`, `MetaCapi`, `Outbox` |
| GA4 and the shop disagree | `bin/console reconcile` lists every missing order against a 5% target | `src/Service/Reconciler.php` |

## Measured

| Check | Result |
|---|---|
| Tests | 54 pass, including 40 processes racing for 2 bags |
| `scripts/security_check.py` | 34 attacks and checks on the running shop, none got through |
| Lighthouse, mobile, home page | 99 performance, 100 accessibility, 100 best practices, 100 SEO |
| Lighthouse, mobile, product page | 99, 100, 100, 100 |
| LCP, home and product page | 2.2 s and 1.9 s (limit 2.5 s). CLS is 0 |
| Slowest admin query at 200,000 orders | 72.8 ms before, 0.1 ms after. See [docs/QUERIES.md](docs/QUERIES.md) |
| Encrypted backup | Restored into a scratch database, row counts match |
| A broken release | The health check failed and the site went back by itself |
| PSR-12 | 0 errors |

Speed numbers are lab runs on localhost. The shop also records LCP, INP and CLS from real visits, in the control room.

## The rest of the shop

| Area | What is there |
|---|---|
| Control room | Live sales, days of stock left, funnel, tracking gap, orders, products, discounts, reviews, redirects, security log |
| Checkout | Payment opens on the page, counts down the hold, recovers from a failed payment, and moves on by itself when the bank confirms |
| After buying | Signed tracking link, COD confirmation, cancel and refund, verified reviews |
| Messages | Email and WhatsApp for every step of an order. Newsletter with a confirm step, welcome, unpaid bag and win-back messages. Marketing only with permission, with one-click unsubscribe |
| Couriers | Compares rates, picks the cheapest good one, reads Shiprocket's own status numbers, ignores repeats, and looks up parcels that went quiet. After a failed delivery the customer picks a new day |
| Returns and refunds | Request, door pickup, inspection, refund. Part refunds too. Good units go back on sale, damaged ones do not. The database itself refuses to pay back more than was paid |
| Catalogue | Category pages, full-text search, filters by colour, price and stock |
| Amazon and Flipkart | Import orders and send stock back, so every channel sells from one pool |
| Content calendar | Post ideas made from today's real stock, sales and reviews, sent to Notion by a Node script |
| Tracking | Consent first. Then GA4, Meta pixel and server events with one shared id. Sales the browser missed are reported by the server |
| A/B tests | One on the product page, one in checkout, with a significance check |

## The operations agent

Every morning it reads sales, stock, stuck orders, tracking and speed, then suggests up to eight actions. **It cannot act.** A person approves each one, the shop checks it again, and the log keeps who decided.

It never receives a name, phone, email or address. Kinds of action come from a fixed list of five, and every target is checked against the database, so an invented one is refused. With a Claude API key it reasons over the numbers. Without one, or when the API is down, fixed rules take over.

## Security

- Prepared statements only, and output escaped in every template
- CSRF tokens, Argon2id passwords, and two-step sign-in that production requires
- Guessing is limited by address and by account
- Inline code runs only if its exact hash is on the list
- Uploaded pictures are redrawn, never stored as sent
- Production refuses to start without its own key, never falls back to pretend payments, and refuses commands that erase data

## Jobs, releases and backups

- `infra/crontab.txt`: every scheduled job
- `scripts/deploy.sh`: instant switch, health check, automatic and manual rollback
- `.github/workflows/`: tests, security attack, library audit, secret scan, staging, production with approval, uptime
- `scripts/backup.sh` and `scripts/restore_test.sh`: encrypted nightly, proven weekly

[docs/GO_LIVE.md](docs/GO_LIVE.md) lists every step. [docs/JD_MAP.md](docs/JD_MAP.md) shows where each skill is.

## What is not proven yet

- Razorpay, WhatsApp, Meta and Google have not been run against live accounts. Everything around them is tested.
- The Claude, Amazon, Flipkart, Shiprocket and Notion clients, and email over SMTP, ran against local stand-ins (`tests/fakes/run.sh`), not the real services.
- The Docker image and GitHub workflows were checked for syntax, but not run.
- The Tag Manager file has not been imported into a live account.
- COD risk weights are guesses until there are real returns to tune them with.

Font: Archivo, SIL Open Font License. Email: PHPMailer, LGPL 2.1.

Nomara is a fictional brand. The product pictures are 3D models made for this project.
