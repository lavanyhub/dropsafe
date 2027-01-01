<?php use DropSafe\Core\View; ?>
<form method="post" class="login"><p class="logo">nomara</p><h1><?= $needCode ? 'Enter your code' : 'Sign in' ?></h1>
<?php if ($error !== '') : ?><p role="alert" class="flash"><?= View::e($error) ?></p><?php endif ?>
<input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
<?php if ($needCode) : ?><label>6-digit code from your authenticator app<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus></label>
<?php else : ?><label>Email<input type="email" name="email" autocomplete="username" required></label><label>Password<input type="password" name="password" autocomplete="current-password" required></label><?php endif ?>
<button class="go"><?= $needCode ? 'Confirm' : 'Sign in' ?></button></form>
