<?php use DropSafe\Core\View;

$old = static fn (string $k): string => View::e(is_string($old[$k] ?? null) ? $old[$k] : ''); ?>
<div class="wrap pt-10">
<h1 class="wide text-4xl">Checkout</h1>
<?php if ($error !== '') : ?><p role="alert" class="mt-6 bg-white border-l-4 border-signal p-4 font-bold"><?= View::e($error) ?></p><?php endif ?>
<?php if ($lines === []) : ?>
<p class="mt-6">Your bag is empty.</p><a class="btn mt-6" href="/#bags">See the bags</a>
<?php else : ?>
<div class="grid lg:grid-cols-[1fr_24rem] gap-10 mt-8 items-start">
  <form id="order" method="post" action="/checkout" class="grid gap-5 order-2 lg:order-1">
    <input type="hidden" name="csrf" value="<?= View::e($csrf) ?>">
    <?php foreach ([['name', 'Full name', 'name', 'text'], ['email', 'Email', 'email', 'email'], ['phone', 'Mobile number', 'tel-national', 'tel']] as [$n, $l, $ac, $t]) : ?>
    <label class="grid gap-1 font-bold"><?= $l ?><input class="field font-normal" type="<?= $t ?>" name="<?= $n ?>" autocomplete="<?= $ac ?>" value="<?= $old($n) ?>" required></label>
    <?php endforeach ?>
    <label class="grid gap-1 font-bold">Address<textarea class="field font-normal" name="address" rows="3" autocomplete="street-address" required><?= $old('address') ?></textarea><span class="text-sm font-normal">House number, street and a landmark get it there first time.</span></label>
    <label class="grid gap-1 font-bold max-w-[12rem]">PIN code<input class="field font-normal" name="pincode" inputmode="numeric" autocomplete="postal-code" maxlength="6" value="<?= $old('pincode') ?>" required></label>
    <fieldset class="grid gap-2"><legend class="font-bold mb-2">Payment</legend>
      <label class="radio"><input type="radio" name="method" value="prepaid" <?= $old('method') !== 'cod' ? 'checked' : '' ?>> UPI, card or netbanking</label>
      <label class="radio"><input type="radio" name="method" value="cod" <?= $old('method') === 'cod' ? 'checked' : '' ?>> Cash on delivery</label></fieldset>
    <label class="grid gap-1 font-bold max-w-[16rem]">Discount code<input class="field font-normal uppercase" name="coupon" value="<?= $old('coupon') ?>" autocomplete="off"><span data-coupon class="text-sm font-normal"></span></label>
    <button class="btn" data-pay>Place order</button>
  </form>
  <aside class="bg-white p-6 order-1 lg:order-2">
    <h2 class="font-bold text-lg">Your bag</h2>
    <ul class="divide-y divide-ink/10 mt-2"><?php foreach ($lines as $l) : ?>
      <li class="py-4 flex gap-4"><img src="/img/<?= View::e($l['image']) ?>-400.webp" width="64" height="80" alt="">
      <div class="flex-1"><p class="font-bold"><?= View::e($l['name']) ?></p><p class="text-sm"><?= View::e($l['colour']) ?>, <?= View::inr((int) $l['price']) ?></p>
      <form method="post" action="/cart/update" class="flex items-center gap-3 mt-2"><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="variant" value="<?= (int) $l['id'] ?>">
      <select name="qty" data-submit aria-label="Quantity of <?= View::e($l['name']) ?>" class="field py-1 w-20"><?php for ($i = 0; $i <= 5; $i++) : ?><option value="<?= $i ?>" <?= $i === $l['qty'] ? 'selected' : '' ?>><?= $i ?: 'Remove' ?></option><?php endfor ?></select></form></div></li>
    <?php endforeach ?></ul>
    <dl class="sum" data-quote><div><dt>Subtotal</dt><dd data-k="subtotal"><?= View::inr($quote['subtotal']) ?></dd></div><div><dt>Discount</dt><dd data-k="discount">−<?= View::inr($quote['discount']) ?></dd></div><div><dt>Shipping</dt><dd data-k="shipping"><?= $quote['shipping'] ? View::inr($quote['shipping']) : 'Free' ?></dd></div><div class="total"><dt>Total</dt><dd data-k="total"><?= View::inr($quote['total']) ?></dd></div></dl>
    <?php if ($quote['to_free_shipping'] > 0) : ?><p class="text-sm mt-3">Add <?= View::inr($quote['to_free_shipping']) ?> more for free shipping.</p><?php endif ?>
  </aside>
</div>
<?php endif ?>
</div>
