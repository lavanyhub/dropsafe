<?php use DropSafe\Core\View; ?>
<dialog data-sheet class="sheet" aria-labelledby="sheet-title">
  <div class="sheet-head"><div><p class="text-sm">Nomara test payment</p><h2 id="sheet-title" class="text-3xl font-bold tabular-nums" data-sheet-amount></h2></div><button type="button" data-sheet-close aria-label="Close payment">✕</button></div>
  <div data-step="choose" class="grid gap-3">
    <label class="radio"><input type="radio" name="via" value="UPI" checked><span>UPI<span class="block text-sm">Approve in your UPI app</span></span></label>
    <label class="radio"><input type="radio" name="via" value="card"><span>Card<span class="block text-sm">Debit or credit</span></span></label>
    <label class="radio"><input type="radio" name="via" value="netbanking"><span>Netbanking</span></label>
    <button type="button" class="btn min-h-[3.5rem] text-lg" data-sim="paid">Pay now</button>
    <p class="text-sm">Your items are held for <b data-timer class="tabular-nums"></b></p>
    <details class="text-sm"><summary>Try what can go wrong</summary><div class="grid gap-2 mt-3"><button type="button" class="btn btn-line" data-sim="failed">The bank says no</button><button type="button" class="btn btn-line" data-sim="closed">Customer pays, then the browser closes</button></div></details>
  </div>
  <div data-step="busy" class="sheet-state" hidden><span class="spinner" aria-hidden="true"></span><p class="text-lg font-bold" data-busy-text role="status"></p></div>
  <div data-step="done" class="sheet-state" hidden><svg viewBox="0 0 64 64" class="tick" aria-hidden="true"><circle cx="32" cy="32" r="30"/><path d="M19 33l9 9 18-20"/></svg><p class="text-lg font-bold" role="status">Paid. Opening your order.</p></div>
  <div data-step="failed" class="grid gap-3" hidden><p class="alert" role="alert" data-fail-text></p><button type="button" class="btn" data-again>Try again</button><p class="text-sm">Your items are still held, so there is no rush.</p></div>
  <p class="text-sm border-t border-ink/15 pt-3 mt-5">Simulator. No money moves and no card details are asked for.</p>
</dialog>
<form data-callback method="post" action="/pay/callback" hidden><input type="hidden" name="csrf" value="<?= View::e($csrf) ?>"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form>
