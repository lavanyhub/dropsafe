<?php use DropSafe\Core\View;

$pageName = 'checkout';
$was = static fn (string $k): string => View::e(is_string($old[$k] ?? null) ? $old[$k] : '');
$save = intdiv($quote['subtotal'] * 5, 100); ?>
<div class="wrap pt-10">
<h1 class="wide text-4xl">Checkout</h1>
<?php if ($lines === []) : ?>
<p class="mt-6">Your bag is empty.</p><a class="btn mt-6" href="/bags">See the bags</a>
<?php else : ?>
<div class="grid lg:grid-cols-[1fr_24rem] gap-10 mt-8 items-start">
  <form id="order" method="post" action="/checkout" class="grid gap-5 order-2 lg:order-1" novalidate>
    <p role="alert" data-error class="alert" <?= $error === '' ? 'hidden' : '' ?>><?= View::e($error) ?></p>
    <input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
    <label class="lab max-w-[14rem]">PIN code<input class="field" name="pincode" inputmode="numeric" autocomplete="postal-code" maxlength="6" value="<?= $was('pincode') ?>" required></label>
    <p data-pin-out role="status" class="-mt-3 min-h-[1.5rem]"></p>
    <label class="lab">Full name<input class="field" name="name" autocomplete="name" value="<?= $was('name') ?>" required></label>
    <div class="grid sm:grid-cols-2 gap-5"><label class="lab">Mobile number<input class="field" type="tel" name="phone" autocomplete="tel-national" value="<?= $was('phone') ?>" required></label>
    <label class="lab">Email<input class="field" type="email" name="email" autocomplete="email" value="<?= $was('email') ?>" required></label></div>
    <label class="lab">Address<textarea class="field" name="address" rows="3" autocomplete="street-address" required><?= $was('address') ?></textarea><span class="text-sm font-normal">House number, street and a landmark get it there first time.</span></label>
    <div class="grid sm:grid-cols-2 gap-5"><label class="lab">City or town<input class="field" name="city" autocomplete="address-level2" maxlength="80" value="<?= $was('city') ?>" required></label>
    <label class="lab">State<select class="field" name="state" autocomplete="address-level1" required><option value="">Pick a state</option><?php foreach ($states as $state) : ?><option <?= $was('state') === $state ? 'selected' : '' ?>><?= $state ?></option><?php endforeach ?></select></label></div>
    <fieldset class="grid gap-2"><legend class="font-bold mb-2">Payment</legend>
      <label class="radio"><input type="radio" name="method" value="prepaid" <?= ($old['method'] ?? '') !== 'cod' ? 'checked' : '' ?>><span>UPI, card or netbanking<?php if ($arm === 'B') : ?><span class="block text-sm">Save <?= View::inr($save) ?> with code PREPAID5</span><?php endif ?></span></label>
      <label class="radio" data-cod><input type="radio" name="method" value="cod" <?= ($old['method'] ?? '') === 'cod' ? 'checked' : '' ?>><span>Cash on delivery<span class="block text-sm" data-cod-note></span></span></label></fieldset>
    <label class="lab max-w-[16rem]">Discount code<input class="field uppercase" name="coupon" value="<?= $was('coupon') ?>" autocomplete="off"><span data-coupon class="text-sm font-normal min-h-[1.25rem]"></span></label>
    <label class="flex gap-3 items-start text-sm"><input type="checkbox" name="marketing" value="1" class="h-5 w-5 accent-cobalt mt-0.5"><span>Send me reminders and the occasional offer, by email and WhatsApp. Order updates come either way.</span></label>
    <button class="btn text-lg min-h-[3.5rem]" data-pay>Pay <?= View::inr($quote['total']) ?></button>
  </form>
  <aside class="bg-white p-6 order-1 lg:order-2 lg:sticky lg:top-6">
    <h2 class="font-bold text-lg">Your bag</h2>
    <ul class="divide-y divide-ink/10 mt-2"><?php foreach ($lines as $l) : ?>
      <li class="py-4 flex gap-4"><img src="/img/<?= View::e($l['image']) ?>-400.webp" width="64" height="80" alt="">
      <div class="flex-1"><p class="font-bold"><?= View::e($l['name']) ?></p><p class="text-sm"><?= View::e($l['colour']) ?>, <?= View::inr((int) $l['price']) ?></p>
      <form method="post" action="/cart/update" class="flex items-center gap-3 mt-2"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="variant" value="<?= (int) $l['id'] ?>">
      <select name="qty" data-submit aria-label="Quantity of <?= View::e($l['name']) ?>" class="field py-1 w-28"><?php for ($i = 0; $i <= 5; $i++) : ?><option value="<?= $i ?>" <?= $i === $l['qty'] ? 'selected' : '' ?>><?= $i ?: 'Remove' ?></option><?php endfor ?></select></form></div></li>
    <?php endforeach ?></ul>
    <dl class="sum"><div><dt>Subtotal</dt><dd data-k="subtotal"><?= View::inr($quote['subtotal']) ?></dd></div><div><dt>Discount</dt><dd data-k="discount"><?= $quote['discount'] ? '−' . View::inr($quote['discount']) : '₹0' ?></dd></div><div><dt>Shipping</dt><dd data-k="shipping"><?= $quote['shipping'] ? View::inr($quote['shipping']) : 'Free' ?></dd></div><div class="total"><dt>Total</dt><dd data-k="total"><?= View::inr($quote['total']) ?></dd></div></dl>
    <?php if ($quote['to_free_shipping'] > 0) : ?><p class="text-sm mt-3">Add <?= View::inr($quote['to_free_shipping']) ?> more for free shipping.</p><?php endif ?>
  </aside>
</div>
<?= $view->partial('sheet') ?>
<?php endif ?>
</div>
