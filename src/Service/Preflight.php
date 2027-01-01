<?php

declare(strict_types=1);

namespace DropSafe\Service;

use DropSafe\App;

/** The go-live checklist, run by code. "must" items block a deploy, "later" items only remind. */
final class Preflight
{
    public function __construct(private readonly App $app)
    {
    }

    /** @return list<array{name:string,ok:bool,level:string,fix:string}> */
    public function run(): array
    {
        $c = $this->app->config;
        $db = $this->app->db;
        $live = $this->app->production;
        $must = static fn (string $n, bool $ok, string $fix): array => ['name' => $n, 'ok' => $ok, 'level' => 'must', 'fix' => $fix];
        $later = static fn (string $n, bool $ok, string $fix): array => ['name' => $n, 'ok' => $ok, 'level' => 'later', 'fix' => $fix];

        return [
            $must('Site runs over https', !$live || str_starts_with($this->app->url, 'https://'), 'Set APP_URL to the https address.'),
            $must('Link signing key', strlen($c->get('APP_KEY')) >= 32, 'Run php bin/console key and put the result in .env.'),
            $must('Errors are hidden from visitors', !$live || !filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOL), 'Turn display_errors off.'),
            $must('Payments are real', !$this->app->gateway->isSimulator() && $c->has('RAZORPAY_KEY_ID'), 'Add the Razorpay keys. Until then the simulator runs.'),
            $must('Payment webhook secret', !in_array($c->get('RAZORPAY_WEBHOOK_SECRET'), ['', 'local_webhook_secret'], true), 'Set a secret of your own in Razorpay and in .env.'),
            // Checked at sign-in too: in production the admin stays locked until two steps are set up.
            $must('Every admin uses two steps', (int) $db->value('SELECT COUNT(*) > 0 AND SUM(totp_secret IS NULL) = 0 FROM admins') === 1, 'Each admin opens Security and adds an authenticator app.'),
            $must('Settings file is private', !is_file($this->app->root . '/.env') || (fileperms($this->app->root . '/.env') & 0077) === 0, 'Run chmod 600 .env.'),
            $must('Email can be sent', $c->has('SMTP_HOST'), 'Add the SMTP settings. Until then mail is saved to var/log.'),
            $later('Fast cache', $this->app->cache->redis() !== null, 'Redis is optional. Files are used without it.'),
            $later('WhatsApp', $c->has('WHATSAPP_TOKEN'), 'Add the WhatsApp Cloud API token and approved templates.'),
            $later('Courier', $this->app->courier->isLive(), 'Add a Shiprocket API user. Until then a zone table is used.'),
            $later('Courier updates', $c->has('COURIER_WEBHOOK_TOKEN'), 'Set COURIER_WEBHOOK_TOKEN and give it to the courier.'),
            $later('Meta pixel and server events', $c->has('META_PIXEL_ID') && $c->has('META_CAPI_TOKEN'), 'Add the pixel id and token.'),
            $later('GA4 and Tag Manager', $c->has('GTM_ID') && $c->has('GA4_API_SECRET'), 'Import infra/gtm-container.json, then add the ids.'),
            $later('Search Console', $c->has('GOOGLE_SITE_VERIFICATION'), 'Add the verification code, then submit the sitemap.'),
            $later('Return pickups', $c->has('WAREHOUSE_ADDRESS') && $c->has('WAREHOUSE_PHONE'), 'Add the warehouse name, phone, address, city and state.'),
            $later('Amazon', $this->app->markets['amazon']->isLive(), 'Add the Selling Partner API keys.'),
            $later('Flipkart', $this->app->markets['flipkart']->isLive(), 'Add the seller API keys, then the FSN of each colour.'),
            $later('Content calendar', $c->has('NOTION_TOKEN'), 'Add a Notion token and a data source id.'),
            $later('AI agent', $c->has('ANTHROPIC_API_KEY'), 'Optional. Without a key the agent uses fixed rules.'),
        ];
    }
}
