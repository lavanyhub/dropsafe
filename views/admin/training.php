<?php use DropSafe\Core\View;
use DropSafe\Service\RealData;

$n = static fn (mixed $v): string => number_format((float) $v);
$s = $model['split'];
$us = $model['final']['This model'];
$worst = $model['honest'][9];
$date = static fn (string $d): string => date('M Y', strtotime($d));
$before = static fn (string $d): string => date('M Y', strtotime("$d -1 day"));
$strong = max(array_map(static fn (array $i): float => abs($i['weight']), $model['inputs']));
$state = static fn (?string $c): string => RealData::STATES[$c ?? ''] ?? (string) $c; ?>
<header class="head"><div><h1>Training</h1><p class="lead">The app learned from real parcels which ones will miss their promised day, at the moment the seller hands them over. Early enough to warn the customer or pick a faster courier.</p></div></header>
<section class="hero learn" data-model="<?= View::e(json_encode(['gain' => $model['gain'], 'rule' => $model['rule_gain'], 'late' => $s['late'], 'total' => $s['test'][2], 'inputs' => $model['inputs'], 'intercept' => $model['intercept'], 'ranks' => $model['ranks']])) ?>">
<div class="sky"><div><h2 class="hero-h">Check the riskiest <span data-m="share"></span>% of parcels</h2><p class="big">Catch <span data-m="caught"></span>%</p><p class="sub">of all the late ones. That is <span data-m="count"></span> of <?= $n($s['late']) ?> late parcels, found by checking <span data-m="checked"></span> of <?= $n($s['test'][2]) ?>.</p></div>
<dl><div><dt>Simple rule, same effort</dt><dd data-m="rule"></dd></div><div><dt>Checking at random</dt><dd data-m="luck"></dd></div></dl></div>
<figure><svg data-chart="gain" role="img" aria-label="Late parcels found in each group of one percent, riskiest first"></svg><figcaption>Every column is 1% of the parcels, riskiest on the left. Its height is how many of them really came late.</figcaption>
<label class="month">How many can you check?<input type="range" min="1" max="50" value="10" data-share></label></figure></section>

<section class="card"><h2>It never saw the exam</h2><p class="hint">The app trained on older parcels and was scored on later months it never learned from or was tuned on. Nothing that happened after a parcel left was used to judge it.</p>
<ol class="split"><li><b><?= $date($s['learn'][0]) ?> to <?= $before($s['learn'][1]) ?></b><span>Learn from <?= $n($s['learn'][2]) ?> parcels</span></li><li><b><?= $date($s['choose'][0]) ?> to <?= $before($s['choose'][1]) ?></b><span>Choose the best method on <?= $n($s['choose'][2]) ?></span></li><li class="seal"><b><?= $date($s['test'][0]) ?> to <?= $before($s['test'][1]) ?></b><span>Sealed test on <?= $n($s['test'][2]) ?></span></li></ol></section>

<section class="card"><h2>Score on the sealed test</h2><div class="scroll"><table><thead><tr><th>Method</th><th class="n">Late parcels caught by checking 10%</th><th class="n">Checked parcels that were late</th><th class="n">Ranking score</th><th class="n">Precision score</th></tr></thead><tbody><?php foreach ($model['final'] as $name => $v) : ?><tr class="<?= $name === 'This model' ? 'us' : '' ?>"><td><?= View::e($name) ?></td><td class="n"><?= round(100 * $v['caught']) ?>%</td><td class="n"><?= number_format(100 * $v['hit'], 1) ?>%</td><td class="n"><?= number_format($v['auc'], 2) ?></td><td class="n"><?= number_format($v['ap'], 2) ?></td></tr><?php endforeach ?></tbody></table></div>
<p class="hint">Ranking score (ROC AUC): 0.5 is a coin toss and 1 is perfect. Ours is between <?= number_format($model['auc_range'][0], 2) ?> and <?= number_format($model['auc_range'][1], 2) ?> with 95% confidence. Only <?= number_format(100 * $s['late'] / $s['test'][2], 1) ?>% of the test parcels were late. On the precision score, the simplest rule is just as good.</p></section>

<div class="cols two"><section class="card"><h2>What it learned</h2><p class="hint">Right raises the risk, left lowers it. Distance appears twice because long trips are also promised more days.</p>
<div class="weights"><?php foreach ($model['inputs'] as $i) : $w = round(50 * abs($i['weight']) / $strong, 1); ?><div><span><?= View::e($i['label']) ?></span><div class="<?= $i['weight'] < 0 ? 'down' : 'up' ?>"><i data-wide="<?= $w ?>"></i></div></div><?php endforeach ?></div></section>
<section class="card try"><h2>Try a parcel</h2><p class="hint">The same model, running in your browser. Route and recent delays stay at their average.</p>
<form data-try><label>Distance <output></output><input type="range" name="km" min="10" max="3500" step="10" value="1800" data-unit=" km"></label><label>Days left before the promise <output></output><input type="range" name="left" min="0" max="45" value="6" data-unit=" days"></label><label>Days the seller already used <output></output><input type="range" name="used" min="0" max="15" value="4" data-unit=" days"></label></form>
<p class="verdict" role="status"><b class="big small" data-m="rank"></b><span data-m="say"></span></p></section></div>

<?php if ($ready) : ?><section class="card"><h2>The 12 parcels it worried about most</h2><p class="hint">From the sealed test. The app scored them in PHP, then looked up what really happened.</p>
<div class="scroll"><table><thead><tr><th>Parcel</th><th>Trip</th><th class="n">Distance</th><th>Left the seller</th><th>Promised</th><th>What happened</th><th class="n">Stars</th></tr></thead><tbody><?php foreach ($riskiest as $r) : ?><tr><td class="code"><?= View::e(substr($r['id'], 0, 8)) ?></td><td><?= View::e($state($r['seller_state'])) ?> to <?= View::e($state($r['state'])) ?></td><td class="n"><?= $n($r['km']) ?> km</td><td><?= date('j M Y', strtotime($r['handed'])) ?></td><td><?= date('j M Y', strtotime($r['promised'])) ?></td><td><?= $r['late'] ? '<span class="tag bad">' . (int) $r['days'] . ((int) $r['days'] === 1 ? ' day' : ' days') . ' late</span>' : '<span class="tag">On time</span>' ?></td><td class="n"><?= $r['stars'] ?? 'None' ?></td></tr><?php endforeach ?></tbody></table></div></section><?php endif ?>

<section class="card"><h2>Where it is weak</h2><ul class="plain weak"><li><b>It ranks well, but its percentages are too high.</b> For the riskiest tenth it expected <?= round(100 * $worst['said']) ?>% to be late, and <?= round(100 * $worst['was']) ?>% were. That is why this page shows a rank and never a probability.</li>
<li><b>It misses more than half.</b> Checking 10% still leaves <?= 100 - round(100 * $us['caught']) ?>% of the late parcels unseen.</li>
<li><b>It knows Brazil, not India.</b> Nomara's own parcels are not scored with it. With a few thousand of its own deliveries, the same script can learn from those.</li>
<li><b>The first idea failed.</b> Predicting at the moment of ordering scored 0.67 on these same months, no better than a simple rule. So the question moved to the moment the parcel leaves.</li>
<li><b>A fancier model did not help.</b> Gradient boosting scored <?= number_format($model['chosen']['Tree model (gradient boosting)']['auc'], 2) ?> against <?= number_format($model['chosen']['Simple model (logistic regression)']['auc'], 2) ?> when choosing, so the simple one won.</li></ul>
<details><summary>Train it again yourself</summary><p class="code">python3 ml/train.py work-at-olist-data/datasets --test &amp;&amp; python3 ml/export.py work-at-olist-data/datasets &amp;&amp; php bin/console real-data</p><p>Last trained <?= View::e($model['trained_at']) ?>. A test checks that PHP and Python give the same score.</p></details></section>
