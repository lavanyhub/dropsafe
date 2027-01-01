<?php use DropSafe\Core\View; ?><!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= View::e($title) ?></title>
<?php if (isset($description)) : ?><meta name="description" content="<?= View::e($description) ?>"><?php endif ?>
<?php if (isset($canonical)) : ?><link rel="canonical" href="<?= View::e($baseUrl . $canonical) ?>"><?php endif ?>
<?php if (!empty($noindex)) : ?><meta name="robots" content="noindex"><?php endif ?>
<meta property="og:title" content="<?= View::e($title) ?>">
<meta name="theme-color" content="#11131A">
<link rel="icon" href="/assets/icon.svg" type="image/svg+xml">
<link rel="preload" href="/assets/archivo.woff2" as="font" type="font/woff2" crossorigin>
<style nonce="<?= View::e($view->nonce) ?>"><?= file_get_contents(dirname(__DIR__) . '/public/assets/app.css') ?></style>
<script nonce="<?= View::e($view->nonce) ?>">
window.dataLayer = window.dataLayer || [];
<?php if (!empty($event)) : ?>dataLayer.push({ecommerce: null}); dataLayer.push(<?= View::js($event) ?>);<?php endif ?>
</script>
<?php if ($gtm !== '') : ?><script defer nonce="<?= View::e($view->nonce) ?>" src="https://www.googletagmanager.com/gtm.js?id=<?= View::e($gtm) ?>"></script><?php endif ?>
<script type="application/ld+json" nonce="<?= View::e($view->nonce) ?>"><?= View::js([
    '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => 'Nomara', 'url' => $baseUrl,
    'logo' => "$baseUrl/assets/icon.svg",
]) ?></script>
</head>
<body class="bg-mist text-ink font-body antialiased">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-ink focus:text-white focus:p-3">Skip to content</a>
<header class="bg-ink text-white">
  <div class="wrap flex items-center justify-between h-16">
    <a href="/" class="wide text-xl leading-none py-3">nomara</a>
    <nav class="flex items-center gap-6 text-sm">
      <a href="/#bags" class="py-3 hover:text-signal">Shop</a>
      <a href="/checkout" class="py-3 hover:text-signal">Bag <span data-count class="tabular-nums"><?= (int) ($cartCount ?? 0) ?></span></a>
    </nav>
  </div>
</header>
<main id="main"><?= $content ?></main>
<footer class="bg-ink text-white mt-24">
  <div class="wrap py-10 flex flex-wrap gap-6 justify-between text-sm">
    <p>Free shipping on orders of ₹1,499 and above. 7-day returns.</p>
    <p class="text-white/70">Nomara is a fictional brand. This is a portfolio project by Lavany Sharma.</p>
  </div>
</footer>
<div data-toast role="status" class="toast"></div>
<script src="/assets/app.js" defer></script>
</body>
</html>
