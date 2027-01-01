<?php use DropSafe\Core\View;

$val = static fn (string $k, mixed $d = ''): string => View::e($old[$k] ?? $row[$k] ?? $d);
$specs = $old['specs'] ?? implode("\n", array_map(static fn ($k, $v): string => "$k: $v", array_keys($s = json_decode($row['specs'] ?? '[]', true) ?: []), $s)); ?>
<header class="head"><div><p><a href="/admin/products">Products</a></p><h1><?= View::e($heading) ?></h1></div><?php if ($row) : ?><a class="btn" href="/p/<?= View::e($row['slug']) ?>" target="_blank" rel="noopener">See it in the shop</a><?php endif ?></header>
<?php if ($error !== '') : ?><p class="flash" role="alert"><?= View::e($error) ?></p><?php endif ?>
<form method="post" enctype="multipart/form-data" class="form"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
<div class="cols two"><section class="card"><h2>What buyers read</h2>
<label>Name<input name="name" value="<?= $val('name') ?>" required></label><label>Category<input name="category" value="<?= $val('category') ?>" required></label><label>One-line promise<input name="tagline" value="<?= $val('tagline') ?>" required></label>
<label>Description<textarea name="description" rows="5" required><?= $val('description') ?></textarea></label><label>Facts, one per line, like "Capacity: 24 L"<textarea name="specs" rows="5"><?= View::e($specs) ?></textarea></label>
<label>Weight in grams<input name="weight" type="number" min="1" value="<?= View::e($old['weight'] ?? $row['weight_g'] ?? '') ?>" required></label>
<label class="check"><input type="checkbox" name="active" value="1" <?= ($row['active'] ?? 1) ? 'checked' : '' ?>>Show in the shop</label></section>
<section class="card"><h2>Price and stock</h2><?php foreach ($variants as $v) : ?><fieldset><legend><?= View::e($v['colour']) ?></legend><label>Price (₹)<input name="price_<?= $v['id'] ?>" type="number" min="1" value="<?= $v['price'] / 100 ?>" required></label><label>Units owned<input name="stock_<?= $v['id'] ?>" type="number" min="0" value="<?= $v['stock'] ?>" required></label><p class="hint"><?= $v['reserved'] ?> promised to customers</p></fieldset><?php endforeach ?>
<details <?= $row === null ? 'open' : '' ?>><summary>Add a colour</summary><fieldset><label>Colour name<input name="new_colour"></label><label>Colour value<input name="new_hex" placeholder="#2340D9"></label><label>Price (₹)<input name="new_price" type="number" min="1"></label><label>Units owned<input name="new_stock" type="number" min="0"></label><label class="wide">Picture, at least 800 pixels wide<input name="image" type="file" accept="image/jpeg,image/png,image/webp"></label></fieldset></details></section></div>
<button class="go">Save product</button></form>
<?php if ($ledger !== []) : ?><section class="card"><h2>Where the units went</h2><table><thead><tr><th>When</th><th>Colour</th><th>What</th><th class="n">Units</th></tr></thead><tbody><?php foreach ($ledger as $l) : ?><tr><td><?= date('j M, H:i', strtotime($l['created_at'] . ' UTC') + 19800) ?></td><td><?= View::e($l['colour']) ?></td><td><?= View::e($l['action']) ?></td><td class="n"><?= $l['qty'] ?></td></tr><?php endforeach ?></tbody></table></section><?php endif ?>
