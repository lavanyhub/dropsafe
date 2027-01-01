# Where each line of the job description lives

| Job description | Look here |
|---|---|
| Catalogue, variants | `Service/Catalogue.php`, `/bags`, `/p/ridge-24` |
| Cart, checkout, coupons | `CheckoutController.php`, `Service/Pricing.php` |
| Order management, admin panel | `Service/Orders.php`, `/admin` |
| MVC, PSR-12, Composer | `src/`, `composer.json`, `composer.lock` |
| Schema, indexing, EXPLAIN, transactions | `database/migrations/`, `docs/QUERIES.md`, `Service/Stock.php` |
| Razorpay orders, signatures, webhooks, refunds, links | `RazorpayGateway.php`, `Service/Webhooks.php` |
| MySQL on a million real rows | `scripts/speed_test.php`, `resources/speed.json`, `/admin/real-data` |
| Machine learning on real orders | `ml/`, `Service/LateRisk.php`, `/admin/training` |
| UPI and COD | `Service/Orders.php`, `Service/RtoRisk.php` |
| Rates, AWB, tracking, NDR, RTO | `Integration/Courier.php`, `ShiprocketStatus.php`, `Orders::courierUpdate()`, `retryDelivery()` |
| Returns | `Service/Returns.php`, `/admin/returns` |
| WhatsApp and email, transactional and marketing | `WhatsApp.php`, `Service/Emails.php`, `Service/Campaigns.php` |
| Merchant Center feed | `SeoController::feed()` |
| Marketplace sync | `Integration/Marketplace.php`, `AmazonSeller.php`, `FlipkartSeller.php`, `Service/MarketSync.php` |
| Core Web Vitals, images, inline CSS, deferred JS | `views/layout.php`, `scripts/images.py`, `public/assets/app.js` |
| OPcache, Redis, page cache, Cloudflare | `Dockerfile`, `Core/Cache.php`, `public/index.php`, `docs/GO_LIVE.md` |
| A/B tests | `Service/Experiment.php`, `/admin/growth` |
| GA4 through GTM | `infra/gtm-container.json`, `dataLayer` events in the controllers |
| Meta pixel and Conversions API | `public/assets/app.js`, `Integration/MetaCapi.php` |
| Clean exports | `/admin/export`, `scripts/sheets_sync.py` |
| JSON-LD, canonical, sitemap, robots, clean URLs, 301 | `views/product.php`, `views/bags.php`, `SeoController.php`, `/admin/redirects` |
| Search Console | `scripts/search_console.py` |
| OWASP Top 10 | `SECURITY.md`, `scripts/security_check.py` |
| HTTPS, HSTS, headers, audits | `public/index.php`, `.github/workflows/ci.yml`, `Service/Audit.php` |
| Staging, backups, uptime, cron | `.github/workflows/`, `scripts/`, `infra/crontab.txt` |
| Automation in Python and Node.js | `scripts/`, `src/Agent/` |
| PHPUnit, Docker, GitHub Actions | `tests/`, `Dockerfile`, `.github/workflows/ci.yml` |
