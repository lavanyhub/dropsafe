<?php use DropSafe\Core\View; ?>
<div class="wrap pt-12 max-w-md"><h1 class="wide text-4xl"><?= $order['gateway_payment_id'] ? 'Already paid' : 'Pay ' . View::inr((int) $order['total']) ?></h1>
<p class="mt-4">Order <?= View::e($order['public_id']) ?>. This is the simulator, so no money moves.</p>
<?php if ($order['gateway_payment_id']) : ?><a class="btn mt-8" href="<?= View::e($track) ?>">See your order</a>
<?php else : ?><form method="post" class="mt-8"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><button class="btn w-full">Pay now</button></form><?php endif ?></div>
