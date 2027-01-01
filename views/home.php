<?php use DropSafe\Core\View; ?>
<section class="bg-signal overflow-hidden">
  <div class="wrap grid md:grid-cols-2 items-end gap-4 pt-10 md:pt-0">
    <div class="md:pb-20 md:pt-24">
      <h1 class="wide text-5xl lg:text-7xl leading-[.92]">In stock means in stock.</h1>
      <p class="mt-6 text-lg max-w-sm">Travel bags with a live count on every colour. When the last one is claimed, it is yours and nobody else's.</p>
      <a href="#bags" class="btn mt-8">See the bags</a>
    </div>
    <div class="hero-img"><img src="/img/hero-800.webp" srcset="/img/hero-400.webp 400w, /img/hero-800.webp 800w" sizes="(min-width: 768px) 46vw, 88vw" width="800" height="1000" fetchpriority="high" alt="Cobalt blue Ridge 24 backpack with an orange zip pull"></div>
  </div>
</section>
<section id="bags" class="wrap pt-16">
  <h2 class="wide text-3xl">Four bags. No filler.</h2>
  <ul class="grid sm:grid-cols-2 gap-x-6 gap-y-12 mt-8">
  <?php foreach ($products as $i => $p) : $v = $p['variants'][0]; ?>
    <li><a href="/p/<?= View::e($p['slug']) ?>" class="group block">
      <div class="card-img"><?= View::picture($v['image'], "{$p['name']} in {$v['colour']}", '(min-width: 640px) 46vw, 92vw') ?></div>
      <div class="flex justify-between gap-4 mt-4">
        <div><h3 class="font-bold text-lg group-hover:underline underline-offset-4"><?= View::e($p['name']) ?></h3>
        <p class="text-ink/75"><?= View::e(ucfirst($p['tagline'])) ?></p></div>
        <p class="font-bold text-lg tabular-nums"><?= View::inr((int) $v['price']) ?></p>
      </div>
      <p class="flex gap-2 mt-3"><?php foreach ($p['variants'] as $c) : ?><span class="dot dot-<?= View::e(strtolower($c['colour'])) ?>" title="<?= View::e($c['colour']) ?>"></span><?php endforeach ?></p>
    </a></li>
  <?php endforeach ?>
  </ul>
</section>
