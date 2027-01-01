<?php use DropSafe\Core\View;

$item = $items[0]; ?>
<form method="post" class="wrap pt-12 max-w-xl grid gap-5"><h1 class="wide text-4xl">How is the <?= View::e($item['name']) ?>?</h1>
<?php if ($error !== '') : ?><p role="alert" class="alert"><?= View::e($error) ?></p><?php endif ?>
<input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="product" value="<?= (int) $item['id'] ?>">
<fieldset><legend class="font-bold mb-2">Your rating</legend><div class="flex gap-2"><?php for ($i = 1; $i <= 5; $i++) : ?><label class="rate"><input type="radio" name="rating" value="<?= $i ?>" required><span><?= $i ?></span></label><?php endfor ?></div><p class="text-sm mt-1">1 is poor, 5 is great</p></fieldset>
<label class="lab">What should other buyers know?<textarea class="field" name="body" rows="5" minlength="10" maxlength="600" required></textarea></label>
<button class="btn">Send my review</button></form>
