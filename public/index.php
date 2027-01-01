<?php

declare(strict_types=1);

use DropSafe\App;
use DropSafe\Controller\AdminController;
use DropSafe\Controller\CheckoutController;
use DropSafe\Controller\HookController;
use DropSafe\Controller\SeoController;
use DropSafe\Controller\ShopController;
use DropSafe\Core\Response;

// PHP's built-in server: let it serve real files itself.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

require __DIR__ . '/../vendor/autoload.php';

$app = new App(dirname(__DIR__));
$https = str_starts_with($app->url, 'https://');
$method = $_SERVER['REQUEST_METHOD'] === 'HEAD' ? 'GET' : $_SERVER['REQUEST_METHOD'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

$routes = [
    'GET /' => [ShopController::class, 'home'],
    'GET /p/{slug}' => [ShopController::class, 'product'],
    'GET /product.php' => [ShopController::class, 'legacy'],
    'POST /cart/add' => [CheckoutController::class, 'add'],
    'POST /cart/update' => [CheckoutController::class, 'update'],
    'GET /checkout' => [CheckoutController::class, 'show'],
    'POST /checkout' => [CheckoutController::class, 'place'],
    'POST /checkout/quote' => [CheckoutController::class, 'quoteJson'],
    'GET /pay/{slug}' => [CheckoutController::class, 'pay'],
    'POST /pay/callback' => [CheckoutController::class, 'callback'],
    'GET /thank-you/{slug}' => [CheckoutController::class, 'thanks'],
    'POST /simulate' => [HookController::class, 'simulate'],
    'POST /webhooks/razorpay' => [HookController::class, 'razorpay'],
    'POST /webhooks/courier' => [HookController::class, 'courier'],
    'GET /sitemap.xml' => [SeoController::class, 'sitemap'],
    'GET /robots.txt' => [SeoController::class, 'robots'],
    'GET /feed/google.xml' => [SeoController::class, 'feed'],
    'GET /health' => [SeoController::class, 'health'],
    'GET /admin' => [AdminController::class, 'dashboard'],
    'GET /admin/login' => [AdminController::class, 'login'],
    'POST /admin/login' => [AdminController::class, 'login'],
    'POST /admin/logout' => [AdminController::class, 'logout'],
    'POST /admin/action' => [AdminController::class, 'action'],
    'GET /admin/orders.csv' => [AdminController::class, 'export'],
];

$stateless = preg_match('#^/(webhooks/|sitemap|robots|feed/|health)#', $path) === 1;
if (!$stateless) {
    $app->session->start($https);
    $utm = array_filter(array_map(
        static fn (string $k): ?string => is_string($_GET[$k] ?? null) ? mb_substr($_GET[$k], 0, 60) : null,
        ['utm_source' => 'utm_source', 'utm_medium' => 'utm_medium', 'utm_campaign' => 'utm_campaign']
    ));
    if ($utm !== []) {
        $app->session->set('utm', $utm);
    }
    $app->view->share('csrf', $app->session->csrf());
    $app->view->share('cartCount', array_sum($app->session->get('cart', [])));
}
$app->view->share('baseUrl', $app->url);
$app->view->share('gtm', $app->config->get('GTM_ID'));
$app->view->share('pixel', $app->config->get('META_PIXEL_ID'));

try {
    $response = null;
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($method === 'POST' && !$stateless) {
        $token = (string) ($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!$app->session->csrfValid($token)) {
            $response = Response::json(['error' => 'Your session expired. Refresh the page and try again.'], 419);
        } elseif (!$app->limiter->allow("post:$ip", 60, 60)) {
            $response = Response::json(['error' => 'Too many requests. Please slow down.'], 429);
        }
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
    error_log((string) $e);
    $response = new Response('Something went wrong on our side. Nothing has been charged twice.', 500);
}

http_response_code($response->status);
foreach ($response->headers as $name => $value) {
    header("$name: $value");
}
$nonce = $app->view->nonce;
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-$nonce' https://checkout.razorpay.com "
    . "https://www.googletagmanager.com https://connect.facebook.net; style-src 'self' 'nonce-$nonce'; "
    . "img-src 'self' data: https://www.facebook.com https://*.google-analytics.com; frame-src https://api.razorpay.com "
    . "https://checkout.razorpay.com; connect-src 'self' https://*.google-analytics.com https://lumberjack.razorpay.com "
    . "https://www.facebook.com; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
if ($https) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
header_remove('X-Powered-By');
echo $response->body;
