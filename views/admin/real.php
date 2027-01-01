<?php use DropSafe\Core\View;
use DropSafe\Service\RealData;

$n = static fn (mixed $v): string => number_format((float) $v);
$repo = 'https://github.com/olist/work-at-olist-data'; ?>
<header class="head"><div><h1>Real data</h1><p class="lead">Nobody invented these orders. Olist, a marketplace in Brazil, published them for people to study. They are not Nomara's sales, and they never mix with the shop's own orders.</p></div></header>
<?php if (!$ready) : ?><section class="card"><p>The real orders are not loaded yet. Run <code>php bin/console real-data</code>.</p></section>
<?php else :
    $all = $report['all'];
    $good = array_sum(array_column($report['stars'], 'good'));
    $late = array_sum(array_column($report['stars'], 'late'));
    $mean = static fn (string $k, int $of): float => array_sum(array_map(static fn (array $s): float => $s['stars'] * $s[$k], $report['stars'])) / max(1, $of);
    $days = $report['daily'];
    usort($days, static fn (array $a, array $b): int => $b['orders'] <=> $a['orders']);
    $match = 100 * $all['matched'] / $all['priced'];
    $checks = [
        ['Olist published it themselves', 'It comes from the company\'s own GitHub account, version <a href="' . $repo . '/tree/' . View::e($source['commit']) . '">' . substr($source['commit'], 0, 7) . '</a> from ' . date('j F Y', strtotime($source['commit_date'])) . ', under the MIT licence.', true],
        ['The files have not been touched', 'Every source file has a SHA-256 fingerprint on record below. The loader refuses a file that does not match, even by one letter.', true],
        ['The number of orders matches', 'Olist describes about 100,000 orders from 2016 to 2018. This database holds ' . $n($all['orders']) . ', from ' . date('M Y', strtotime($all['first'])) . ' to ' . date('M Y', strtotime($all['last'])) . '.', $all['orders'] == 99441],
        ['The money adds up', 'In ' . number_format($match, 1) . '% of orders, the payment equals price plus shipping to the cent. Made-up data rarely does that.', $match > 99],
        ['Time runs forwards', 'Of ' . $n($all['done']) . ' delivered orders, ' . ($all['backwards'] == 0 ? 'none was' : $n($all['backwards']) . ' were') . ' delivered before it was placed.', $all['backwards'] == 0],
        ['A real event shows up', 'The biggest day is ' . date('j F Y', strtotime($days[0]['day'])) . ', which was Black Friday: ' . $n($days[0]['orders']) . ' orders. The next biggest day had ' . $n($days[1]['orders']) . '.', $days[0]['day'] === '2017-11-24'],
    ]; ?>
<section class="hero" data-real="<?= View::e(json_encode(array_map(static fn (array $d): array => [$d['day'], (int) $d['orders'], (int) $d['sales']], $report['daily']))) ?>"><div class="sky"><div><h2 class="hero-h" data-r="title"></h2><p class="big" data-r="sales"></p><p class="sub">in real sales, in Brazilian reais</p></div>
<dl><div><dt>Orders</dt><dd data-r="orders"></dd></div><div><dt>Average order</dt><dd data-r="average"></dd></div><div><dt>Busiest day</dt><dd data-r="peak"></dd></div></dl></div>
<figure><svg data-chart="real" role="img" aria-label="Sales per day for the chosen month, drawn as a skyline"></svg><figcaption>Each building is a day, as tall as its sales. <span data-r="windows"></span></figcaption>
<label class="month">Move through the months<input type="range" min="0" data-month></label></figure></section>

<section class="card"><h2>How do we know it is real?</h2><p class="hint">The app works out the last four from the database, not from notes.</p>
<ul class="checks proof"><?php foreach ($checks as [$what, $why, $ok]) : ?><li class="<?= $ok ? 'ok' : 'fix' ?>"><b><?= $what ?></b><span><?= $why ?></span></li><?php endforeach ?></ul>
<details><summary>Check the fingerprints yourself</summary><p class="code">git clone <?= $repo ?> &amp;&amp; cd work-at-olist-data &amp;&amp; git checkout <?= substr($source['commit'], 0, 7) ?> &amp;&amp; sha256sum datasets/*.csv</p>
<div class="scroll"><table><thead><tr><th>File</th><th class="n">Rows</th><th>SHA-256</th></tr></thead><tbody><?php foreach ($source['files'] as $f) : ?><tr><td><?= View::e($f['name']) ?></td><td class="n"><?= $n($f['rows']) ?></td><td class="code"><?= View::e($f['sha256']) ?></td></tr><?php endforeach ?></tbody></table></div></details>
<p class="hint">What this cannot prove: that the data is complete. Olist says it is a sample, with names removed.</p></section>

<div class="cols two"><section class="card"><h2>Late parcels get bad ratings</h2>
<div class="versus"><p><b class="big small"><?= number_format($mean('good', $good), 1) ?></b>out of 5 when it came on time</p><p class="bad"><b class="big small"><?= number_format($mean('late', $late), 1) ?></b>out of 5 when it came late</p></div>
<div class="pairs"><?php foreach ($report['stars'] as $s) : $a = 100 * $s['good'] / $good; $b = 100 * $s['late'] / $late; ?><div class="pair"><span><?= (int) $s['stars'] ?> <?= $s['stars'] == 1 ? 'star' : 'stars' ?></span><div><i data-wide="<?= round($a, 1) ?>"></i><i class="bad" data-wide="<?= round($b, 1) ?>"></i></div><span class="n"><?= round($a) ?>% / <?= round($b) ?>%</span></div><?php endforeach ?></div>
<p class="key-row"><span class="chip"></span> On time <span class="chip bad"></span> Late</p></section>
<section class="card"><h2>Where parcels came late</h2><p class="hint"><?= number_format(100 * $all['late'] / $all['done'], 1) ?>% of all parcels missed their promised day. States with 500 parcels or more:</p>
<div><?php $top = $report['states'][0]; foreach ($report['states'] as $s) : $share = $s['late'] / $s['parcels']; ?><div class="bar"><p><span><?= View::e(RealData::STATES[$s['state']] ?? $s['state']) ?></span><b><?= number_format(100 * $share, 1) ?>%</b></p><div><i data-wide="<?= round(100 * $share / ($top['late'] / $top['parcels']), 1) ?>"></i></div></div><?php endforeach ?></div></section></div>
<p><a class="btn go" href="/admin/training">See how the app learned to spot late parcels</a></p>

<section class="card"><h2>And with <?= $n($speed['rows']) ?> rows?</h2><p>A second real dataset: two years of sales from a UK gift shop, loaded in <?= View::e($speed['load_seconds']) ?> seconds. Each question was asked 11 times and the middle time counts. The answers were identical before and after.</p>
<div class="speed"><?php foreach ($speed['questions'] as $q) : ?><div><h3><?= View::e($q['name']) ?></h3><p class="fast"><b><?= number_format($q['before'] / $q['after'], $q['before'] / $q['after'] < 10 ? 1 : 0) ?> times faster</b></p>
<div class="race"><i class="slow" data-wide="100"></i><span><?= $q['before'] >= 10 ? round($q['before']) : $q['before'] ?> ms before, read <?= $n($q['read_before']) ?> rows</span><i data-wide="<?= max(.6, round(100 * $q['after'] / $q['before'], 1)) ?>"></i><span><?= $q['after'] >= 10 ? round($q['after']) : $q['after'] ?> ms after, read <?= $n($q['read_after']) ?> rows</span></div><p class="hint"><?= View::e($q['how']) ?></p></div><?php endforeach ?></div>
<details><summary>Where it comes from, and how it was measured</summary><p>Online Retail II by Daqing Chen, from the <a href="https://archive.ics.uci.edu/dataset/502/online+retail+ii">UCI Machine Learning Repository</a>, licence CC BY 4.0. The file came from a public copy. Its size (43.5 MB) and its <?= $n($speed['rows']) ?> rows match UCI's page.</p><p>Measured on <?= View::e($speed['server']) ?> on the development machine, not on this free server, which is too small to hold it. Read counts are the database's own estimates. Repeat it with <code>scripts/speed_test.php</code>.</p></details></section>
<?php endif ?>
