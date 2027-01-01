<?php use DropSafe\Core\View;

$was = static fn (string $k): string => View::e(is_string($_POST[$k] ?? null) ? $_POST[$k] : ''); ?>
<form method="post" class="wrap pt-10 max-w-2xl grid gap-6"><h1 class="wide text-4xl">Return something</h1>
<?php if ($error !== '') : ?><p role="alert" class="alert"><?= View::e($error) ?></p><?php endif ?>
<p>A courier collects it from your door for free. The refund starts once we have checked the bag.</p>
<input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
<fieldset class="grid gap-3"><legend class="font-bold mb-2">What is coming back?</legend><?php foreach ($lines as $l) : $id = (int) $l['variant_id'];
if (!isset($left[$id])) {
    continue;
} ?>
<label class="bg-white p-4 flex items-center gap-4"><img src="/img/<?= View::e($l['image']) ?>-400.webp" width="64" height="80" alt=""><span class="flex-1 font-bold"><?= View::e("{$l['name']}, {$l['colour']}") ?></span>
<select class="field w-24" name="qty_<?= $id ?>" aria-label="How many"><?php for ($i = 0; $i <= $left[$id]; $i++) : ?><option value="<?= $i ?>" <?= ($_POST["qty_$id"] ?? (count($left) === 1 ? '1' : '0')) === (string) $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor ?></select></label><?php endforeach ?></fieldset>
<label class="lab">Why?<select class="field" name="reason" required><option value="">Pick one</option><?php foreach ($reasons as $key => $label) : ?><option value="<?= $key ?>" <?= $was('reason') === $key ? 'selected' : '' ?>><?= View::e($label) ?></option><?php endforeach ?></select></label>
<label class="lab">Anything we should know? (optional)<textarea class="field" name="note" rows="3" maxlength="300"><?= $was('note') ?></textarea></label>
<?php if ($cash) : ?><label class="lab">UPI ID for the refund<input class="field" name="upi" value="<?= $was('upi') ?>" autocomplete="off" required><span class="text-sm font-normal">You paid in cash, so we need somewhere to send the money. We erase this after the refund.</span></label><?php endif ?>
<button class="btn justify-self-start">Ask for a pickup</button></form>
