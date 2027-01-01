const $ = (selector, root = document) => root.querySelector(selector);
const inr = (paise) => '₹' + (paise / 100).toLocaleString('en-IN');
const csrf = () => $('[name=csrf]')?.value ?? '';

const post = async (url, data) => {
  const body = data instanceof FormData ? data : new URLSearchParams(data);
  const response = await fetch(url, { method: 'POST', body, headers: { 'X-CSRF-Token': csrf() } });
  return { ok: response.ok, data: await response.json() };
};

const toast = (text) => {
  const box = $('[data-toast]');
  box.textContent = text;
  box.classList.add('on');
  setTimeout(() => box.classList.remove('on'), 3500);
};

$('[data-add]')?.addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = $('button', event.target);
  button.disabled = true;
  const { ok, data } = await post('/cart/add', new FormData(event.target));
  button.disabled = false;
  toast(ok ? 'Added to your bag.' : data.error);
  if (ok) {
    $('[data-count]').textContent = data.count;
    window.dataLayer.push({ ecommerce: null }, data.event);
  }
});

document.querySelectorAll('[data-submit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));

const order = $('#order');
if (order) {
  const refresh = async () => {
    const { ok, data } = await post('/checkout/quote', { method: new FormData(order).get('method'), coupon: order.coupon.value });
    if (!ok) return;
    const text = { subtotal: inr(data.subtotal), discount: '−' + inr(data.discount), shipping: data.shipping ? inr(data.shipping) : 'Free', total: inr(data.total) };
    Object.entries(text).forEach(([key, value]) => { $(`[data-k=${key}]`).textContent = value; });
    $('[data-coupon]').textContent = data.coupon_error ?? (data.discount ? 'Code applied.' : '');
  };
  order.coupon.addEventListener('change', refresh);
  order.querySelectorAll('[name=method]').forEach((radio) => radio.addEventListener('change', refresh));
  order.addEventListener('submit', () => { $('[data-pay]').disabled = true; });
}

const pay = $('[data-pay-page]');
if (pay) {
  const tick = () => {
    const left = Math.max(0, pay.dataset.until - Math.floor(Date.now() / 1000));
    $('[data-timer]').textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
  };
  tick();
  setInterval(tick, 1000);
  const finish = (result) => {
    const form = $('[data-callback]');
    Object.entries(result).forEach(([key, value]) => { if (form[key]) form[key].value = value; });
    form.submit();
  };
  pay.querySelectorAll('[data-sim]').forEach((button) => button.addEventListener('click', async () => {
    const { data } = await post('/simulate', { order_id: pay.dataset.order, mode: button.dataset.sim });
    if (button.dataset.sim === 'paid') return finish(data);
    $('[data-sim-out]').textContent = `The browser never came back. Webhook 1: ${data.first}. Webhook 2, a repeat: ${data.second}. The order is safe.`;
    return undefined;
  }));
  $('[data-razorpay]')?.addEventListener('click', () => new window.Razorpay({
    key: pay.dataset.key, amount: pay.dataset.amount, currency: 'INR', name: 'Nomara', order_id: pay.dataset.order, handler: finish,
  }).open());
}
