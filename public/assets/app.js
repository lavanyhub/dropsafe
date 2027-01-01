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
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const mini = $('[data-mini]');
const openMini = (m) => {
  if (!m) return;
  const full = m.subtotal + m.left;
  $('[data-mini-body]').innerHTML = `<div class="mini-line"><img src="/img/${esc(m.image)}-400.webp" width="96" height="120" alt=""><div><p class="font-bold">${esc(m.name)}</p><p>${esc(m.colour)}${m.qty > 1 ? `, ${m.qty}` : ''}</p><p class="font-bold mt-1">${inr(m.price * m.qty)}</p></div></div>
    <div class="meter"><p>${m.left ? `<b>${inr(m.left)}</b> more and shipping is free` : '<b>Shipping is free</b> on this order'}</p><div><i data-fill></i></div></div>
    ${m.other ? `<a class="mini-other" href="/p/${esc(m.other.slug)}?v=${esc(m.other.sku)}"><img src="/img/${esc(m.other.image)}-400.webp" width="64" height="80" alt=""><span><b>${esc(m.other.name)}, ${inr(m.other.price)}</b><br>${esc(m.other.tagline[0].toUpperCase() + m.other.tagline.slice(1))}</span></a>` : ''}`;
  mini.showModal();
  requestAnimationFrame(() => requestAnimationFrame(() => { $('[data-fill]').style.width = `${Math.min(100, (m.subtotal / full) * 100)}%`; }));
};
$$('[data-mini-close]').forEach((b) => b.addEventListener('click', () => mini.close()));
mini?.addEventListener('click', (event) => { if (event.target === mini) mini.close(); });
/* The picture drops into the bag counter, so the eye follows where the thing went. */
const fly = () => {
  const from = $('[data-gallery] img');
  if (!from || calm || !from.animate) return;
  const a = from.getBoundingClientRect();
  const b = count.getBoundingClientRect();
  const copy = from.cloneNode();
  copy.className = 'fly';
  Object.assign(copy.style, { left: `${a.left}px`, top: `${a.top}px`, width: `${a.width}px`, height: `${a.height}px` });
  document.body.append(copy);
  const s = 24 / a.width;
  copy.animate([{ transform: 'none', opacity: 1 }, { transform: `translate(${b.left - a.left}px, ${b.top - a.top}px) scale(${s})`, opacity: .2 }], { duration: 650, easing: 'cubic-bezier(.5, 0, .2, 1)' }).onfinish = () => copy.remove();
};
const add = $('[data-add]');
if (add) {
  const button = $('button', add);
  add.addEventListener('submit', async (event) => {
    event.preventDefault();
    button.disabled = true;
    const { ok, data } = await post('/cart/add', new FormData(add));
    button.disabled = false;
    if (!ok) toast(data.error);
    else {
      fly();
      count.textContent = data.count;
      openMini(data.mini);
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
const pinForm = $('[data-pin]');
if (pinForm) {
  const keep = (v) => { try { if (v) localStorage.setItem('pin', v); return localStorage.getItem('pin') ?? ''; } catch { return ''; } };
  pinForm.addEventListener('submit', (event) => { event.preventDefault(); keep(pinForm.pincode.value); checkPin(pinForm.pincode.value); });
  if (/^[1-9]\d{5}$/.test(keep())) { pinForm.pincode.value = keep(); checkPin(keep()); } /* they told us once, so do not ask again */
}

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
    story.style.setProperty('--t', now.toFixed(3)); /* the sky behind the bag goes from dawn to dusk */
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

/* ---------- Light that follows the scroll ---------- */
const trip = $('[data-trip-scroll]');
if (trip && !calm) {
  const scenes = $$('.scene', trip);
  const clock = $('[data-clock]');
  const hours = [340, 1090, 1305, 1420]; /* 5:40 am, 6:10 pm, 9:45 pm, 11:40 pm */
  const next = $('[data-story]');
  const skies = [['#bags', [255, 212, 130], [234, 238, 251]], ['.said', [234, 238, 251], [214, 205, 240]], ['.truth', [255, 205, 190], [234, 238, 251]]].map(([s, a, b]) => [$(s), a, b]).filter(([el]) => el);
  const between = (v) => Math.max(0, Math.min(1, v));
  const soft = (v) => v * v * (3 - 2 * v);
  let queued = false;
  const light = () => {
    queued = false;
    const vh = window.innerHeight;
    const tops = [...scenes.slice(1), next].map((el) => between(1 - el.getBoundingClientRect().top / vh));
    scenes.forEach((el, i) => {
      el.style.setProperty('--in', i ? soft(tops[i - 1]).toFixed(3) : 1);
      el.style.setProperty('--out', soft(tops[i]).toFixed(3));
    });
    clock.style.opacity = 1 - tops[3];
    const passed = tops.slice(0, 3).reduce((a, b) => a + b, 0);
    const leg = Math.min(2, Math.floor(passed));
    const now = Math.round((hours[leg] + (hours[leg + 1] - hours[leg]) * (passed - leg)) / 5) * 5;
    clock.textContent = `${((Math.floor(now / 60) + 11) % 12) + 1}:${String(now % 60).padStart(2, '0')} ${now < 720 ? 'am' : 'pm'}`;
    for (const [el, from, to] of skies) {
      const p = between(1 - el.getBoundingClientRect().top / vh);
      if (p > 0) document.body.style.setProperty('--sky', `rgb(${from.map((c, i) => Math.round(c + (to[i] - c) * p)).join(' ')})`);
    }
  };
  const ask = () => { if (!queued) { queued = true; requestAnimationFrame(light); } };
  window.addEventListener('scroll', ask, { passive: true });
  window.addEventListener('resize', ask);
  light();
}
/* A mouse wheel moves in steps. This turns each step into a glide. Touch, trackpads, keys and the scroll bar stay as they are. */
if (!calm && matchMedia('(pointer: fine)').matches) {
  const page = document.scrollingElement;
  let goal = 0;
  let at = 0;
  let last = 0;
  const glide = (t) => {
    if (!last) return;
    const k = 1 - Math.exp(-(t - last) / 110);
    last = t;
    at += (goal - at) * k;
    const done = Math.abs(goal - at) < .6;
    window.scrollTo({ top: done ? goal : at, behavior: 'instant' });
    if (done) last = 0; else requestAnimationFrame(glide);
  };
  const stop = () => { last = 0; };
  window.addEventListener('wheel', (e) => {
    const step = e.deltaMode === 1 ? e.deltaY * 34 : e.deltaY;
    const wheel = e.deltaMode === 1 || (Math.abs(step) >= 80 && e.deltaX === 0);
    if (!wheel || e.ctrlKey || e.shiftKey || e.defaultPrevented || document.querySelector('dialog[open]') || e.target.closest('select, textarea')) { stop(); return; }
    e.preventDefault();
    if (!last) { at = goal = window.scrollY; last = performance.now(); requestAnimationFrame(glide); }
    goal = Math.max(0, Math.min(page.scrollHeight - window.innerHeight, goal + step));
  }, { passive: false });
  ['keydown', 'pointerdown', 'touchstart'].forEach((n) => window.addEventListener(n, stop, { passive: true }));
}

/* ---------- Pack it first ---------- */
const packer = $('[data-packer]');
if (packer) {
  const things = { laptop: ['Laptop and charger', 2.8], bottle: ['Water bottle', 1], book: ['Book', .6], phones: ['Headphones', 1.2], tees: ['3 T-shirts', 3], jeans: ['Jeans', 2.2], hoodie: ['Hoodie', 3.6], shoes: ['Spare shoes', 5.5], wash: ['Wash bag', 1.8], rain: ['Rain jacket', 1.6], camera: ['Camera', 2.6], towel: ['Towel', 2.2], more: ['3 more outfits', 8] };
  const trips = { day: ['laptop', 'bottle', 'book', 'phones'], night: ['laptop', 'tees', 'jeans', 'wash', 'phones', 'bottle'], long: ['tees', 'jeans', 'hoodie', 'shoes', 'wash', 'rain', 'more', 'towel'] };
  const chosen = new Set();
  const stack = $('[data-stack]');
  const chips = $('[data-chips]');
  chips.innerHTML = Object.entries(things).map(([key, [name]]) => `<button type="button" aria-pressed="false" data-thing="${key}">${name}</button>`).join('');
  stack.innerHTML = Object.entries(things).map(([key, [name]], i) => `<div data-in="${key}" class="c${i % 6}"><span>${name}</span></div>`).join('');
  const draw = () => {
    const litres = [...chosen].reduce((sum, key) => sum + things[key][1], 0);
    const laptop = chosen.has('laptop');
    const [slug, size, words] = !litres ? ['', 24, 'Pick a trip to start.']
      : litres <= 5.5 && !laptop ? ['loop-6', 6, 'Fits the Loop 6 Sling. You do not need a backpack for this.']
        : litres <= 24 ? ['ridge-24', 24, litres < 12 ? 'Fits the Ridge 24 with half the bag still free.' : 'Fits the Ridge 24. Nothing left behind.']
          : litres <= 38 ? ['haul-38', 38, laptop ? 'Fits the Haul 38, but it has no laptop sleeve. Carry the laptop in a Ridge 24.' : 'Fits the Haul 38 and still counts as cabin baggage on most airlines.']
            : ['haul-38', 38, 'Too much for any one of our bags. Take out the shoes?'];
    chips.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', chosen.has(b.dataset.thing)));
    stack.querySelectorAll('div').forEach((d) => { d.style.height = chosen.has(d.dataset.in) ? `${(things[d.dataset.in][1] / Math.max(size, litres)) * 100}%` : '0'; });
    $('[data-litres]').textContent = Math.round(litres);
    $('[data-verdict]').textContent = words;
    packer.dataset.size = slug;
    const go = $('[data-pick]');
    go.href = slug ? `${go.dataset.base ?? ''}/p/${slug}` : `${go.dataset.base ?? ''}/bags`;
    go.textContent = slug ? 'See this bag' : 'See the bags';
  };
  const pick = (name) => { chosen.clear(); trips[name].forEach((k) => chosen.add(k)); $$('[data-trip]').forEach((b) => b.classList.toggle('on', b.dataset.trip === name)); draw(); };
  $$('[data-trip]').forEach((b) => b.addEventListener('click', () => pick(b.dataset.trip)));
  chips.addEventListener('click', (event) => {
    const key = event.target.dataset.thing;
    if (!key) return;
    if (!chosen.delete(key)) chosen.add(key);
    $$('[data-trip]').forEach((b) => b.classList.remove('on'));
    draw();
  });
  new IntersectionObserver(([entry], self) => { if (entry.isIntersecting) { self.disconnect(); if (!chosen.size) pick('night'); } }, { threshold: .4 }).observe(packer);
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
