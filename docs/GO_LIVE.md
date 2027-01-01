# Going live

`php bin/console preflight` checks this list for you. A deploy to production stops by itself while anything marked FIX is open.

## 1. Server

Any host with PHP 8.2+, MySQL 8 or MariaDB 10.6+, SSH and cron works. Hostinger's Business plan and up, or any small VPS. The content calendar also needs Node 20.6 or newer.

1. Make a base folder, such as `/home/USER/shop`, with `shared/.env` inside it. Copy `.env.example` and fill it in.
2. Point the site's web root at `/home/USER/shop/current/public`. On shared hosting: `ln -s /home/USER/shop/current/public public_html`.
3. Turn on HTTPS in the hosting panel.
4. Paste `infra/crontab.txt` into `crontab -e`.
5. Make the backup key, and keep a copy off the server: `openssl rand -base64 48 > ~/.dropsafe-backup.key && chmod 600 ~/.dropsafe-backup.key`

## 2. GitHub

1. Create two environments in Settings > Environments: `staging` and `production`. Add yourself as a required reviewer on `production`.
2. Give each one these secrets: `SSH_HOST`, `SSH_USER`, `SSH_PORT`, `SSH_KEY`, `SSH_KNOWN_HOSTS`. And these variables: `BASE_DIR`, `SITE_URL`.
3. Set the repository variable `DEPLOY_READY` to `yes`. Until then the deploy job is skipped.
4. Protect `main`, so changes arrive by pull request with green checks.

A push to `main` goes to staging. Production waits for your click. To go back: `deploy.sh --rollback /home/USER/shop`.

## 3. Accounts

| Service | What to do | Settings |
|---|---|---|
| Razorpay | Start with test keys. Add a webhook to `/webhooks/razorpay` for `payment.captured` and `payment_link.paid`. Pay once in test mode, then switch | `RAZORPAY_*` |
| Email | Any SMTP service. Add its SPF and DKIM records, or mail lands in spam | `SMTP_*`, `MAIL_FROM` |
| Shiprocket | Create an API user. Name the pickup address `Primary`. Point its webhook straight at `/webhooks/courier`, with your token in the `x-api-key` header. The address must not contain `sr` or `kr`. Add the warehouse address, so return pickups know where to go | `SHIPROCKET_*`, `WAREHOUSE_*`, `COURIER_WEBHOOK_TOKEN` |
| WhatsApp | Get these templates approved, each with two blanks, name and order number: `order_confirmed`, `cod_verify`, `payment_link`, `shipped`, `delivery_missed`, `review_request`, `cancelled`, `abandoned_cart`, `return_received`, `return_pickup`, `return_rejected`. In `refund_sent` the second blank is the amount, and in `win_back` it is the shop link | `WHATSAPP_*`, `META_GRAPH_VERSION` |
| Meta | Add the pixel and token. Use a test code first and look for "deduplicated" in Events Manager | `META_*` |
| Google | Import `infra/gtm-container.json` in Tag Manager and set your GA4 id. Check in preview mode, because the file has not been imported into a live account yet | `GTM_ID`, `GA4_*` |
| Search Console | Add the verification code, submit `/sitemap.xml`, then run `scripts/search_console.py` weekly | `GOOGLE_SITE_VERIFICATION` |
| Merchant Center | Add `/feed/google.xml` as a scheduled feed | none |
| Amazon | Register a private Selling Partner app | `AMAZON_*` |
| Flipkart | Register a self-access app in the seller API portal. Add each colour's FSN in the product editor | `FLIPKART_*` |
| Notion | Create an integration, share the content calendar with it, and copy the data source id. Column names are at the top of `scripts/content_calendar.mjs` | `NOTION_*` |
| Agent | Optional. Add a Claude API key and a monthly limit in the console | `ANTHROPIC_API_KEY` |

## 4. Cloudflare

1. Proxy the domain, set SSL to Full (strict), and set `TRUST_CLOUDFLARE=1`.
2. Cache rule: path is `/` and there is no `__Host-ds` cookie: eligible for cache, respect origin headers. The home page already sends the right ones.
3. Cache rule: `/img/*` and `/assets/*`: cache for a month.
4. Never cache `/checkout`, `/pay`, `/track`, `/admin` or `/webhooks`.
5. Rate limit `/admin/login` to 10 per minute as a second lock.

## 5. First hour

Place one real order of your own, refund it, and run `php bin/console reconcile` the next day.
