<?php use DropSafe\Core\View; ?>
<a href="/p/<?= View::e($p['slug']) ?>?v=<?= View::e($v['sku']) ?>" class="group block">
  <div class="card-img"><?= View::picture($v['image'], "{$p['name']} in {$v['colour']}", $sizes, $first) ?></div>
  <div class="flex justify-between gap-4 mt-4">
    <div><<?= $level ?> class="font-bold text-lg group-hover:underline underline-offset-4"><?= View::e($p['name']) ?></<?= $level ?>>
    <p class="text-ink/75"><?= View::e(ucfirst($p['tagline'])) ?></p></div>
    <p class="font-bold text-lg tabular-nums"><?= View::inr((int) $v['price']) ?></p>
  </div>
  <p class="flex items-center gap-2 mt-3 text-sm"><?php foreach ($p['variants'] as $c) : ?><svg class="dot" viewBox="0 0 16 16" role="img" aria-label="<?= View::e($c['colour']) ?>"><circle cx="8" cy="8" r="8" fill="<?= View::e($c['hex']) ?>"/></svg><?php endforeach ?><span class="ml-1"><?= $left === 0 ? 'Sold out' : ($left <= 10 ? "Only $left left" : 'In stock') ?></span></p>
</a>
