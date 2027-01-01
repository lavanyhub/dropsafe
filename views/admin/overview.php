<?php use DropSafe\Core\View;

$kinds = ['send_payment_link' => 'Send a payment link', 'remind_cod' => 'Remind about COD', 'ship_order' => 'Book the courier', 'pause_coupon' => 'Pause a code', 'reorder_stock' => 'Order more stock'];
$data = compact('daily', 'week', 'funnel', 'sources', 'stock', 'attention', 'road', 'vitals', 'gap', 'latest'); ?>
<div data-live="<?= View::e(json_encode($data)) ?>">
<section class="hero"><div class="sky"><div><h1>Sales this week</h1><p class="big" data-n="sales"><?= View::inr($week['sales']) ?></p>
<p class="sub"><span data-n="change"></span></p></div>
<dl><div><dt>Orders</dt><dd data-n="orders"></dd></div><div><dt>Average order</dt><dd data-n="average"></dd></div><div><dt>Cash on delivery</dt><dd data-n="cod"></dd></div></dl></div>
<figure><svg data-chart="daily" role="img" aria-label="Sales per day for the last 30 days, drawn as a skyline. Taller buildings sold more."></svg><figcaption>Each building is a day, as tall as its sales. <span data-n="windows"></span></figcaption></figure></section>

<section class="card road"><div class="road-head"><h2>On the road now</h2><p class="key-row"><span class="box"></span> Parcel <span class="box bad"></span> Delivery failed <span class="box back"></span> Coming back</p></div>
<div class="lanes"><div class="lane names" aria-hidden="true"><span></span><span>Packed in Hyderabad</span><span>On the way</span><span>At the door</span><span>Delivered, last 2 days</span></div><div data-list="road"></div></div></section>

<div class="cols two"><div class="pile"><section class="card"><h2>Needs you</h2><ul class="todo" data-list="attention"></ul></section>
<section class="card"><h2>Can you trust GA4 today?</h2><p class="big small" data-n="gap"></p><p data-n="gapText"></p><p><a href="/admin/growth">See what is missing</a></p></section></div>
<section class="card agent"><h2>Agent</h2>
<?php if ($run === null) : ?><p>The agent has not run yet. It reads the numbers and suggests actions. Nothing happens until you approve.</p>
<?php else : ?><p class="say"><?= View::e($run['summary']) ?></p><?php endif ?>
<ul class="asks"><?php foreach (array_slice($proposals, 0, 4) as $a) : ?><li><p><b><?= View::e($kinds[$a['kind']] ?? $a['kind']) ?></b> <span class="code"><?= View::e($a['target']) ?><?= $a['qty'] ? " × {$a['qty']}" : '' ?></span><br><?= View::e($a['reason']) ?></p>
<form method="post" action="/admin/agent"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="back" value="overview"><button name="do" value="approve" class="yes">Approve</button><button name="do" value="reject">Dismiss</button></form></li><?php endforeach ?></ul>
<form method="post" action="/admin/agent"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="back" value="overview"><button name="do" value="run">Check again now</button><?php if (count($proposals) > 4) : ?> <a href="/admin/agent"><?= count($proposals) - 4 ?> more</a><?php endif ?></form></section></div>

<section class="card"><h2>Days of stock left</h2><p class="hint">At the speed of the last 14 days. New stock takes about 49 days to arrive, so anything short of the line runs out first.</p><div class="runway" data-list="stock"></div></section>

<div class="cols two"><section class="card"><h2>From looking to buying</h2><p class="hint">Last 7 days</p><div data-list="funnel"></div></section>
<section class="card"><h2>Where sales came from</h2><p class="hint">Last 30 days</p><div data-list="sources"></div></section>
</div>
<div class="cols two"><section class="card"><h2>Latest orders</h2><ul class="feed" data-list="latest"></ul><p><a href="/admin/orders">All orders</a></p></section>
<section class="card"><h2>Speed for real visitors</h2><p class="hint">3 in 4 phone visits are at least this fast</p><div data-list="vitals"></div></section></div>

<p class="pulse" data-pulse role="status">Updates every 20 seconds</p></div>
