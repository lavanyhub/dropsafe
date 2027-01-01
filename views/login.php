<?php use DropSafe\Core\View; ?>
<form method="post" class="wrap pt-16 max-w-md grid gap-5"><h1 class="wide text-4xl">Sign in</h1>
<?php if ($error !== '') : ?><p role="alert" class="bg-white border-l-4 border-signal p-4 font-bold"><?= View::e($error) ?></p><?php endif ?>
<input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
<label class="grid gap-1 font-bold">Email<input class="field font-normal" type="email" name="email" autocomplete="username" required></label>
<label class="grid gap-1 font-bold">Password<input class="field font-normal" type="password" name="password" autocomplete="current-password" required></label>
<button class="btn">Sign in</button></form>
