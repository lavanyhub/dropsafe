<?php use DropSafe\Core\View;

$steps = ['Confirmed' => in_array($order['status'], ['confirmed', 'shipped', 'delivered', 'rto'], true), 'On its way' => in_array($order['status'], ['shipped', 'delivered', 'rto'], true), 'Delivered' => $order['status'] === 'delivered'];
$words = ['booked' => 'Handed to the courier', 'in_transit' => 'Moving towards you', 'ndr' => 'Delivery was tried', 'delivered' => 'Delivered', 'rto' => 'Coming back to us'];
$heading = ['cod_verify' => 'Please confirm your order', 'confirmed' => 'We are packing your order', 'shipped' => 'Your parcel is on its way', 'delivered' => 'Delivered', 'rto' => 'This parcel came back to us', 'cancelled' => 'This order is cancelled', 'expired' => 'This order was not completed', 'refund_due' => 'Your refund is being sent', 'refunded' => 'Refund sent', 'awaiting_payment' => 'Waiting for payment'][$order['status']]; ?>
<div class="wrap pt-10 max-w-3xl">
<?php if ($notice !== '') : ?><p role="status" class="alert mb-6"><?= View::e($notice) ?></p><?php endif ?>
<h1 class="wide text-4xl"><?= $heading ?></h1>
<?php if ($shipment !== null && $order['status'] === 'shipped' && $shipment['promised_on']) : ?><p class="text-lg mt-3">Expected by <?= date('l, j F', strtotime($shipment['promised_on'])) ?> with <?= View::e($shipment['courier']) ?>. Parcel number <?= View::e($shipment['awb']) ?>.</p><?php endif ?>
<?php if (!in_array($order['status'], ['cancelled', 'expired', 'refund_due', 'refunded', 'awaiting_payment', 'rto'], true)) : ?><ol class="steps"><?php foreach ($steps as $label => $done) : ?><li class="<?= $done ? 'done' : '' ?>"><?= $label ?></li><?php endforeach ?></ol><?php endif ?>
<?php if ($timeline !== []) : ?><ul class="mt-8 grid gap-3"><?php foreach (array_reverse($timeline) as $t) : ?><li class="flex gap-4"><time class="w-28 shrink-0 tabular-nums"><?= (new DateTimeImmutable($t['created_at'] . ' UTC'))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('j M, H:i') ?></time><span><b><?= View::e($words[$t['state']] ?? $t['state']) ?></b><?= $t['note'] !== '' ? '. ' . View::e($t['note']) : '' ?></span></li><?php endforeach ?></ul><?php endif ?>
<div class="bg-white p-6 mt-8"><ul><?php foreach ($lines as $l) : ?><li><?= (int) $l['qty'] ?> × <?= View::e("{$l['name']}, {$l['colour']}") ?></li><?php endforeach ?></ul><p class="font-bold mt-3"><?= View::inr((int) $order['total']) ?>, <?= $order['payment_method'] === 'cod' ? 'pay on delivery' : 'paid online' ?></p></div>
<div class="flex flex-wrap gap-3 mt-8">
<?php if ($order['status'] === 'cod_verify') : ?><form method="post"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><button class="btn" name="do" value="confirm">Yes, I want this order</button></form><?php endif ?>
<?php if ($order['payment_link_url'] && $order['gateway_payment_id'] === null && in_array($order['status'], ['cod_verify', 'confirmed', 'expired'], true)) : ?><a class="btn" href="<?= View::e($order['payment_link_url']) ?>">Pay online now</a><?php endif ?>
<?php if (in_array($order['status'], ['cod_verify', 'confirmed'], true)) : ?><form method="post" data-sure="Cancel this order?"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><button class="btn btn-line" name="do" value="cancel">Cancel order</button></form><?php endif ?>
</div></div>
