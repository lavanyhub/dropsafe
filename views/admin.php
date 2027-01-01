<?php use DropSafe\Core\View;

$pct = static fn (float $x): string => number_format($x * 100, 1) . '%'; ?>
<div class="wrap pt-10">
<div class="flex flex-wrap justify-between items-end gap-4"><h1 class="wide text-4xl">Sale control room</h1>
<div class="flex gap-3"><a class="btn btn-line" href="/admin/orders.csv">Download orders</a><form method="post" action="/admin/logout"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><button class="btn btn-line">Sign out</button></form></div></div>
<dl class="tiles mt-8">
<div><dt>Confirmed revenue</dt><dd><?= View::inr((int) $money['revenue']) ?></dd><p><?= (int) $money['orders'] ?> orders, <?= $money['orders'] ? round($money['cod'] / $money['orders'] * 100) : 0 ?>% COD</p></div>
<div><dt>GA4 tracking gap</dt><dd class="<?= $recon['ok'] ? '' : 'bad' ?>"><?= $pct($recon['gap']) ?></dd><p><?= $recon['ok'] ? 'Within the 5% target' : 'Over the 5% target' ?>: GA4 has <?= $recon['ga4'] ?> of <?= $recon['site'] ?></p></div>
<div><dt>Repeat webhooks absorbed</dt><dd><?= $repeats ?></dd><p>None of them created a second order</p></div>
<div><dt>Messages waiting</dt><dd><?= (int) $queue['waiting'] ?></dd><p><?= (int) $queue['retried'] ?> needed a retry</p></div></dl>
<section class="grid lg:grid-cols-2 gap-8 mt-12">
<div><h2 class="font-bold text-xl">Stock, lowest first</h2><div class="scroll"><table><thead><tr><th>Item</th><th class="n">Owned</th><th class="n">Held</th><th class="n">Can sell</th></tr></thead><tbody>
<?php foreach ($stock as $s) : ?><tr><td><span class="dot dot-<?= View::e(strtolower($s['colour'])) ?>"></span> <?= View::e("{$s['name']}, {$s['colour']}") ?></td><td class="n"><?= $s['stock'] ?></td><td class="n"><?= $s['reserved'] ?></td><td class="n"><b><?= $s['stock'] - $s['reserved'] ?></b></td></tr><?php endforeach ?></tbody></table></div></div>
<div><h2 class="font-bold text-xl">A/B test: dispatch promise on product page</h2>
<div class="scroll"><table><thead><tr><th>Version</th><th class="n">Visitors</th><th class="n">Buyers</th><th class="n">Rate</th></tr></thead><tbody>
<?php foreach (['a' => 'A, no promise', 'b' => 'B, "leaves within 2 working days"'] as $k => $label) : ?><tr><td><?= View::e($label) ?></td><td class="n"><?= $test[$k]['n'] ?></td><td class="n"><?= $test[$k]['buyers'] ?></td><td class="n"><?= $pct($test[$k]['rate']) ?></td></tr><?php endforeach ?></tbody></table></div>
<p class="mt-3">p = <?= number_format($test['p'], 3) ?>. <?= $test['p'] < 0.05 ? 'Unlikely to be luck. Ship it only if the planned sample size was reached.' : 'Could still be luck. Keep it running until the planned sample size.' ?></p>
<h2 class="font-bold text-xl mt-8">Sales GA4 did not record</h2><div class="scroll"><table><tbody><?php foreach (array_slice($recon['missing'], 0, 5) as $m) : ?><tr><td><?= View::e($m['public_id']) ?></td><td><?= View::e($m['payment_method']) ?></td><td><?= View::e($m['utm_source'] ?? 'direct') ?></td><td class="n"><?= View::inr((int) $m['total']) ?></td></tr><?php endforeach ?></tbody></table></div></div></section>
<section class="mt-12"><h2 class="font-bold text-xl">Latest orders</h2><div class="scroll"><table><thead><tr><th>Order</th><th>Status</th><th>Payment</th><th class="n">Total</th><th>Return risk</th><th></th></tr></thead><tbody>
<?php foreach ($orders as $o) : ?><tr><td><?= View::e($o['public_id']) ?><br><span class="text-sm"><?= View::e($o['name']) ?></span></td><td><?= View::e(str_replace('_', ' ', $o['status'])) ?></td><td><?= View::e($o['payment_method']) ?></td><td class="n"><?= View::inr((int) $o['total']) ?></td><td><?= (int) $o['rto_score'] ?><?php if ($o['rto_score'] >= 40) : ?><br><span class="text-sm"><?= View::e(implode(', ', array_slice(json_decode((string) $o['rto_reasons'], true) ?? [], 1))) ?></span><?php endif ?></td>
<td><form method="post" action="/admin/action" class="flex gap-2 justify-end"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="order" value="<?= View::e($o['public_id']) ?>">
<?php if ($o['status'] === 'cod_verify') : ?><button class="mini" name="do" value="verify">Customer confirmed</button><?php elseif ($o['status'] === 'confirmed') : ?><button class="mini" name="do" value="ship">Ship</button><?php if ($o['payment_method'] === 'prepaid') : ?><button class="mini" name="do" value="refund">Refund</button><?php endif ?><?php endif ?></form></td></tr><?php endforeach ?></tbody></table></div></section></div>
