<?php use DropSafe\Core\View;

$pageName = 'home';
$by = array_column($products, null, 'slug');
$facts = static function (string $slug) use ($by, $stock): string {
    $p = $by[$slug] ?? null;
    if ($p === null) {
        return '';
    }
    $left = (int) ($stock[$p['id']] ?? 0);

    return '<p class="scene-buy"><a class="btn btn-light" href="/p/' . View::e($slug) . '">' . View::e($p['name']) . ', ' . View::inr((int) $p['variants'][0]['price']) . '</a><span>'
        . ($left === 0 ? 'Sold out today' : "$left in stock right now") . '</span></p>';
};
$star = static fn (array $p): array => array_values(array_filter($p['variants'], static fn (array $v): bool => in_array($v['colour'], ['Marigold', 'Rani pink'], true)))[0] ?? $p['variants'][0];
$trip = [
    ['hill', 'haul-38', 'right', '6:10&nbsp;pm.<br>You made the sunset.', 'Three days of clothes on one shoulder. The base is reinforced, so put it down anywhere.', 'Marigold duffel on a stone wall above a hill valley at sunset'],
    ['street', 'loop-6', 'left', '9:45&nbsp;pm.<br>It rains. You keep walking.', 'Phone, passport and power bank sit flat against you, behind two zips.', 'Rani pink sling on a wet kerb with city lights behind it'],
    ['berth', 'nest-tech', 'right', '11:40&nbsp;pm.<br>Charger, found.', 'It opens flat, so you find the cable without waking the whole coach.', 'Cobalt tech organiser on a train table at night, beside a glass of chai'],
];
$story = [
    ['One zip, all the way round', 'The front opens flat like a suitcase, so nothing lives at the bottom.'],
    ['A pocket on each side', 'A one-litre bottle stands up straight in either one.'],
    ['Straps that share the load', 'Wide webbing, curved to sit away from your neck.'],
    ['Room for the big laptop', 'A padded sleeve holds 15.6 inches and keeps it off the floor.'],
]; ?>
<div class="trip" data-trip-scroll><p class="clock wide" data-clock aria-hidden="true">5:40 am</p><section class="scene dawn">
  <?= View::scene('platform', 'Cobalt blue Ridge 24 backpack on a wet railway platform at dawn, with a train coming in', true) ?>
  <div class="scene-in wrap"><div class="scene-text">
    <h1 class="wide">5:40&nbsp;am.<br>You are already gone.</h1>
    <p>The Ridge 24 opens flat like a suitcase, so you packed it in one go last night.</p>
    <?= $facts('ridge-24') ?></div></div>
</section>
<?php foreach ($trip as [$image, $slug, $side, $heading, $text, $alt]) : ?>
<section class="scene after side-<?= $side ?> at-<?= $image ?>">
  <?= View::scene($image, $alt) ?>
  <div class="scene-in wrap"><div class="scene-text"><h2 class="wide"><?= $heading ?></h2><p><?= $text ?></p><?= $facts($slug) ?></div></div>
</section>
<?php endforeach ?></div>
<section class="story" data-story aria-label="Ridge 24 from every side">
  <div class="stage">
    <p class="ghost wide" data-ghost aria-hidden="true">Ridge 24</p>
    <canvas data-spin width="570" height="760" role="img" aria-label="The Ridge 24 backpack turning as you scroll"></canvas>
    <ol class="notes"><?php foreach ($story as $i => [$h, $p]) : ?><li data-note="<?= $i ?>"><h2 class="wide"><?= $h ?></h2><p><?= $p ?></p></li><?php endforeach ?></ol>
    <a class="btn story-cta" href="/p/ridge-24">Ridge 24, <?= View::inr((int) ($by['ridge-24']['variants'][0]['price'] ?? 0)) ?></a>
  </div>
</section>
<section class="packer" data-packer>
  <div class="wrap">
    <div class="pack-say"><h2 class="wide text-3xl md:text-5xl">Pack it here first</h2><p class="mt-4 text-lg max-w-md">Tap what you are taking. We will tell you which bag it fits, even if it is the cheaper one.</p>
      <div class="flex flex-wrap gap-2 mt-6" role="group" aria-label="Start from a trip"><button type="button" class="swatch" data-trip="day">A day at work</button><button type="button" class="swatch" data-trip="night">One night away</button><button type="button" class="swatch" data-trip="long">Three days</button></div>
      <div class="chips" data-chips></div></div>
    <div class="pack-bag"><div class="shell"><div class="stack" data-stack></div></div></div>
    <div class="pack-out" role="status"><p class="wide text-6xl tabular-nums"><span data-litres>0</span> L</p><p class="text-lg" data-verdict>Pick a trip to start.</p><a class="btn mt-5" data-pick href="/bags">See the bags</a><p class="text-sm mt-4 text-ink/75">These volumes are rough estimates.</p></div>
  </div>
</section>
<section id="bags" class="wrap pt-24 scroll-mt-4">
  <h2 class="wide text-3xl md:text-5xl">Four bags. No filler.</h2>
  <ul class="grid sm:grid-cols-2 gap-x-6 gap-y-14 mt-10">
  <?php foreach ($products as $p) : $left = (int) ($stock[$p['id']] ?? 0); ?>
    <li><?= $view->partial('card', ['p' => $p, 'v' => $star($p), 'left' => $left, 'first' => false, 'sizes' => '(min-width: 640px) 46vw, 92vw', 'level' => 'h3']) ?></li>
  <?php endforeach ?>
  </ul>
  <a class="btn btn-line mt-12" href="/bags">Search and filter</a>
</section>
<?php if ($reviews !== []) : $pick = array_slice($reviews, 0, 1)[0];
$rest = array_slice(array_values(array_filter($reviews, static fn (array $r): bool => $r['body'] !== $pick['body'])), 0, 2); ?>
<section class="said"><div class="wrap">
  <figure class="said-big"><div class="card-img"><?= View::picture($pick['image'], "The {$pick['product']} that {$pick['name']} bought", '(min-width: 768px) 30vw, 92vw') ?></div><div><blockquote class="wide">“<?= View::e($pick['body']) ?>”</blockquote><figcaption class="mt-5"><?= View::e($pick['name']) ?>, bought the <a class="underline underline-offset-4" href="/p/<?= View::e($pick['slug']) ?>"><?= View::e($pick['product']) ?></a></figcaption></div></figure>
  <?php if ($rest !== []) : ?><ul class="said-rest"><?php foreach ($rest as $r) : ?><li><p class="stars" role="img" aria-label="<?= (int) $r['rating'] ?> out of 5"><?= str_repeat('<i></i>', (int) $r['rating']) . str_repeat('<b></b>', 5 - (int) $r['rating']) ?></p><p class="mt-3 text-lg"><?= View::e($r['body']) ?></p><p class="mt-2 text-sm"><?= View::e($r['name']) ?>, <?= View::e($r['product']) ?></p></li><?php endforeach ?></ul><?php endif ?>
</div></section>
<?php endif ?>
<section class="wrap pt-24">
  <div class="truth"><h2 class="wide text-3xl md:text-5xl">If it says 3 left, there are 3 left.</h2>
  <div class="grid gap-4 text-lg"><p>We tested it with sixty orders in the same second for five bags. Five went through. The other fifty-five were told straight away, and nobody was charged for a bag that did not exist.</p>
  <p>If yours is not right, a courier picks it up from your door within 7 days of delivery.</p></div></div>
</section>
