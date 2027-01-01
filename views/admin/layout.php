<?php use DropSafe\Core\View;

$asset = static fn (string $f): string => "/assets/$f?v=" . substr(md5_file(dirname(__DIR__, 2) . "/public/assets/$f"), 0, 8);
$menu = ['overview' => ['Overview', '/admin'], 'orders' => ['Orders', '/admin/orders'], 'returns' => ['Returns', '/admin/returns'], 'products' => ['Products', '/admin/products'], 'coupons' => ['Discounts', '/admin/coupons'], 'reviews' => ['Reviews', '/admin/reviews'], 'agent' => ['Agent', '/admin/agent'], 'real' => ['Real data', '/admin/real-data'], 'training' => ['Training', '/admin/training'], 'growth' => ['Tests and tracking', '/admin/growth'], 'redirects' => ['Redirects', '/admin/redirects'], 'settings' => ['Connections', '/admin/settings'], 'security' => ['Security', '/admin/security']]; ?><!DOCTYPE html>
<html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="color-scheme" content="light">
<title><?= View::e($title) ?></title><link rel="icon" href="/assets/icon.svg" type="image/svg+xml"><link rel="preload" href="/assets/archivo.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $asset('admin.css') ?>"></head>
<body<?= in_array($section, ['overview', 'real', 'training'], true) ? ' class="day"' : '' ?>><a class="skip" href="#main">Skip to content</a>
<aside class="side"><a class="logo" href="/admin">nomara</a><button class="menu" data-menu aria-expanded="false" aria-controls="nav">Menu</button>
<nav id="nav"><?php foreach ($menu as $key => [$label, $href]) : ?><a href="<?= $href ?>" <?= $key === $section ? 'aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach ?>
<a class="out" href="/" target="_blank" rel="noopener">View the shop</a>
<form method="post" action="/admin/logout"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><button>Sign out</button></form></nav></aside>
<main id="main"><?php if ($flash !== '') : ?><p class="flash" role="status"><?= View::e($flash) ?></p><?php endif ?><?= $content ?></main>
<script src="<?= $asset('admin.js') ?>" defer></script></body></html>
