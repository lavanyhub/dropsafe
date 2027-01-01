<?php
use DropSafe\Core\View;

$pageName = 'product';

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
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Shop', 'item' => "$baseUrl/bags"],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $product['category'], 'item' => $baseUrl . ($shelf = '/bags/' . \DropSafe\Service\Catalogue::slug($product['category']))],
    ['@type' => 'ListItem', 'position' => 3, 'name' => $product['name'], 'item' => "$baseUrl/p/{$product['slug']}"]]];
$tone = strtolower(substr(strrchr($variant['sku'], '-'), 1));
$scene = ['ridge-24' => ['platform', 'left', 'Made for the 5:40 am train.'], 'haul-38' => ['hill', 'right', 'Made for the last bend before the view.'], 'loop-6' => ['street', 'left', 'Made for the walk home in the rain.'], 'nest-tech' => ['berth', 'right', 'Made for the upper berth, in the dark.']][$product['slug']] ?? null;
?>
<script type="application/ld+json"><?= View::js($schema) ?></script>
<script type="application/ld+json"><?= View::js($crumbs) ?></script>
<div class="wash tone-<?= View::e($tone) ?>"><article class="wrap grid lg:grid-cols-2 gap-8 lg:gap-14 pt-4 lg:pt-10">
<?php
$root = dirname(__DIR__) . '/public/img/';
$shots = array_filter([$variant['image'], "{$variant['image']}-front", "{$variant['image']}-side", "{$variant['image']}-back"],
    static fn (string $n): bool => is_file("$root$n-800.webp"));
?>
  <div class="self-start lg:sticky lg:top-6">
    <div class="gallery" data-gallery tabindex="0" aria-label="Pictures, scroll sideways"><?php foreach (array_values($shots) as $i => $shot) : ?><div class="card-img"><?= View::picture($shot, "{$product['name']} in {$variant['colour']}" . ($i ? ", view " . ($i + 1) : ''), '(min-width: 1024px) 46vw, 92vw', $i === 0) ?></div><?php endforeach ?></div>
    <?php if (count($shots) > 1) : ?><div class="pips" data-pips><?php foreach (array_values($shots) as $i => $_) : ?><button aria-label="Picture <?= $i + 1 ?>" <?= $i === 0 ? 'aria-current="true"' : '' ?>></button><?php endforeach ?></div><?php endif ?>
  </div>
  <div>
    <a href="<?= View::e($shelf) ?>" class="text-sm underline underline-offset-4 inline-block py-3"><?= View::e($product['category']) ?></a>
    <h1 class="wide text-4xl lg:text-5xl leading-none mt-1"><?= View::e($product['name']) ?></h1>
    <?php if ($rating['count'] > 0) : ?><p class="mt-3"><a href="#reviews" class="underline underline-offset-4"><?= number_format($rating['average'], 1) ?> out of 5 from <?= $rating['count'] ?> <?= $rating['count'] === 1 ? 'buyer' : 'buyers' ?></a></p><?php endif ?>
    <p class="text-2xl font-bold mt-4 tabular-nums"><?= View::inr((int) $variant['price']) ?> <span class="text-sm font-normal text-ink/75">including GST</span></p>
    <p class="mt-4 max-w-prose"><?= View::e($product['description']) ?></p>
    <div class="flex flex-wrap gap-2 mt-6" aria-label="Colour">
      <?php foreach ($product['variants'] as $v) : $n = $free[(int) $v['id']] ?? 0; ?>
      <a class="swatch <?= $v['sku'] === $variant['sku'] ? 'on' : '' ?>" href="?v=<?= View::e($v['sku']) ?>" <?= $v['sku'] === $variant['sku'] ? 'aria-current="true"' : '' ?>><svg class="dot" viewBox="0 0 16 16" aria-hidden="true"><circle cx="8" cy="8" r="8" fill="<?= View::e($v['hex']) ?>"/></svg><?= View::e($v['colour']) ?><?= $n === 0 ? ', sold out' : '' ?></a>
      <?php endforeach ?>
    </div>
    <div class="mt-6">
      <?php if ($left <= 0) : ?><p class="font-bold">Sold out in <?= View::e($variant['colour']) ?>. Other colours may still be available.</p>
      <?php elseif ($left <= 10) : ?><p class="font-bold"><?= $left ?> left</p><p class="ticks" aria-hidden="true"><?= str_repeat('<i></i>', $left) ?></p>
      <?php else : ?><p class="font-bold">In stock</p><?php endif ?>
      <?php if ($arm === 'B') : ?><p class="mt-1">Order today and it leaves our warehouse within 2 working days.</p><?php endif ?>
    </div>
    <form data-add class="mt-6 flex gap-3">
      <input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="variant" value="<?= (int) $variant['id'] ?>">
      <label class="sr-only" for="qty">Quantity</label>
      <select id="qty" name="qty" class="field w-20"><?php for ($i = 1; $i <= max(1, min(5, $left)); $i++) : ?><option><?= $i ?></option><?php endfor ?></select>
      <button class="btn flex-1" <?= $left <= 0 ? 'disabled' : '' ?>>Add to bag</button>
    </form>
    <form data-pin class="mt-4 flex gap-3 items-end">
      <label class="grid gap-1 text-sm font-bold flex-1">Check delivery to your PIN code<input class="field font-normal" name="pincode" inputmode="numeric" maxlength="6" autocomplete="postal-code"></label>
      <button class="btn btn-line">Check</button>
    </form>
    <p data-pin-out role="status" class="mt-2 min-h-[1.5rem]"></p>
    <ul class="promises"><li><b>7 days to change your mind.</b> A courier collects it from your door.</li><li><b>Pay your way.</b> UPI, card, netbanking, or cash at the door.</li><li><b>The count is real.</b> It drops the moment someone else buys.</li></ul>
    <p class="mt-4 text-sm"><?= $variant['price'] >= 149900 ? 'Free shipping on this bag.' : 'Free shipping when your bag reaches ₹1,499. Otherwise ₹79.' ?> Pay online with PREPAID5 for 5% off.</p>
    <dl class="specs mt-8"><?php foreach ($product['specs'] as $k => $value) : ?><div><dt><?= View::e($k) ?></dt><dd><?= View::e($value) ?></dd></div><?php endforeach ?></dl>
  </div>
</article></div>
<?php if ($scene !== null) : ?><section class="scene one side-<?= $scene[1] ?> at-<?= $scene[0] ?>"><?= View::scene($scene[0], '') ?><div class="scene-in wrap"><div class="scene-text"><h2 class="wide"><?= $scene[2] ?></h2></div></div></section><?php endif ?>
<?php if ($reviews !== []) : ?>
<section id="reviews" class="wrap pt-24 scroll-mt-4"><h2 class="wide text-3xl">What buyers say</h2>
<ul class="grid md:grid-cols-2 gap-6 mt-8"><?php foreach ($reviews as $r) : ?><li class="bg-white p-6 rounded-3xl"><p class="stars" role="img" aria-label="<?= (int) $r['rating'] ?> out of 5"><?= str_repeat('<i></i>', (int) $r['rating']) . str_repeat('<b></b>', 5 - (int) $r['rating']) ?></p><p class="mt-3"><?= View::e($r['body']) ?></p><p class="mt-3 text-sm"><?= View::e($r['name']) ?>, verified buyer</p></li><?php endforeach ?></ul></section>
<?php endif ?>
<?php if ($left > 0) : ?><div class="buybar" data-buybar aria-hidden="true"><p class="font-bold"><?= View::e($product['name']) ?> <span class="tabular-nums"><?= View::inr((int) $variant['price']) ?></span></p><button class="btn" data-buy tabindex="-1">Add to bag</button></div><?php endif ?>
