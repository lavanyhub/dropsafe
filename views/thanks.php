<?php use DropSafe\Core\View;

$pageName = 'thanks';
[$heading, $body] = match ($order['status']) {
    'awaiting_payment' => ['We are checking your payment', 'This page updates when the bank confirms. You can close it safely.'],
    'cod_verify' => ['One quick check', 'Open your order and press confirm, or use the link we just sent you. We hold the stock for 24 hours.'],
    'expired', 'cancelled' => ['This order was not completed', 'You have not been charged. The items are back on the shelf.'],
    'refund_due', 'refunded' => ['Your money is on its way back', 'The payment arrived after the last piece sold. We have started a full refund.'],
    default => ['It is yours', 'We have sent the details to your email. The next message comes when it ships.'],
}; ?>
<div class="wrap pt-10 max-w-2xl" data-order="<?= $event !== null ? View::e($order['public_id']) : '' ?>"><h1 class="wide text-4xl"><?= $heading ?></h1><p class="mt-4 text-lg"><?= $body ?></p>
<div class="bg-white p-6 mt-8"><p>Order <b><?= View::e($order['public_id']) ?></b></p>
<ul class="mt-3"><?php foreach ($lines as $l) : ?><li><?= (int) $l['qty'] ?> × <?= View::e("{$l['name']}, {$l['colour']}") ?></li><?php endforeach ?></ul>
<p class="mt-3 font-bold"><?= View::inr((int) $order['total']) ?>, <?= $order['payment_method'] === 'cod' ? 'pay on delivery' : 'paid online' ?></p></div>
<div class="flex flex-wrap gap-3 mt-8"><?php if ($order['status'] === 'expired' || $order['status'] === 'cancelled') : ?><a href="/checkout" class="btn">Try again</a><?php else : ?><a href="<?= View::e($track) ?>" class="btn">Follow this order</a><?php endif ?><a href="/#bags" class="btn btn-line">Keep looking</a></div></div>
<?php if ($order['status'] === 'awaiting_payment') : ?><div data-wait="<?= View::e($order['public_id']) ?>" hidden></div><?php endif ?>
<input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
