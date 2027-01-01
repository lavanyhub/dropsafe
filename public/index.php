<?php

declare(strict_types=1);

use DropSafe\App;
use DropSafe\Controller\AdminController;
use DropSafe\Controller\AdminOpsController;
use DropSafe\Controller\AdminReturnsController;
use DropSafe\Controller\AdminShopController;
use DropSafe\Controller\CareController;
use DropSafe\Controller\CheckoutController;
use DropSafe\Controller\HookController;
use DropSafe\Controller\SeoController;
use DropSafe\Controller\ShopController;
use DropSafe\Core\ClientIp;
use DropSafe\Core\Response;

// PHP's built-in server: let it serve real files itself.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require __DIR__ . '/../vendor/autoload.php';

header_remove('X-Powered-By');
try {
    $app = new App(dirname(__DIR__));
} catch (\Throwable $e) {
    error_log($e->getMessage()); // the message only: a stack trace would include the database password
    http_response_code(503);
    header('Retry-After: 120');
    exit('The shop is closed for a few minutes. Please try again soon.');
}
$https = str_starts_with($app->url, 'https://');
$method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

$routes = [
    'GET /' => [ShopController::class, 'home'],
    'GET /bags' => [ShopController::class, 'bags'],
    'GET /bags/{slug}' => [ShopController::class, 'bags'],
    'GET /p/{slug}' => [ShopController::class, 'product'],
    'GET /product.php' => [ShopController::class, 'legacy'],
    'POST /cart/add' => [CheckoutController::class, 'add'],
    'POST /cart/update' => [CheckoutController::class, 'update'],
    'GET /checkout' => [CheckoutController::class, 'show'],
    'POST /checkout' => [CheckoutController::class, 'place'],
    'POST /checkout/quote' => [CheckoutController::class, 'quoteJson'],
    'POST /checkout/pincode' => [CheckoutController::class, 'pincode'],
    'POST /pay/callback' => [CheckoutController::class, 'callback'],
    'GET /pay/{slug}' => [CheckoutController::class, 'pay'],
    'GET /pay/{slug}/status' => [CheckoutController::class, 'status'],
    'GET /thank-you/{slug}' => [CheckoutController::class, 'thanks'],
    'POST /tracked' => [CheckoutController::class, 'tracked'],
    'POST /simulate' => [HookController::class, 'simulate'],
    'GET /link/{slug}' => [HookController::class, 'link'],
    'POST /link/{slug}' => [HookController::class, 'link'],
    'GET /track' => [CareController::class, 'find'],
    'POST /track' => [CareController::class, 'find'],
    'GET /track/{slug}' => [CareController::class, 'track'],
    'POST /track/{slug}' => [CareController::class, 'track'],
    'GET /return/{slug}' => [CareController::class, 'return'],
    'POST /return/{slug}' => [CareController::class, 'return'],
    'POST /newsletter' => [CareController::class, 'newsletter'],
    'GET /join' => [CareController::class, 'join'],
    'POST /join' => [CareController::class, 'join'],
    'GET /review/{slug}' => [CareController::class, 'review'],
    'POST /review/{slug}' => [CareController::class, 'review'],
    'GET /unsubscribe' => [CareController::class, 'unsubscribe'],
    'POST /unsubscribe' => [CareController::class, 'unsubscribe'],
    'POST /webhooks/razorpay' => [HookController::class, 'razorpay'],
    'POST /webhooks/courier' => [HookController::class, 'courier'],
    'POST /vitals' => [HookController::class, 'vitals'],
    'GET /sitemap.xml' => [SeoController::class, 'sitemap'],
    'GET /robots.txt' => [SeoController::class, 'robots'],
    'GET /feed/google.xml' => [SeoController::class, 'feed'],
    'GET /health' => [SeoController::class, 'health'],
    'GET /admin/login' => [AdminController::class, 'login'],
    'POST /admin/login' => [AdminController::class, 'login'],
    'POST /admin/logout' => [AdminController::class, 'logout'],
    'GET /admin' => [AdminController::class, 'overview'],
    'GET /admin/live' => [AdminController::class, 'live'],
    'GET /admin/export' => [AdminController::class, 'export'],
    'GET /admin/orders' => [AdminController::class, 'orders'],
    'POST /admin/orders' => [AdminController::class, 'act'],
    'GET /admin/orders/{slug}' => [AdminController::class, 'order'],
    'GET /admin/returns' => [AdminReturnsController::class, 'returns'],
    'POST /admin/returns' => [AdminReturnsController::class, 'returns'],
    'GET /admin/products' => [AdminShopController::class, 'products'],
    'GET /admin/products/{slug}' => [AdminShopController::class, 'product'],
    'POST /admin/products/{slug}' => [AdminShopController::class, 'product'],
    'GET /admin/coupons' => [AdminShopController::class, 'coupons'],
    'POST /admin/coupons' => [AdminShopController::class, 'coupons'],
    'GET /admin/reviews' => [AdminShopController::class, 'reviews'],
    'POST /admin/reviews' => [AdminShopController::class, 'reviews'],
    'GET /admin/redirects' => [AdminShopController::class, 'redirects'],
    'POST /admin/redirects' => [AdminShopController::class, 'redirects'],
    'GET /admin/agent' => [AdminOpsController::class, 'agent'],
    'POST /admin/agent' => [AdminOpsController::class, 'agent'],
    'GET /admin/growth' => [AdminOpsController::class, 'growth'],
    'GET /admin/real-data' => [AdminOpsController::class, 'real'],
    'GET /admin/training' => [AdminOpsController::class, 'training'],
    'GET /admin/security' => [AdminOpsController::class, 'security'],
    'POST /admin/security' => [AdminOpsController::class, 'security'],
    'GET /admin/settings' => [AdminOpsController::class, 'settings'],
];

$view = $app->view;
$view->share('baseUrl', $app->url);
$view->share('config', $app->config);
// A first visit to the home page needs no session, so it can come from memory here and from Cloudflare's edge.
$edge = $method === 'GET' && $path === '/' && $_GET === [] && !isset($_COOKIE['__Host-ds']) && !isset($_COOKIE['ds']);
$stateless = $edge || preg_match('#^/(webhooks/|sitemap|robots|feed/|health|vitals|unsubscribe|newsletter)#', $path) === 1;
if (!$stateless) {
    $app->session->start($https);
    $utm = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $key) {
        if (is_string($_GET[$key] ?? null) && $_GET[$key] !== '') {
            $utm[$key] = mb_substr($_GET[$key], 0, 60);
        }
    }
    if ($utm !== []) {
        $app->session->set('utm', $utm);
    }
    $view->share('csrf', $app->session->csrf());
}

try {
    $response = null;
    $ip = ClientIp::from($_SERVER, $app->config->get('TRUST_CLOUDFLARE') === '1');
    if ($method === 'POST' && !$stateless) {
        $token = (string) ($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!$app->session->csrfValid($token)) {
            $response = Response::json(['error' => 'This page was open for too long. Refresh it and try again.'], 419);
        } elseif (!$app->limiter->allow("post:$ip", 90, 60)) {
            $response = Response::json(['error' => 'Too many requests. Please slow down.'], 429);
        }
    }
    if ($edge) {
        $saved = $app->cache->remember('page_home', 30, static function () use ($app): array {
            $body = (new ShopController($app))->home()->body;

            return ['body' => $body, 'script' => $app->view->hashes('script'), 'style' => $app->view->hashes('style')];
        });
        $response = new Response($saved['body']);
    }
    if ($response === null) {
        foreach ($routes as $route => [$class, $action]) {
            [$verb, $pattern] = explode(' ', $route);
            $regex = '#^' . str_replace('\{slug\}', '([a-z0-9-]{1,80})', preg_quote($pattern, '#')) . '$#';
            if ($verb === $method && preg_match($regex, $path, $match) === 1) {
                $response = (new $class($app))->$action(...array_slice($match, 1));
                break;
            }
        }
    }
    $response ??= (new ShopController($app))->notFound();
} catch (\Throwable $e) {
    $ref = bin2hex(random_bytes(4));
    error_log("[$ref] " . $e::class . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    $response = new Response("Something went wrong on our side. Nothing was charged twice. Reference: $ref", 500, [
        'Content-Type' => 'text/plain; charset=utf-8',
    ]);
}

http_response_code($response->status);
foreach ($response->headers as $name => $value) {
    header("$name: $value");
}
$scripts = $saved['script'] ?? $view->hashes('script');
$styles = $saved['style'] ?? $view->hashes('style');
if ($edge) {
    header('Cache-Control: public, max-age=0, s-maxage=60, stale-while-revalidate=300');
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(self "https://api.razorpay.com")');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
$outside = str_starts_with($path, '/admin') ? '' : ' https://checkout.razorpay.com https://www.googletagmanager.com'
    . ' https://connect.facebook.net';
header("Content-Security-Policy: default-src 'self'; script-src 'self' $scripts$outside; style-src 'self' $styles"
    . "; img-src 'self' data: https://www.facebook.com "
    . "https://*.google-analytics.com https://*.googletagmanager.com; frame-src https://api.razorpay.com "
    . "https://checkout.razorpay.com; connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com "
    . "https://*.googletagmanager.com https://lumberjack.razorpay.com https://www.facebook.com; object-src 'none'; "
    . "base-uri 'none'; form-action 'self'; frame-ancestors 'none'" . ($https ? '; upgrade-insecure-requests' : ''));
if ($https) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
echo $response->body;
