<?php use DropSafe\Core\View; ?>
<form method="post" class="wrap pt-12 max-w-md grid gap-5"><h1 class="wide text-4xl">Track your order</h1>
<?php if ($error !== '') : ?><p role="alert" class="alert"><?= View::e($error) ?></p><?php endif ?>
<input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
<label class="lab">Order number<input class="field" name="order" autocomplete="off" required></label>
<label class="lab">Mobile number used for the order<input class="field" type="tel" name="phone" autocomplete="tel-national" required></label>
<button class="btn">Find my order</button></form>
