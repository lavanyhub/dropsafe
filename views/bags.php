<?php use DropSafe\Core\View;

$pageName = 'bags';
$pick = static fn (string $name, string $now, array $options): string => "<select class=\"field\" name=\"$name\" data-submit>" . implode('', array_map(
    static fn (string $value, string $label): string => '<option value="' . View::e($value) . '"' . ($value === $now ? ' selected' : '') . '>' . View::e($label) . '</option>',
    array_map(strval(...), array_keys($options)),
    $options
)) . '</select>';
$crumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(
    static fn (int $i, array $c): array => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $baseUrl . $c[1]],
    [0, 1],
    [['Shop', '/bags'], [$heading, $canonical]]
)];
$list = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'itemListElement' => array_map(
    static fn (int $i, array $p): array => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => "$baseUrl/p/{$p['slug']}"],
    array_keys($products),
    $products
)]; ?>
<?php if ($category !== '') : ?><script type="application/ld+json"><?= View::js($crumbs) ?></script><?php endif ?>
<?php if ($products !== []) : ?><script type="application/ld+json"><?= View::js($list) ?></script><?php endif ?>
<div class="wrap pt-10">
<h1 class="wide text-4xl lg:text-5xl"><?= View::e($heading) ?></h1>
<nav class="flex flex-wrap gap-2 mt-6" aria-label="Kinds of bag"><a class="swatch <?= $category === '' ? 'on' : '' ?>" href="/bags">All</a><?php foreach ($categories as $slug => $name) : ?><a class="swatch <?= $category === $slug ? 'on' : '' ?>" href="/bags/<?= View::e($slug) ?>"><?= View::e($name) ?></a><?php endforeach ?></nav>
<form class="filters" method="get" action="<?= View::e($canonical) ?>" role="search">
  <label class="lab find">Search<input class="field" type="search" name="q" value="<?= View::e($filter['q']) ?>" maxlength="60"></label>
  <label class="lab">Colour<?= $pick('colour', $filter['colour'], ['' => 'Any colour'] + array_combine($colours, $colours)) ?></label>
  <label class="lab">Price<?= $pick('max', (string) $filter['max'], ['0' => 'Any price', '1000' => 'Up to ₹1,000', '1500' => 'Up to ₹1,500', '2200' => 'Up to ₹2,200']) ?></label>
  <label class="lab">Sort by<?= $pick('sort', $filter['sort'], ['' => 'Our order', 'low' => 'Lowest price', 'high' => 'Highest price']) ?></label>
  <label class="tickbox"><input type="checkbox" name="stock" value="1" data-submit <?= $filter['stock'] ? 'checked' : '' ?>>In stock only</label>
  <button class="btn">Search</button>
</form>
<p class="mt-6" role="status"><?= count($products) ?> <?= count($products) === 1 ? 'bag' : 'bags' ?><?php if ($filtered) : ?>. <a class="underline underline-offset-4" href="<?= View::e($canonical) ?>">Clear filters</a><?php endif ?></p>
<?php if ($products === []) : ?><p class="mt-6 text-lg max-w-prose">Nothing matches. Try a shorter word, or look at <a class="underline underline-offset-4" href="/bags">every bag</a>.</p><?php endif ?>
<ul class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-12 mt-6"><?php foreach ($products as $i => $p) : ?><li><?= $view->partial('card', ['p' => $p, 'v' => $p['shown'], 'left' => $p['left'], 'first' => $i === 0, 'sizes' => '(min-width: 1024px) 30vw, (min-width: 640px) 46vw, 92vw', 'level' => 'h2']) ?></li><?php endforeach ?></ul>
</div>
