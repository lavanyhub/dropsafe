/* Plays the server's part in the copy on GitHub Pages. Prices, codes, stock and courier times come from the real shop;
   orders stay in this browser. The real rules are in src/Service, and this file is only for the demo. */
(() => {
  const { base, admin } = window.DEMO;
  const $ = (s, root = document) => root.querySelector(s);
  const $$ = (s, root = document) => [...root.querySelectorAll(s)];
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const inr = (p) => '₹' + (p / 100).toLocaleString('en-IN', { minimumFractionDigits: p % 100 ? 2 : 0 });
  const here = (url) => { const p = new URL(url, window.location.href).pathname; return p.startsWith(base) ? p.slice(base.length) || '/' : p; };

  let memory = {};
  const read = () => { try { return JSON.parse(localStorage.getItem('dropsafe')) ?? memory; } catch { return memory; } };
  const write = (change) => {
    memory = { cart: {}, orders: {}, ...read() };
    change(memory);
    try { localStorage.setItem('dropsafe', JSON.stringify(memory)); } catch { /* private window: this page only */ }
  };
  const cart = () => Object.entries(read().cart ?? {}).filter(([id]) => SHOP.items[id]).map(([id, qty]) => ({ ...SHOP.items[id], qty }));
  const badge = () => {
    const n = cart().reduce((a, l) => a + l.qty, 0);
    document.cookie = `bag=${n}; path=${base || '/'}; samesite=lax`;
    return n;
  };
  const order = (id) => read().orders?.[id];
  const change = (id, patch, state, note = '') => write((m) => {
    Object.assign(m.orders[id], patch);
    if (state) m.orders[id].log.unshift({ at: Date.now(), state, note });
  });
  badge();

  /* ---------- Dashboard: a read-only copy ---------- */
  const say = (text) => {
    let box = $('[data-toast]') ?? $('.demo-say');
    if (!box) {
      box = document.createElement('p');
      box.className = 'flash demo-say';
      box.setAttribute('role', 'status');
      box.style.cssText = 'position:fixed;right:1rem;bottom:1rem;z-index:50;max-width:22rem;box-shadow:0 8px 30px #0004';
      document.body.append(box);
    }
    box.textContent = text;
    box.hidden = false;
    box.classList.add('on');
    clearTimeout(say.timer);
    say.timer = setTimeout(() => { box.classList.remove('on'); if (box.classList.contains('demo-say')) box.hidden = true; }, 4000);
  };
  if (admin) {
    window.setInterval = () => 0; // there is nothing newer to ask for
    const pulse = $('[data-pulse]');
    if (pulse) pulse.textContent = 'This copy is rebuilt every night';
    document.addEventListener('submit', (e) => { e.preventDefault(); say('This copy is read-only. In the real app this button works.'); });
    document.addEventListener('click', (e) => {
      const a = e.target.closest('a[href^="/admin"]'); // links drawn by the dashboard's own script
      if (!a) return;
      e.preventDefault();
      const u = new URL(a.href);
      const status = u.searchParams.get('status');
      window.location.assign(base + u.pathname.replace(/\/$/, '') + (status ? `/${status.replaceAll('_', '-')}-1/` : '/'));
    });
    return;
  }

  /* ---------- Prices, by the same rules as Pricing.php ---------- */
  const quote = (method, code) => {
    const subtotal = cart().reduce((a, l) => a + l.price * l.qty, 0);
    const c = SHOP.coupons[code.trim().toUpperCase()];
    let discount = 0;
    let error = null;
    if (code.trim() && !c) error = 'We could not find that code.';
    else if (c && Number(c.prepaid_only) && method === 'cod') error = 'This code works only when you pay online.';
    else if (c && subtotal < c.min_subtotal) error = 'Your cart is below the minimum for this code.';
    else if (c) discount = c.kind === 'percent' ? Math.floor((subtotal * c.value) / 100) : Math.min(subtotal, c.value);
    const shipping = subtotal === 0 || subtotal >= SHOP.freeFrom ? 0 : SHOP.fee;
    return { subtotal, discount, shipping, total: subtotal - discount + shipping, coupon_error: error };
  };
  const zone = (pin) => (/^[1-8]\d{5}$/.test(pin) ? SHOP.pins[pin.slice(0, 3)] : null);
  const day = (n) => new Date(Date.now() + n * 864e5).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' });
  const newId = () => [...crypto.getRandomValues(new Uint8Array(8))].map((b) => b.toString(16).padStart(2, '0')).join('');
  const thanks = (id) => `${base}/thank-you/?o=${id}`;
  const paid = (id) => {
    change(id, { status: 'confirmed', paid: true }, null);
    write((m) => { m.cart = {}; });
    badge();
  };

  const routes = {
    '/cart/add': (f) => {
      const item = SHOP.items[f.get('variant')];
      const qty = Math.min(5, Number(f.get('qty')) || 1);
      if (!item || item.free < 1) return [409, { error: 'That colour just sold out.' }];
      write((m) => { m.cart[item.id] = Math.min(5, item.free, (m.cart[item.id] ?? 0) + qty); });
      const q = quote('prepaid', '');
      const have = new Set(cart().map((l) => l.slug));
      const other = Object.values(SHOP.items).reverse().find((i) => i.free > 0 && !have.has(i.slug)) ?? null;
      return [200, { count: badge(), mini: { ...item, qty, subtotal: q.subtotal, left: Math.max(0, SHOP.freeFrom - q.subtotal), other }, event: { event: 'add_to_cart' } }];
    },
    '/checkout/pincode': (f) => {
      const pin = f.get('pincode');
      if (!/^[1-9]\d{5}$/.test(pin)) return [422, { error: 'Enter a 6-digit PIN code.' }];
      const z = zone(pin);
      if (!z) return [200, { serves: false, cod: false, text: 'Sorry, no courier reaches this PIN code yet.' }];
      return [200, { serves: true, cod: !!z[2], state: SHOP.states[z[0]], text: `Arrives by ${day(z[1])}.${z[2] ? '' : ' Online payment only here.'}` }];
    },
    '/checkout/quote': (f) => [200, quote(f.get('method'), f.get('coupon'))],
    '/checkout': (f) => {
      const v = Object.fromEntries(f);
      const phone = (v.phone ?? '').replace(/\D/g, '').slice(-10);
      const z = zone(v.pincode);
      const wrong = [
        [!/^[1-9]\d{5}$/.test(v.pincode), 'pincode', 'Please enter a 6-digit PIN code.'],
        [v.name.trim().length < 2, 'name', 'Please enter your full name.'],
        [!/^[6-9]\d{9}$/.test(phone), 'phone', 'Please enter a 10-digit Indian mobile number.'],
        [!/^\S+@\S+\.\S+$/.test(v.email), 'email', 'Please check your email address.'],
        [v.address.trim().length < 8, 'address', 'Please enter your full address.'],
        [v.city.trim().length < 2, 'city', 'Please enter your city or town.'],
        [!v.state, 'state', 'Please pick your state.'],
        [!z || (v.method === 'cod' && !z[2]), 'pincode', z ? 'Cash on delivery is not available at this PIN code. Please pay online.' : 'Sorry, no courier reaches this PIN code yet.'],
      ].find(([bad]) => bad);
      if (wrong) return [422, { field: wrong[1], error: wrong[2] }];
      const q = quote(v.method, v.coupon);
      if (q.coupon_error) return [409, { error: q.coupon_error }];
      const id = newId();
      const cod = v.method === 'cod';
      // Only what the next pages show is kept, and only in this browser.
      const check = cod && (v.address.trim().length < 25 || !/\d/.test(v.address));
      write((m) => {
        m.orders[id] = { id, phone, method: v.method, lines: cart(), ...q, paid: false, log: [], days: z[1], until: Date.now() + 9e5, status: cod ? (check ? 'cod_verify' : 'confirmed') : 'awaiting_payment' };
        if (cod) m.cart = {};
      });
      badge();
      return [200, cod ? { next: thanks(id) } : { pay: { order: id, id, amount: q.total, left: 900, simulator: true } }];
    },
    '/simulate': (f) => {
      const id = f.get('order_id');
      if (f.get('mode') === 'failed') return [200, { failed: 'The bank declined this payment. Nothing was charged.' }];
      if (f.get('mode') === 'closed') { paid(id); return [200, { first: 'confirmed', second: 'already_done' }]; }
      return [200, { razorpay_order_id: id, razorpay_payment_id: 'pay_demo', razorpay_signature: 'demo' }];
    },
    '/newsletter': (f) => [200, { text: /^\S+@\S+\.\S+$/.test(f.get('email')) ? 'In the real shop, a confirm link would now be in your inbox.' : 'Please check your email address.' }],
  };
  const real = window.fetch.bind(window);
  window.fetch = async (url, options = {}) => {
    const path = here(typeof url === 'string' ? url : url.url);
    const state = path.match(/^\/pay\/(\w+)\/status$/);
    let out = null;
    if (state) {
      const o = order(state[1]);
      out = [200, o?.status === 'awaiting_payment' ? { state: 'waiting', left: Math.max(1, Math.round((o.until - Date.now()) / 1000)) } : { next: thanks(state[1]) }];
    } else if (routes[path]) {
      await new Promise((r) => { setTimeout(r, 120); });
      const body = options.body instanceof FormData || options.body instanceof URLSearchParams ? options.body : new URLSearchParams(options.body);
      out = routes[path](body);
    }
    return out ? new Response(JSON.stringify(out[1]), { status: out[0], headers: { 'Content-Type': 'application/json' } }) : real(url, options);
  };
  navigator.sendBeacon = () => true;

  /* ---------- Search and filters ---------- */
  const filter = (f) => {
    const stem = (w) => (w.length > 4 && w.endsWith('s') ? w.slice(0, -1) : w);
    const words = (f.get('q') ?? '').toLowerCase().split(/[^\p{L}\p{N}]+/u).filter(Boolean).slice(0, 6).map(stem);
    const max = Number(f.get('max') ?? 0) * 100;
    const fits = (v) => words.every((w) => v.colour.toLowerCase().startsWith(w) || `${v.name} ${v.category} ${v.tagline} ${v.description}`.toLowerCase().split(/[^\p{L}\p{N}]+/u).some((t) => t.startsWith(w)))
      && (!f.get('colour') || v.colour === f.get('colour')) && (!max || v.price <= max) && (!f.get('stock') || v.free > 0);
    const list = $('main ul.grid');
    let n = 0;
    const cards = $$(':scope > li', list).map((li) => {
      const slug = here($('a', li).href).split('/')[2];
      const hits = Object.values(SHOP.items).filter((v) => v.slug === slug && fits(v)).sort((a, b) => (b.free > 0) - (a.free > 0));
      li.hidden = hits.length === 0;
      n += hits.length ? 1 : 0;
      if (hits.length) {
        $('a', li).href = `${base}/p/${slug}/${hits[0].sku}/`;
        $$('source', li).forEach((s) => { s.srcset = s.srcset.replace(/\/img\/[\w-]+?-(\d+\.\w+)/g, `/img/${hits[0].image}-$1`); });
        const img = $('img', li);
        ['src', 'srcset'].forEach((k) => { if (img[k]) img[k] = img[k].replace(/\/img\/[\w-]+?-(\d+\.\w+)/g, `/img/${hits[0].image}-$1`); });
      }
      return [li, hits[0]?.price ?? 0];
    });
    const way = { low: 1, high: -1 }[f.get('sort')];
    if (way) cards.sort((a, b) => way * (a[1] - b[1])).forEach(([li]) => list.append(li));
    $('main [role=status]').innerHTML = `${n} ${n === 1 ? 'bag' : 'bags'}. <a class="underline underline-offset-4" href="">Clear filters</a>`;
  };

  /* ---------- Forms that used to reload the page ---------- */
  const handle = (form) => {
    const f = new FormData(form);
    const path = here(form.action);
    if (path === '/cart/update') {
      write((m) => { const q = Number(f.get('qty')); if (q) m.cart[f.get('variant')] = q; else delete m.cart[f.get('variant')]; });
      window.location.reload();
    } else if (path === '/pay/callback') {
      paid(f.get('razorpay_order_id'));
      window.location.assign(thanks(f.get('razorpay_order_id')));
    } else if (path.startsWith('/bags')) filter(f);
    else if (path.startsWith('/track')) {
      const o = order((f.get('order') ?? '').trim().toLowerCase());
      if (o && o.phone === (f.get('phone') ?? '').replace(/\D/g, '').slice(-10)) window.location.assign(`${base}/order/?o=${o.id}`);
      else say('We could not find an order with that number and phone in this browser.');
    }
  };
  HTMLFormElement.prototype.submit = function submit() { handle(this); };
  window.addEventListener('submit', (e) => { if (!e.defaultPrevented) { e.preventDefault(); handle(e.target); } });

  /* ---------- Checkout with the visitor's own bag ---------- */
  const bag = $('aside ul');
  if (here(window.location.href).startsWith('/checkout') && bag) {
    const lines = cart();
    if (!lines.length) {
      $('main .wrap').innerHTML = `<h1 class="wide text-4xl">Checkout</h1><p class="mt-6">Your bag is empty.</p><a class="btn mt-6" href="${base}/bags/">See the bags</a>`;
    } else {
      bag.innerHTML = lines.map((l) => `<li class="py-4 flex gap-4"><img src="${base}/img/${esc(l.image)}-400.webp" width="64" height="80" alt=""><div class="flex-1"><p class="font-bold">${esc(l.name)}</p><p class="text-sm">${esc(l.colour)}, ${inr(l.price)}</p>
        <form method="post" action="${base}/cart/update" class="flex items-center gap-3 mt-2"><input type="hidden" name="variant" value="${l.id}"><select name="qty" data-submit aria-label="Quantity of ${esc(l.name)}" class="field py-1 w-28">${[0, 1, 2, 3, 4, 5].map((n) => `<option value="${n}" ${n === l.qty ? 'selected' : ''}>${n || 'Remove'}</option>`).join('')}</select></form></div></li>`).join('');
      const q = quote('prepaid', '');
      Object.entries({ subtotal: inr(q.subtotal), discount: '₹0', shipping: q.shipping ? inr(q.shipping) : 'Free', total: inr(q.total) }).forEach(([k, v]) => { $(`[data-k=${k}]`).textContent = v; });
      $$('aside > p').forEach((p) => p.remove());
      const save = $('[name=method][value=prepaid] + span span');
      if (save) save.textContent = `Save ${inr(Math.floor(q.subtotal * 0.05))} with code PREPAID5`;
    }
  }

  /* ---------- After the order ---------- */
  const view = $('[data-view]');
  if (!view) return;
  const id = new URLSearchParams(window.location.search).get('o');
  const o = order(id);
  if (!o) {
    view.innerHTML = `<div class="wrap pt-12"><h1 class="wide text-4xl">No order here</h1><p class="mt-4">This demo keeps orders only in the browser that placed them.</p><a class="btn mt-6" href="${base}/bags/">See the bags</a></div>`;
    return;
  }
  const items = o.lines.map((l) => `<li>${l.qty} × ${esc(l.name)}, ${esc(l.colour)}</li>`).join('');
  const box = () => `<div class="bg-white p-6 mt-8"><p>Order <b>${o.id}</b></p><ul class="mt-3">${items}</ul><p class="mt-3 font-bold">${inr(o.total)}, ${o.paid ? 'paid online' : 'pay on delivery'}</p>${o.refunded ? `<p>${inr(o.refunded)} sent back to you</p>` : ''}</div>`;
  const follow = `${base}/order/?o=${o.id}`;
  const draw = {
    'thank-you': () => {
      const check = o.status === 'cod_verify';
      view.innerHTML = `<div class="wrap pt-10 max-w-2xl"><h1 class="wide text-4xl">${check ? 'One quick check' : 'It is yours'}</h1><p class="mt-4 text-lg">${check ? 'That address looks short, and short addresses often come back. Open your order and press confirm.' : 'The stock is set aside for you. Open your order to play the rest of the journey.'}</p>${box()}
        <div class="flex flex-wrap gap-3 mt-8"><a class="btn" href="${follow}">Follow this order</a><a class="btn btn-line" href="${base}/bags/">Keep looking</a></div></div>`;
    },
    order: () => {
      const r = o.ret;
      const heads = { cod_verify: 'Please confirm your order', confirmed: 'We are packing your order', shipped: { ndr: o.retry ? 'A new attempt is booked' : 'We missed you', returning: 'Your parcel is coming back to us', out: 'Arriving today' }[o.parcel] ?? 'Your parcel is on its way', delivered: 'Delivered', rto: 'This parcel came back to us', cancelled: o.paid ? 'Cancelled, and refunded' : 'This order is cancelled', returned: 'Returned and refunded' };
      const words = { booked: 'Handed to the courier', moving: 'Moving towards you', out: 'Out for delivery today', ndr: 'Delivery was tried', retry: 'New attempt booked', delivered: 'Delivered', returning: 'On its way back to us', rto: 'Back in our warehouse', return: 'Your return', cancelled: 'Cancelled', refund: 'Refund sent' };
      const on = ['confirmed', 'shipped', 'delivered'].indexOf(o.status);
      // What the shop, the courier and the warehouse could do next. In the real app these are webhooks and dashboard buttons.
      const next = [
        o.status === 'confirmed' && ['ship', 'Shop: book the courier'],
        o.status === 'shipped' && ['booked', 'moving', 'out'].includes(o.parcel) && ['deliver', 'Courier: delivered'],
        o.status === 'shipped' && ['booked', 'moving', 'out'].includes(o.parcel) && ['ndr', 'Courier: nobody was home'],
        o.status === 'shipped' && o.parcel === 'ndr' && o.retry && ['deliver', 'Courier: delivered this time'],
        o.status === 'shipped' && o.parcel === 'ndr' && ['returning', 'Courier: send it back'],
        o.parcel === 'returning' && o.status === 'shipped' && ['rto', 'Warehouse: the parcel is back'],
        r === 'requested' && ['pickup', 'Shop: approve the return'],
        r === 'pickup' && ['refund', 'Warehouse: bag checked, refund'],
      ].filter(Boolean);
      const days = [1, 2, 3, 4].map((n) => new Date(Date.now() + n * 864e5)).filter((d) => d.getDay() !== 0);
      view.innerHTML = `<div class="wrap pt-10 max-w-3xl"><h1 class="wide text-4xl">${heads[o.status]}</h1>
        ${o.awb && o.status === 'shipped' ? `<p class="text-lg mt-3">Expected by ${day(o.days)} with Surface Saver. Parcel number ${o.awb}.</p>` : ''}
        ${on >= 0 ? `<ol class="steps">${['Confirmed', 'On its way', 'Delivered'].map((s, i) => `<li class="${i <= on ? 'done' : ''}">${s}</li>`).join('')}</ol>` : ''}
        ${next.length ? `<section class="bg-ink text-white p-6 mt-8"><h2 class="font-bold text-lg">Play the next step</h2><p class="mt-1 text-white/75">In the real shop this comes from the courier or the dashboard.</p><div class="flex flex-wrap gap-3 mt-4">${next.map(([k, t]) => `<button class="btn bg-cobalt" data-do="${k}">${t}</button>`).join('')}</div></section>` : ''}
        ${o.log.length ? `<ul class="mt-8 grid gap-3">${o.log.map((e) => `<li class="flex gap-4"><time class="w-28 shrink-0 tabular-nums">${new Date(e.at).toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' })}</time><span><b>${words[e.state]}</b>${e.note ? `. ${esc(e.note)}` : ''}</span></li>`).join('')}</ul>` : ''}
        ${box()}
        ${o.parcel === 'ndr' && o.status === 'shipped' && !o.retry ? `<section class="bg-white p-6 mt-8"><h2 class="wide text-2xl">When should we try again?</h2><div class="flex flex-wrap gap-2 mt-4">${days.map((d) => { const t = d.toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' }); return `<button class="btn btn-line" data-day="${t}">${t}</button>`; }).join('')}</div></section>` : ''}
        ${r ? `<p class="bg-white p-6 mt-4"><b>Return: ${{ requested: 'we are looking at it', pickup: 'pickup booked', done: 'refunded' }[r]}</b></p>` : ''}
        <div class="flex flex-wrap gap-3 mt-8">
        ${o.status === 'cod_verify' ? '<button class="btn" data-do="confirm">Yes, I want this order</button>' : ''}
        ${['cod_verify', 'confirmed'].includes(o.status) ? '<button class="btn btn-line" data-do="cancel">Cancel order</button>' : ''}
        ${o.status === 'delivered' && !r ? `<a class="btn btn-line" href="${base}/return/?o=${o.id}">Return something</a>` : ''}</div></div>`;
      const moves = {
        confirm: [{ status: 'confirmed' }], cancel: [{ status: 'cancelled', refunded: o.paid ? o.total : 0 }, 'cancelled'],
        ship: [{ status: 'shipped', parcel: 'booked', awb: `DEMO${o.id.slice(0, 8).toUpperCase()}` }, 'booked', 'Surface Saver was the cheapest good courier'],
        deliver: [{ status: 'delivered', parcel: 'delivered' }, 'delivered'],
        ndr: [{ parcel: 'ndr', retry: false }, 'ndr', 'Nobody was home'],
        returning: [{ parcel: 'returning' }, 'returning', 'Stock is not back on sale yet'],
        rto: [{ status: 'rto', refunded: o.paid ? o.total : 0 }, 'rto', o.paid ? 'Back on sale, and your money is on its way' : 'Back on sale'],
        pickup: [{ ret: 'pickup' }, 'return', 'Pickup booked'],
        refund: [{ ret: 'done', status: 'returned', refunded: o.total - o.shipping }, 'refund', 'Checked, back on sale and refunded'],
      };
      $$('[data-do]', view).forEach((b) => b.addEventListener('click', () => { change(o.id, ...moves[b.dataset.do]); Object.assign(o, order(o.id)); draw.order(); window.scrollTo({ top: 0 }); }));
      $$('[data-day]', view).forEach((b) => b.addEventListener('click', () => { change(o.id, { retry: true }, 'retry', b.dataset.day); Object.assign(o, order(o.id)); draw.order(); }));
    },
    return: () => {
      if (o.status !== 'delivered' || o.ret) { window.location.replace(follow); return; }
      view.innerHTML = `<form class="wrap pt-10 max-w-2xl grid gap-6" data-ret><h1 class="wide text-4xl">Return something</h1><p>A courier collects it from your door for free. The refund starts once we have checked the bag.</p><ul class="bg-white p-6">${items}</ul>
        <label class="lab">Why?<select class="field" name="reason" required><option value="">Pick one</option>${Object.entries(SHOP.reasons).map(([k, t]) => `<option value="${k}">${esc(t)}</option>`).join('')}</select></label><button class="btn justify-self-start">Ask for a pickup</button></form>`;
      $('[data-ret]').addEventListener('submit', (e) => { e.preventDefault(); change(o.id, { ret: 'requested' }, 'return', SHOP.reasons[e.target.reason.value]); window.location.assign(follow); });
    },
  };
  draw[view.dataset.view]();
})();
