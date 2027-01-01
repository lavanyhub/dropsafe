<?php use DropSafe\Core\View;

$css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/app.css');
$v = static fn (string $f): string => "/assets/$f?v=" . substr(md5_file(dirname(__DIR__) . "/public/assets/$f"), 0, 8);
$boot = 'document.documentElement.classList.add("js");window.dataLayer=window.dataLayer||[];'; ?><!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= View::e($title) ?></title>
<?php if (isset($description)) : ?><meta name="description" content="<?= View::e($description) ?>"><?php endif ?>
<?php if (isset($canonical)) : ?><link rel="canonical" href="<?= View::e($baseUrl . $canonical) ?>"><?php endif ?>
<?php if (!empty($noindex) || $config->get('APP_ENV') === 'staging') : ?><meta name="robots" content="noindex"><?php endif ?>
<?php if ($config->has('GOOGLE_SITE_VERIFICATION')) : ?><meta name="google-site-verification" content="<?= View::e($config->get('GOOGLE_SITE_VERIFICATION')) ?>"><?php endif ?>
<meta property="og:title" content="<?= View::e($title) ?>">
<meta property="og:image" content="<?= View::e($baseUrl) ?>/img/ridge-24-cobalt-1200.webp">
<meta name="theme-color" content="#151A3B">
<link rel="icon" href="/assets/icon.svg" type="image/svg+xml">
<?php if (($pageName ?? '') === 'home') : ?><link rel="preload" as="image" type="image/avif" media="(min-aspect-ratio: 4/5)" imagesrcset="/img/scene/platform-1200.avif 1200w, /img/scene/platform-1920.avif 1920w" imagesizes="100vw" fetchpriority="high"><link rel="preload" as="image" type="image/avif" media="(max-aspect-ratio: 4/5)" imagesrcset="/img/scene/platform-tall-640.avif 640w, /img/scene/platform-tall-960.avif 960w" imagesizes="100vw" fetchpriority="high"><?php endif ?>
<link rel="preload" href="/assets/archivo.woff2" as="font" type="font/woff2" crossorigin>
<?= $view->inline('style', $css) ?>
<?= $view->inline('script', $boot . (!empty($event) ? 'dataLayer.push({ecommerce:null});dataLayer.push(' . View::js($event) . ');' : '')) ?>
<script type="application/ld+json"><?= View::js([
    '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Nomara', 'url' => $baseUrl,
    'logo' => "$baseUrl/assets/icon.svg",
]) ?></script>
</head>
<body class="page-<?= View::e($pageName ?? 'other') ?> bg-mist text-ink font-body antialiased" data-page="<?= View::e($pageName ?? 'other') ?>" data-gtm="<?= View::e($config->get('GTM_ID')) ?>" data-pixel="<?= View::e($config->get('META_PIXEL_ID')) ?>">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-ink focus:text-white focus:p-3">Skip to content</a>
<?php if ($config->get('APP_ENV') === 'demo') : ?><p class="bg-white text-center text-sm px-4 py-2">Demo shop. Payments are pretend, orders and reviews are sample data, and no email is sent, so please do not enter real details.</p><?php endif ?>
<header class="top bg-ink text-white">
  <div class="wrap flex items-center justify-between h-16">
    <a href="/" class="wide text-xl leading-none py-3">nomara</a>
    <nav class="flex items-center gap-5 sm:gap-7 text-sm">
      <a href="/bags" class="link">Shop</a>
      <a href="/track" class="link">Track order</a>
      <a href="/checkout" class="link">Bag <span data-count class="tabular-nums">0</span></a>
    </nav>
  </div>
</header>
<main id="main"><?= $content ?></main>
<footer class="bg-ink text-white mt-28">
  <div class="wrap py-12 grid gap-8 sm:grid-cols-2 text-sm">
    <div><p class="wide text-2xl">nomara</p><p class="mt-3 text-white/75 max-w-sm">A fictional brand. This shop is a portfolio project by Lavany Sharma, and no real order is taken.</p>
    <form method="post" action="/newsletter" data-news class="mt-6 max-w-sm"><label class="font-bold" for="news">Restock news by email</label><div class="flex mt-2"><input id="news" class="field text-ink" type="email" name="email" autocomplete="email" required><button class="btn bg-cobalt shrink-0 px-5 hover:bg-white hover:text-ink">Sign up</button></div><p role="status" data-news-out class="mt-2 min-h-[1.5rem]"></p></form></div>
    <ul class="sm:justify-self-end grid gap-1"><li>Free shipping on orders of ₹1,499 and above</li><li>7-day returns</li><li><a class="link" href="/track">Track your order</a></li><li><button class="link" data-consent-open>Privacy choices</button></li></ul>
  </div>
</footer>
<dialog data-mini class="mini" aria-labelledby="mini-title"><div class="sheet-head"><h2 id="mini-title" class="wide text-2xl">In your bag</h2><button type="button" data-mini-close aria-label="Close">✕</button></div><div data-mini-body></div>
<a class="btn w-full mt-6" href="/checkout">Check out</a><button type="button" class="btn btn-line w-full mt-3" data-mini-close>Keep looking</button></dialog>
<div data-toast role="status" class="toast"></div>
<section data-consent class="consent" aria-label="Privacy choice" hidden><p>May we use Google and Meta to see which ads work? The shop works the same either way.</p><div class="flex gap-3"><button class="btn btn-line" data-say="no">No thanks</button><button class="btn btn-line" data-say="yes">Yes, that is fine</button></div></section>
<script src="<?= $v('app.js') ?>" defer></script>
</body>
</html>
