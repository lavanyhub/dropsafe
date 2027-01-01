<?php use DropSafe\Core\View; ?>
<form method="post" class="wrap pt-12 max-w-lg grid gap-5 justify-items-start"><h1 class="wide text-4xl">One last tap</h1>
<p>Press the button and we will send you restock news and your first-order code. You can stop any time.</p>
<input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><button class="btn">Yes, sign me up</button></form>
