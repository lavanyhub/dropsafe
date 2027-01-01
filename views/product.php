<?php
use DropSafe\Core\View;

$left = $free[(int) $variant['id']] ?? 0;
$offer = static fn (array $v): array => [
    '@type' => 'Offer', 'url' => "$baseUrl/p/{$product['slug']}?v={$v['sku']}", 'priceCurrency' => 'INR',
    'price' => number_format($v['price'] / 100, 2, '.', ''), 'sku' => $v['sku'],
    'availability' => 'https://schema.org/' . (($free[(int) $v['id']] ?? 0) > 0 ? 'InStock' : 'OutOfStock'),
];
$schema = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product['name'],
    'description' => $product['description'], 'brand' => ['@type' => 'Brand', 'name' => 'Nomara'],
    'image' => ["$baseUrl/img/{$variant['image']}-1200.webp"], 'offers' => array_map($offer, $product['variants'])];
// Ratings appear only when real buyers have left some. Inventing them breaks Google's rules.
if ($rating['count'] > 0) {
    $schema['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $rating['average'], 'reviewCount' => $rating['count']];
}
$crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Shop', 'item' => "$baseUrl/"],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $product['name'], 'item' => "$baseUrl/p/{$product['slug']}"]]];
?>
<script type="application/ld+json" nonce="<?= View::e($view->nonce) ?>"><?= View::js($schema) ?></script>
<script type="application/ld+json" nonce="<?= View::e($view->nonce) ?>"><?= View::js($crumbs) ?></script>
<article class="wrap grid lg:grid-cols-2 gap-8 lg:gap-14 pt-6 lg:pt-10">
  <div class="card-img self-start"><?= View::picture($variant['image'], "{$product['name']} in {$variant['colour']}", '(min-width: 1024px) 46vw, 92vw', true) ?></div>
  <div>
    <a href="/#bags" class="text-sm underline underline-offset-4 inline-block py-3"><?= View::e($product['category']) ?></a>
    <h1 class="wide text-4xl lg:text-5xl leading-none mt-2"><?= View::e($product['name']) ?></h1>
    <p class="text-2xl font-bold mt-4 tabular-nums"><?= View::inr((int) $variant['price']) ?> <span class="text-sm font-normal text-ink/75">including GST</span></p>
    <p class="mt-4 max-w-prose"><?= View::e($product['description']) ?></p>
    <div class="flex flex-wrap gap-2 mt-6" aria-label="Colour">
      <?php foreach ($product['variants'] as $v) : $n = $free[(int) $v['id']] ?? 0; ?>
      <a class="swatch <?= $v['sku'] === $variant['sku'] ? 'on' : '' ?>" href="?v=<?= View::e($v['sku']) ?>" <?= $v['sku'] === $variant['sku'] ? 'aria-current="true"' : '' ?>><span class="dot dot-<?= View::e(strtolower($v['colour'])) ?>"></span><?= View::e($v['colour']) ?><?= $n === 0 ? ', sold out' : '' ?></a>
      <?php endforeach ?>
    </div>
    <div class="mt-6">
      <?php if ($left === 0) : ?><p class="font-bold">Sold out in <?= View::e($variant['colour']) ?>. Other colours may still be available.</p>
      <?php elseif ($left <= 10) : ?>
      <p class="font-bold"><?= $left ?> left</p>
      <p class="ticks" aria-hidden="true"><?= str_repeat('<i></i>', $left) ?></p>
      <?php else : ?><p class="font-bold">In stock</p><?php endif ?>
      <?php if ($arm === 'B') : ?><p class="mt-1">Order today and it leaves our warehouse within 2 working days.</p><?php endif ?>
    </div>
    <form data-add class="mt-6 flex gap-3">
      <input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="variant" value="<?= (int) $variant['id'] ?>">
      <label class="sr-only" for="qty">Quantity</label>
      <select id="qty" name="qty" class="field w-20"><?php for ($i = 1; $i <= max(1, min(5, $left)); $i++) : ?><option><?= $i ?></option><?php endfor ?></select>
      <button class="btn flex-1" <?= $left === 0 ? 'disabled' : '' ?>>Add to bag</button>
    </form>
    <p class="mt-4 text-sm"><?= $variant['price'] >= 149900 ? 'Free shipping on this bag.' : 'Free shipping when your bag reaches ₹1,499. Otherwise ₹79.' ?> Cash on delivery available. Pay online with PREPAID5 for 5% off.</p>
    <dl class="specs mt-8"><?php foreach ($product['specs'] as $k => $value) : ?><div><dt><?= View::e($k) ?></dt><dd><?= View::e($value) ?></dd></div><?php endforeach ?></dl>
  </div>
</article>
