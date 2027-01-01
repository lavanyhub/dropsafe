const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const inr = (paise) => '₹' + (paise / 100).toLocaleString('en-IN', { minimumFractionDigits: paise % 100 ? 2 : 0 });
const csrf = () => $('[name=csrf]')?.value ?? '';
const cookie = (name) => document.cookie.split('; ').find((c) => c.startsWith(`${name}=`))?.split('=')[1];
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const wait = (ms) => new Promise((resolve) => { setTimeout(resolve, ms); });

const post = async (url, data) => {
  const body = data instanceof FormData ? data : new URLSearchParams(data);
  try {
    const response = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' } });
    return { ok: response.ok, data: await response.json() };
  } catch {
    return { ok: false, data: { error: 'The connection dropped. Please try again.' } };
  }
};

const toast = (text) => {
  const box = $('[data-toast]');
  box.textContent = text;
  box.classList.add('on');
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => box.classList.remove('on'), 3500);
};

const count = $('[data-count]');
if (count) count.textContent = cookie('bag') ?? '0';

/* ---------- Bag and product page ---------- */
const add = $('[data-add]');
if (add) {
  const button = $('button', add);
  add.addEventListener('submit', async (event) => {
    event.preventDefault();
    button.disabled = true;
    const { ok, data } = await post('/cart/add', new FormData(add));
    button.disabled = false;
    toast(ok ? 'Added to your bag.' : data.error);
    if (ok) {
      count.textContent = data.count;
      window.dataLayer.push({ ecommerce: null }, data.event);
    }
  });
  const bar = $('[data-buybar]');
  if (bar) {
    $('[data-buy]').addEventListener('click', () => add.requestSubmit());
    new IntersectionObserver(([entry]) => {
      const show = !entry.isIntersecting && entry.boundingClientRect.top < 0;
      bar.classList.toggle('on', show);
      bar.ariaHidden = String(!show);
      $('[data-buy]').tabIndex = show ? 0 : -1;
    }).observe(add);
  }
}

const gallery = $('[data-gallery]');
const pips = $$('[data-pips] button');
if (gallery && pips.length) {
  const to = (i) => gallery.scrollTo({ left: i * gallery.clientWidth, behavior: calm ? 'auto' : 'smooth' });
  pips.forEach((pip, i) => pip.addEventListener('click', () => to(i)));
  gallery.addEventListener('scroll', () => {
    const now = Math.round(gallery.scrollLeft / gallery.clientWidth);
    pips.forEach((pip, i) => (i === now ? pip.setAttribute('aria-current', 'true') : pip.removeAttribute('aria-current')));
  }, { passive: true });
}

$$('[data-submit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
$$('[data-sure]').forEach((form) => form.addEventListener('submit', (event) => {
  const button = $('button', form);
  const label = button.textContent;
  if (form.dataset.armed) return;
  event.preventDefault();
  form.dataset.armed = '1';
  button.textContent = `${form.dataset.sure} Press again to confirm`;
  setTimeout(() => { delete form.dataset.armed; button.textContent = label; }, 5000);
}));

$('[data-news]')?.addEventListener('submit', async (event) => {
  event.preventDefault();
  const form = event.target;
  const { data } = await post(form.action, new FormData(form));
  $('[data-news-out]').textContent = data.text ?? data.error;
});

/* ---------- Delivery check ---------- */
const checkPin = async (pincode) => {
  const out = $('[data-pin-out]');
  const { ok, data } = await post('/checkout/pincode', { pincode });
  out.textContent = ok ? data.text : data.error;
  const state = $('[name=state]');
  if (ok && state && data.state && !state.value) state.value = data.state;
  const cod = $('[data-cod] input');
  if (ok && cod) {
    cod.disabled = !data.cod;
    $('[data-cod-note]').textContent = data.cod ? '' : 'Not available at this PIN code';
    if (!data.cod && cod.checked) $('[name=method][value=prepaid]').click();
  }
};
$('[data-pin]')?.addEventListener('submit', (event) => { event.preventDefault(); checkPin(event.target.pincode.value); });

/* ---------- Payment ---------- */
const sheet = $('[data-sheet]');
let current = null;
let clock = null;
const step = (name) => $$('[data-step]', sheet).forEach((el) => { el.hidden = el.dataset.step !== name; });
const finish = (result) => {
  const form = $('[data-callback]');
  Object.entries(result).forEach(([key, value]) => { if (form.elements[key]) form.elements[key].value = value; });
  form.submit();
};
const go = (url) => { clearInterval(clock); window.location.assign(url); };

/* While a payment is open: count down, and ask the server if the bank has already confirmed. */
const watch = () => {
  clearInterval(clock);
  let left = current.left;
  let ticks = 0;
  const show = () => $$('[data-timer]').forEach((el) => { el.textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`; });
  show();
  clock = setInterval(async () => {
    left = Math.max(0, left - 1);
    ticks += 1;
    show();
    if ((ticks % 4 === 0 && !document.hidden) || left === 0) {
      try {
        const state = await (await fetch(`/pay/${current.id}/status`, { headers: { Accept: 'application/json' } })).json();
        if (state.next) go(state.next);
        else if (state.left) left = state.left;
      } catch { /* offline for a moment: the next tick tries again */ }
    }
  }, 1000);
};

const openRazorpay = () => {
  const start = () => {
    const box = new window.Razorpay({
      key: current.key, amount: current.amount, currency: 'INR', name: 'Nomara', order_id: current.order,
      prefill: { name: current.name, email: current.email, contact: current.phone },
      theme: { color: '#2340D9' }, retry: { enabled: true },
      handler: finish,
      modal: { confirm_close: true, ondismiss: () => toast('Payment closed. Your items are still held.') },
    });
    box.on('payment.failed', () => toast('That payment did not go through. You can try another way.'));
    box.open();
  };
  if (window.Razorpay) { start(); return; }
  const script = document.createElement('script');
  script.src = 'https://checkout.razorpay.com/v1/checkout.js';
  script.onload = start;
  script.onerror = () => toast('The payment window could not load. Check your connection and try again.');
  document.head.append(script);
};

const openPayment = (payment) => {
  current = payment;
  watch();
  if (!payment.simulator) { openRazorpay(); return; }
  $('[data-sheet-amount]').textContent = inr(payment.amount);
  step('choose');
  if (!sheet.open) sheet.showModal();
};

if (sheet) {
  $('[data-sheet-close]').addEventListener('click', () => sheet.close());
  sheet.addEventListener('close', () => { if ($('#order')) toast('Payment closed. Your items are still held.'); });
  $('[data-again]').addEventListener('click', () => step('choose'));
  $$('[data-sim]').forEach((button) => button.addEventListener('click', async () => {
    const mode = button.dataset.sim;
    const via = $('[name=via]:checked', sheet).value;
    step('busy');
    $('[data-busy-text]').textContent = via === 'UPI' ? 'Waiting for your UPI app' : 'Talking to your bank';
    const [{ ok, data }] = await Promise.all([post('/simulate', { order_id: current.order, mode }), wait(calm ? 200 : 1300)]);
    if (!ok || data.failed) {
      $('[data-fail-text]').textContent = data.failed ?? data.error;
      step('failed');
    } else if (mode === 'closed') {
      $('[data-busy-text]').textContent = 'The browser never reported back. The webhook has confirmed the order, so this page will move on by itself.';
    } else {
      step('done');
      await wait(calm ? 200 : 900);
      finish(data);
    }
  }));
}

const payPage = $('[data-pay-page]');
if (payPage) {
  const payment = JSON.parse(payPage.dataset.payPage);
  $('[data-open-pay]').addEventListener('click', () => openPayment(payment));
  openPayment(payment);
}
const waiting = $('[data-wait]');
if (waiting) {
  setInterval(async () => {
    const state = await (await fetch(`/pay/${waiting.dataset.wait}/status`)).json().catch(() => ({}));
    if (state.next) window.location.reload();
  }, 4000);
}

/* ---------- Checkout ---------- */
const order = $('#order');
if (order) {
  const button = $('[data-pay]');
  const label = () => { button.textContent = order.method.value === 'cod' ? `Place order, pay ${$('[data-k=total]').textContent} at the door` : `Pay ${$('[data-k=total]').textContent}`; };
  const refresh = async () => {
    const { ok, data } = await post('/checkout/quote', { method: order.method.value, coupon: order.coupon.value });
    if (!ok) return;
    const text = { subtotal: inr(data.subtotal), discount: data.discount ? '−' + inr(data.discount) : '₹0', shipping: data.shipping ? inr(data.shipping) : 'Free', total: inr(data.total) };
    Object.entries(text).forEach(([key, value]) => { $(`[data-k=${key}]`).textContent = value; });
    $('[data-coupon]').textContent = data.coupon_error ?? (data.discount ? `You save ${inr(data.discount)}.` : '');
    label();
  };
  order.coupon.addEventListener('change', refresh);
  $$('[name=method]', order).forEach((radio) => radio.addEventListener('change', refresh));
  order.pincode.addEventListener('input', () => { if (/^[1-9]\d{5}$/.test(order.pincode.value)) checkPin(order.pincode.value); });
  label();
  order.addEventListener('submit', async (event) => {
    event.preventDefault();
    const alert = $('[data-error]');
    alert.hidden = true;
    button.disabled = true;
    button.classList.add('working');
    const { ok, data } = await post('/checkout', new FormData(order));
    button.disabled = false;
    button.classList.remove('working');
    if (!ok) {
      alert.textContent = data.error;
      alert.hidden = false;
      const field = data.field && order.elements[data.field];
      if (field) { field.focus({ preventScroll: true }); field.setAttribute('aria-invalid', 'true'); field.addEventListener('input', () => field.removeAttribute('aria-invalid'), { once: true }); }
      (field || alert).scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' });
      toast(data.error);
    } else if (data.pay) openPayment(data.pay);
    else go(data.next);
  });
}

/* ---------- The turning bag ---------- */
const story = $('[data-story]');
if (story) {
  const canvas = $('[data-spin]');
  const pen = canvas.getContext('2d');
  const TOTAL = 36;
  const frames = [];
  const light = navigator.connection?.saveData;
  const draw = (i) => {
    let image = frames[i];
    for (let d = 1; !image && d < TOTAL; d += 1) image = frames[(i + d) % TOTAL] ?? frames[(i - d + TOTAL) % TOTAL];
    if (!image) return;
    pen.clearRect(0, 0, canvas.width, canvas.height);
    pen.drawImage(image, 0, 0);
  };
  const load = (i) => new Promise((resolve) => {
    const image = new Image();
    image.onload = () => { frames[i] = image; resolve(); };
    image.onerror = resolve;
    image.src = `/img/spin/${String(i).padStart(2, '0')}.webp`;
  });
  const moving = !calm && !light;
  if (moving) story.classList.add('on');
  let target = 0;
  let now = 0;
  let running = false;
  const notes = $$('[data-note]');
  const ghost = $('[data-ghost]');
  const tick = () => {
    now += (target - now) * 0.14; /* follow the scroll with a little weight, and never take it over */
    if (Math.abs(target - now) < 0.0004) now = target;
    draw(Math.round(now * (TOTAL - 1)));
    ghost.style.transform = `translateX(${(0.5 - now) * 46}%)`;
    const active = Math.min(notes.length - 1, Math.floor(now * notes.length));
    notes.forEach((note, i) => note.classList.toggle('now', i === active));
    if (now === target) running = false; else requestAnimationFrame(tick);
  };
  const scroll = () => {
    const box = story.getBoundingClientRect();
    target = Math.min(1, Math.max(0, -box.top / (box.height - window.innerHeight)));
    if (!running) { running = true; requestAnimationFrame(tick); }
  };
  const begin = () => new IntersectionObserver(async ([entry], self) => {
    if (!entry.isIntersecting) return;
    self.disconnect();
    await load(0);
    draw(0);
    if (!moving) return;
    window.addEventListener('scroll', scroll, { passive: true });
    scroll();
    await Promise.all([6, 12, 18, 24, 30, 35].map(load)); /* a rough turn first, then fill the gaps */
    for (let i = 1; i < TOTAL; i += 1) if (!frames[i]) { await load(i); if (i % 6 === 0) scroll(); }
  }, { rootMargin: '60% 0px' }).observe(story);
  /* The main picture comes first. These frames wait until the page has finished loading. */
  const later = () => (window.requestIdleCallback ?? setTimeout)(begin);
  if (document.readyState === 'complete') later(); else window.addEventListener('load', later);
}

/* ---------- Privacy choice, Google and Meta ---------- */
const { gtm, pixel, page } = document.body.dataset;
const addScript = (src) => { const s = document.createElement('script'); s.async = true; s.src = src; document.head.append(s); };
const names = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase' };
const startTracking = () => {
  if (gtm) {
    window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
    addScript(`https://www.googletagmanager.com/gtm.js?id=${gtm}`);
  }
  if (pixel) {
    const fbq = (...args) => (fbq.callMethod ? fbq.callMethod(...args) : fbq.queue.push(args));
    Object.assign(fbq, { queue: [], loaded: true, version: '2.0', push: fbq });
    window.fbq = fbq;
    window._fbq = fbq;
    addScript('https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', pixel);
    fbq('track', 'PageView');
    const send = (entry) => {
      const name = names[entry?.event];
      if (!name) return;
      const e = entry.ecommerce;
      const details = { currency: 'INR', value: e.value, content_type: 'product', contents: e.items.map((i) => ({ id: i.item_id, quantity: i.quantity })) };
      /* The server sends the same sale with the same id, and Meta keeps only one of the two. */
      if (entry.event_id) fbq('track', name, details, { eventID: entry.event_id });
      else fbq('track', name, details);
    };
    window.dataLayer.forEach(send);
    const push = window.dataLayer.push.bind(window.dataLayer);
    window.dataLayer.push = (...entries) => { entries.forEach(send); return push(...entries); };
  }
  const sale = $('[data-order]')?.dataset.order;
  if (sale && gtm) {
    /* Tell the server only after Tag Manager really loaded: with an ad blocker it must report the sale itself. */
    setTimeout(() => {
      if (!window.google_tag_manager) return;
      const body = new URLSearchParams({ order: sale, csrf: csrf() });
      fetch('/tracked', { method: 'POST', body, keepalive: true });
    }, 2500);
  }
};
const banner = $('[data-consent]');
if (gtm || pixel) {
  if (cookie('consent') === 'yes') startTracking();
  else if (!cookie('consent')) setTimeout(() => { banner.hidden = false; }, 1500);
  $$('[data-say]').forEach((button) => button.addEventListener('click', () => {
    const before = cookie('consent');
    document.cookie = `consent=${button.dataset.say}; path=/; max-age=15552000; samesite=lax${window.location.protocol === 'https:' ? '; secure' : ''}`;
    banner.hidden = true;
    if (button.dataset.say === 'yes' && before !== 'yes') startTracking();
    if (button.dataset.say === 'no' && before === 'yes') window.location.reload();
  }));
}
$('[data-consent-open]')?.addEventListener('click', () => {
  if (gtm || pixel) banner.hidden = false; else toast('This shop is not using any ad tracking.');
});

/* ---------- Real speed, measured on real visits ---------- */
if (window.PerformanceObserver && navigator.sendBeacon && page !== 'other') {
  const seen = { CLS: 0 };
  const taps = new Map();
  let run = { value: 0, first: 0, last: 0 };
  const on = (type, handle, extra = {}) => {
    try { new PerformanceObserver((list) => list.getEntries().forEach(handle)).observe({ type, buffered: true, ...extra }); } catch { /* not supported here */ }
  };
  on('largest-contentful-paint', (e) => { seen.LCP = e.startTime; });
  on('layout-shift', (e) => {
    if (e.hadRecentInput) return;
    if (e.startTime - run.last < 1000 && e.startTime - run.first < 5000) run = { ...run, value: run.value + e.value, last: e.startTime };
    else run = { value: e.value, first: e.startTime, last: e.startTime };
    seen.CLS = Math.max(seen.CLS, run.value);
  });
  on('event', (e) => { if (e.interactionId) taps.set(e.interactionId, Math.max(taps.get(e.interactionId) ?? 0, e.duration)); }, { durationThreshold: 16 });
  on('first-input', (e) => taps.set(e.interactionId || 'first', Math.max(taps.get(e.interactionId || 'first') ?? 0, e.duration)));
  let sent = false;
  const send = () => {
    if (sent || document.visibilityState !== 'hidden') return;
    sent = true;
    const slow = [...taps.values()].sort((a, b) => b - a);
    if (slow.length) seen.INP = slow[Math.min(slow.length - 1, Math.floor(slow.length / 50))];
    navigator.sendBeacon('/vitals', JSON.stringify({ m: seen, p: page, d: matchMedia('(max-width: 800px)').matches ? 'mobile' : 'desktop' }));
  };
  document.addEventListener('visibilitychange', send);
}
