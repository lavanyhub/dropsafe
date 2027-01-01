<?php use DropSafe\Core\View;

[$heading, $body] = match ($order['status']) {
    'awaiting_payment' => ['We are checking your payment', 'This page updates when the bank confirms. You can close it safely.'],
    'cod_verify' => ['One quick check', 'Reply YES to our WhatsApp message and we will pack your order. We hold the stock for 24 hours.'],
    'expired', 'cancelled' => ['This order was not completed', 'You have not been charged. The items are back on the shelf.'],
    'refund_due', 'refunded' => ['Your money is on its way back', 'The payment arrived after the last piece sold. We have started a full refund.'],
    default => ['It is yours', 'We will message you on WhatsApp when it ships.'],
}; ?>
<div class="wrap pt-10 max-w-2xl"><h1 class="wide text-4xl"><?= $heading ?></h1><p class="mt-4 text-lg"><?= $body ?></p>
<div class="bg-white p-6 mt-8"><p>Order <b><?= View::e($order['public_id']) ?></b></p>
<ul class="mt-3"><?php foreach ($lines as $l) : ?><li><?= (int) $l['qty'] ?> × <?= View::e("{$l['name']}, {$l['colour']}") ?></li><?php endforeach ?></ul>
<p class="mt-3 font-bold"><?= View::inr((int) $order['total']) ?>, <?= $order['payment_method'] === 'cod' ? 'pay on delivery' : 'paid online' ?></p></div>
<a href="/#bags" class="btn mt-8">Keep looking</a></div>
