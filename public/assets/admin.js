const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
const inr = (paise) => '₹' + Math.round(paise / 100).toLocaleString('en-IN');
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

$('[data-menu]')?.addEventListener('click', (event) => {
  const open = $('.side').classList.toggle('open');
  event.target.setAttribute('aria-expanded', open);
});
/* Anything that cannot be undone needs a second press. */
$$('button[data-sure]').forEach((button) => button.addEventListener('click', (event) => {
  if (button.dataset.armed) return;
  event.preventDefault();
  const label = button.textContent;
  button.dataset.armed = '1';
  button.textContent = button.dataset.sure;
  setTimeout(() => { delete button.dataset.armed; button.textContent = label; }, 5000);
}));

const live = $('[data-live]');
if (live) {
  let data = JSON.parse(live.dataset.live);
  let known = null;
  const tip = document.createElement('div');
  tip.className = 'tip';
  document.body.append(tip);
  const set = (name, text) => { const el = $(`[data-n=${name}]`); if (el) el.textContent = text; };

  const roll = (name, to, format) => {
    const el = $(`[data-n=${name}]`);
    const from = Number(el.dataset.now ?? 0);
    el.dataset.now = to;
    if (calm || from === to) { el.textContent = format(to); return; }
    const start = performance.now();
    const frame = (t) => {
      const k = Math.min(1, (t - start) / 900);
      el.textContent = format(from + (to - from) * (1 - (1 - k) ** 4));
      if (k < 1) requestAnimationFrame(frame);
    };
    requestAnimationFrame(frame);
  };

  const chart = () => {
    const svg = $('[data-chart=daily]');
    const W = svg.clientWidth;
    const H = svg.clientHeight;
    const rows = data.daily;
    const top = Math.max(...rows.map((d) => d.sales), 100);
    const step = W / rows.length;
    const y = (v) => H - 26 - (v / top) * (H - 52);
    const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
    const peak = rows.reduce((a, b) => (b.sales > a.sales ? b : a));
    svg.innerHTML = `<line x1="0" x2="${W}" y1="${H - 26}" y2="${H - 26}" stroke="#ffffff66"/>${rows.map((d, i) => {
      const h = Math.max(d.sales ? 2 : 0, H - 26 - y(d.sales));
      const w = Math.max(2, step - 3);
      const r = Math.min(4, w / 2, h);
      const x = i * step;
      return `<g data-i="${i}"><rect x="${x}" y="0" width="${step}" height="${H}" fill="transparent"/><path d="M${x} ${H - 26}v${-(h - r)}q0 ${-r} ${r} ${-r}h${w - 2 * r}q${r} 0 ${r} ${r}v${h - r}z" fill="#fff" opacity="${i >= rows.length - 7 ? 1 : 0.5}"/></g>`;
    }).join('')}<text x="0" y="${H - 6}">${day(rows[0].day)}</text><text x="${W}" y="${H - 6}" text-anchor="end">today</text>
    <text x="${Math.min(W - 40, Math.max(40, (rows.indexOf(peak) + 0.5) * step))}" y="${y(peak.sales) - 8}" text-anchor="middle">${inr(peak.sales)}</text>`;
    $$('g', svg).forEach((g) => {
      const d = rows[g.dataset.i];
      g.addEventListener('pointermove', (e) => {
        tip.textContent = `${day(d.day)}: ${inr(d.sales)} from ${d.orders} ${d.orders === 1 ? 'order' : 'orders'}`;
        tip.style.opacity = 1;
        tip.style.left = `${Math.min(window.innerWidth - tip.offsetWidth - 8, e.clientX + 12)}px`;
        tip.style.top = `${e.clientY - 44}px`;
      });
      g.addEventListener('pointerleave', () => { tip.style.opacity = 0; });
    });
  };

  const widths = (root) => requestAnimationFrame(() => $$('[data-w]', root).forEach((el) => { el.style[el.dataset.p ?? 'width'] = `${el.dataset.w}%`; }));
  const fill = (name, html) => { const box = $(`[data-list=${name}]`); box.innerHTML = html; widths(box); };
  const statuses = { confirmed: 'To ship', cod_verify: 'Needs a yes', awaiting_payment: 'Paying now', shipped: 'On the way', delivered: 'Delivered', rto: 'Came back', refund_due: 'Refunding', refunded: 'Refunded', cancelled: 'Cancelled', expired: 'Not finished' };

  const render = () => {
    const w = data.week;
    roll('sales', w.sales, inr);
    set('orders', w.orders);
    set('average', inr(w.average));
    set('cod', w.orders ? `${Math.round((w.cod / w.orders) * 100)}%` : '0%');
    set('change', w.change === null ? 'No earlier week to compare with' : `${w.change >= 0 ? 'Up' : 'Down'} ${Math.abs(Math.round(w.change * 100))}% on the week before`);
    set('gap', `${(data.gap.value * 100).toFixed(1)}% missing`);
    set('gapText', data.gap.ok ? `Yes. GA4 has ${data.gap.ga4} of ${data.gap.site} orders, inside the 5% limit.` : `Not yet. GA4 has ${data.gap.ga4} of ${data.gap.site} orders, outside the 5% limit. Do not judge ads on it.`);
    chart();
    fill('attention', data.attention.map((a) => `<li><a href="${esc(a.href)}"><b>${esc(a.title)}</b><span>${esc(a.detail)}</span></a></li>`).join('') || '<li class="calm">Nothing is waiting for you.</li>');
    const lead = 49;
    const scale = 90;
    fill('stock', data.stock.map((s) => `<div class="run ${s.days !== null && s.days < lead ? 'low' : ''}"><span>${esc(s.name)}, ${esc(s.colour)}</span><div class="track"><div class="fill" data-w="${s.free <= 0 || s.days === null ? 0 : Math.min(100, (s.days / scale) * 100)}"></div><div class="mark" data-w="${(lead / scale) * 100}" data-p="left"></div></div><span>${s.free <= 0 ? 'Sold out' : s.days === null ? `${s.free} units, no recent sales` : `${s.days > scale ? `${scale}+` : s.days} days, ${s.free} units`}</span></div>`).join(''));
    const first = data.funnel[0].hits || 1;
    fill('funnel', data.funnel.map((f, i) => `<div class="bar"><p><span>${esc(f.label)}</span><b>${f.hits.toLocaleString('en-IN')}</b></p><div><i data-w="${Math.min(100, (f.hits / first) * 100)}"></i></div>${i ? `<small>${data.funnel[i - 1].hits ? Math.round((f.hits / data.funnel[i - 1].hits) * 100) : 0}% of the step before</small>` : ''}</div>`).join(''));
    const best = Math.max(...data.sources.map((s) => Number(s.sales)), 1);
    fill('sources', data.sources.slice(0, 6).map((s) => `<div class="bar"><p><span>${esc(s.source[0].toUpperCase() + s.source.slice(1))}</span><b>${inr(s.sales)}</b></p><div><i data-w="${(s.sales / best) * 100}"></i></div></div>`).join('') || '<p>No sales yet.</p>');
    const shown = { LCP: ['Main picture appears', 2500, (v) => `${(v / 1000).toFixed(1)} s`], INP: ['Response to a tap', 200, (v) => `${Math.round(v)} ms`], CLS: ['Page jumping', 0.1, (v) => v.toFixed(3)] };
    fill('vitals', Object.entries(shown).map(([m, [label, limit, format]]) => {
      const v = data.vitals[m].mobile;
      return v.visits ? `<div class="gauge"><p><span>${label}</span><b>${format(v.value)}</b></p><div><i data-w="${Math.min(100, (v.value / (limit * 2)) * 100)}" data-p="left"></i></div><small class="hint">${v.ok ? 'Good' : 'Too slow'}. Limit ${format(limit)}</small></div>` : `<div class="gauge"><p><span>${label}</span><span>no visits yet</span></p></div>`;
    }).join(''));
    fill('latest', data.latest.map((o) => `<li class="${known && !known.has(o.public_id) ? 'new' : ''}"><a href="/admin/orders/${esc(o.public_id)}">${esc(o.name)}</a><span class="tag s-${esc(o.status)}">${esc(statuses[o.status] ?? o.status)}</span><b>${inr(o.total)}</b></li>`).join(''));
    known = new Set(data.latest.map((o) => o.public_id));
  };
  render();
  let size;
  new ResizeObserver(() => { clearTimeout(size); size = setTimeout(chart, 120); }).observe($('[data-chart=daily]'));
  setInterval(async () => {
    if (document.hidden) return;
    const pulse = $('[data-pulse]');
    try {
      const response = await fetch('/admin/live', { headers: { Accept: 'application/json' } });
      if (response.status === 401) { window.location.assign('/admin/login'); return; }
      const next = await response.json();
      const changed = JSON.stringify(next) !== JSON.stringify(data);
      data = next;
      if (changed) render();
      pulse.classList.remove('off');
      pulse.textContent = `Updated at ${new Date().toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' })}`;
    } catch {
      pulse.classList.add('off');
      pulse.textContent = 'Connection lost. Trying again.';
    }
  }, 20000);
}
