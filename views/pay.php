<?php use DropSafe\Core\View;

$pageName = 'pay'; ?>
<div class="wrap pt-10 max-w-2xl" data-pay-page="<?= View::e(json_encode($payment)) ?>">
<h1 class="wide text-4xl">Pay <?= View::inr((int) $order['total']) ?></h1>
<p class="mt-4">Your items are held for you for <b data-timer class="tabular-nums"></b>. This page moves on by itself when the bank confirms.</p>
<button class="btn mt-8" data-open-pay>Open payment</button>
<?= $view->partial('sheet') ?>
</div>
