<?php use DropSafe\Core\View;

$words = ['requested' => 'Needs a yes', 'pickup_booked' => 'Pickup booked', 'on_the_way' => 'On the way', 'arrived' => 'Check it', 'refunded' => 'Refunded', 'rejected' => 'Not accepted']; ?>
<header class="head"><h1>Returns</h1></header>
<?php if ($rows === []) : ?><section class="card"><p>No returns yet. Customers can ask for one from their order page, for 7 days after delivery.</p></section><?php endif ?>
<?php foreach ($rows as $r) : ?><section class="card"><div class="head"><div><h2><?= View::e(implode(', ', array_map(static fn (array $l): string => "{$l['qty']} × {$l['name']}, {$l['colour']}", $r['lines']))) ?></h2>
<p><span class="tag s-<?= View::e($r['status']) ?>"><?= $words[$r['status']] ?></span> <b><?= View::e($reasons[$r['reason']]) ?>.</b> <?= View::e($r['note']) ?></p>
<p class="hint"><?= View::e($r['name']) ?>, order <a href="/admin/orders/<?= View::e($r['public_id']) ?>"><?= View::e($r['public_id']) ?></a><?= $r['awb'] ? ', parcel ' . View::e($r['awb']) : '' ?><?= $r['paid_reference'] !== '' ? ', UPI reference ' . View::e($r['paid_reference']) : '' ?></p></div><p class="big small"><?= View::inr((int) $r['amount']) ?></p></div>
<?php if (!in_array($r['status'], ['refunded', 'rejected'], true)) : ?><form method="post" action="/admin/returns" class="acts"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
<?php if ($r['status'] === 'requested') : ?><button class="go" name="do" value="approve">Approve and book the pickup</button><?php elseif ($isOwner) : ?>
<?php foreach ($r['lines'] as $l) : ?><label><?= View::e("{$l['name']}, {$l['colour']}") ?>: good enough to sell again<select name="good_<?= (int) $l['variant_id'] ?>"><?php for ($i = (int) $l['qty']; $i >= 0; $i--) : ?><option><?= $i ?></option><?php endfor ?></select></label><?php endforeach ?>
<?php if ($r['gateway_payment_id'] === null) : ?><label><strong>Send <?= View::inr((int) $r['amount']) ?> to <?= View::e($r['upi'] ?? '') ?>, then add the UPI reference</strong><input name="reference" autocomplete="off" required></label><?php endif ?>
<button class="go" name="do" value="settle" data-sure="Press again to refund <?= View::inr((int) $r['amount']) ?>">I checked it, refund</button><?php endif ?>
<?php if (in_array($r['status'], ['requested', 'arrived'], true)) : ?><button class="warn" name="do" value="reject" formnovalidate data-sure="Press again to say no">Do not accept</button><?php endif ?></form><?php endif ?></section><?php endforeach ?>
