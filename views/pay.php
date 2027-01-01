<?php use DropSafe\Core\View; ?>
<div class="wrap pt-10 max-w-2xl" data-pay-page data-order="<?= View::e($order['gateway_order_id']) ?>" data-public="<?= View::e($order['public_id']) ?>" data-key="<?= View::e($keyId) ?>" data-amount="<?= (int) $order['total'] ?>" data-until="<?= strtotime($order['reserved_until'] . ' UTC') ?>">
<h1 class="wide text-4xl">Pay <?= View::inr((int) $order['total']) ?></h1>
<p class="mt-4">Your items are held for you. The hold ends in <b data-timer class="tabular-nums">15:00</b>.</p>
<form data-callback method="post" action="/pay/callback"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form>
<?php if ($simulator) : ?>
<div class="bg-white p-6 mt-8"><h2 class="font-bold text-lg">Payment simulator</h2><p class="mt-1">No Razorpay keys are set, so nothing is charged. Choose what happens next.</p>
<div class="grid gap-3 mt-5"><button class="btn" data-sim="paid">Payment works</button><button class="btn btn-line" data-sim="closed">Customer pays, then the browser closes</button></div><p data-sim-out class="mt-4" role="status"></p></div>
<?php else : ?><button class="btn mt-8" data-razorpay>Open secure payment</button><script src="https://checkout.razorpay.com/v1/checkout.js" defer></script><?php endif ?>
</div>
