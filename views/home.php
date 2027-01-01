<?php use DropSafe\Core\View;

$pageName = 'home';
$story = [
    ['One zip, all the way round', 'The front opens flat like a suitcase, so nothing lives at the bottom.'],
    ['A pocket on each side', 'A one-litre bottle stands up straight in either one.'],
    ['Straps that share the load', 'Wide webbing, curved to sit away from your neck.'],
    ['Room for the big laptop', 'A padded sleeve holds 15.6 inches and keeps it off the floor.'],
]; ?>
<section class="bg-signal overflow-hidden">
  <div class="wrap grid md:grid-cols-2 items-end gap-4 pt-10 md:pt-0">
    <div class="md:pb-24 md:pt-24">
      <h1 class="wide text-5xl lg:text-7xl leading-[.92]">In stock means in stock.</h1>
      <p class="mt-6 text-lg max-w-sm">Travel bags with a live count on every colour. When the last one is claimed, it is yours and nobody else's.</p>
      <a href="#bags" class="btn mt-8">See the bags</a>
    </div>
    <div class="hero-img"><img src="/img/hero-800.webp" srcset="/img/hero-400.webp 400w, /img/hero-800.webp 800w" sizes="(min-width: 768px) 46vw, 88vw" width="800" height="1000" fetchpriority="high" alt="Cobalt blue Ridge 24 backpack with an orange zip pull"></div>
  </div>
</section>
<section class="story" data-story aria-label="Ridge 24 from every side">
  <div class="stage">
    <p class="ghost wide" data-ghost aria-hidden="true">Ridge 24</p>
    <canvas data-spin width="570" height="760" role="img" aria-label="The Ridge 24 backpack turning as you scroll"></canvas>
    <ol class="notes"><?php foreach ($story as $i => [$h, $p]) : ?><li data-note="<?= $i ?>"><h2 class="wide"><?= $h ?></h2><p><?= $p ?></p></li><?php endforeach ?></ol>
    <a class="btn story-cta" href="/p/ridge-24">Ridge 24, <?= View::inr((int) ($products[0]['variants'][0]['price'] ?? 0)) ?></a>
  </div>
</section>
<section id="bags" class="wrap pt-20 scroll-mt-4">
  <h2 class="wide text-3xl md:text-4xl rise">Four bags. No filler.</h2>
  <ul class="grid sm:grid-cols-2 gap-x-6 gap-y-14 mt-10">
  <?php foreach ($products as $p) : $v = $p['variants'][0]; $left = (int) ($stock[$p['id']] ?? 0); ?>
    <li class="rise"><a href="/p/<?= View::e($p['slug']) ?>" class="group block">
      <div class="card-img"><?= View::picture($v['image'], "{$p['name']} in {$v['colour']}", '(min-width: 640px) 46vw, 92vw') ?></div>
      <div class="flex justify-between gap-4 mt-4">
        <div><h3 class="font-bold text-lg group-hover:underline underline-offset-4"><?= View::e($p['name']) ?></h3>
        <p class="text-ink/75"><?= View::e(ucfirst($p['tagline'])) ?></p></div>
        <p class="font-bold text-lg tabular-nums"><?= View::inr((int) $v['price']) ?></p>
      </div>
      <p class="flex items-center gap-2 mt-3 text-sm"><?php foreach ($p['variants'] as $c) : ?><svg class="dot" viewBox="0 0 16 16" role="img" aria-label="<?= View::e($c['colour']) ?>"><circle cx="8" cy="8" r="8" fill="<?= View::e($c['hex']) ?>"/></svg><?php endforeach ?><span class="ml-1"><?= $left === 0 ? 'Sold out' : ($left <= 10 ? "Only $left left" : 'In stock') ?></span></p>
    </a></li>
  <?php endforeach ?>
  </ul>
</section>
<section class="wrap pt-28">
  <div class="bg-ink text-white p-8 md:p-14 grid lg:grid-cols-[1.1fr_1fr] gap-10 rise">
    <h2 class="wide text-3xl md:text-4xl">60 people, 5 bags, one second.</h2>
    <p class="text-lg text-white/85">We tested this shop with sixty buyers pressing "Order" at the same moment. Five got a bag. Fifty-five were told the truth straight away. Nobody paid for a bag that did not exist.</p>
  </div>
</section>
