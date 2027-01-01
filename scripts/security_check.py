"""Attacks your own running copy of the shop and reports what got through. Use it only on a site you own.
python3 scripts/security_check.py http://localhost:8080"""
import json, re, sys
from http.cookiejar import CookieJar
from urllib import error, parse, request

BASE = sys.argv[1].rstrip('/'); failed = 0

class NoRedirect(request.HTTPRedirectHandler):
    def redirect_request(self, *a): return None

def client():
    jar = CookieJar(); return request.build_opener(NoRedirect, request.HTTPCookieProcessor(jar)), jar

def call(c, path, data=None, headers=None):
    body = parse.urlencode(data).encode() if isinstance(data, dict) else data
    try: r = c[0].open(request.Request(BASE + path, body, headers or {}))
    except error.HTTPError as e: r = e
    return r.status if hasattr(r, 'status') else r.code, r.read().decode('utf8', 'replace'), r.headers

def check(name, ok, note=''):
    global failed; failed += not ok; print(('ok    ' if ok else 'FAIL  ') + name + (f'  ({note})' if note and not ok else ''))

c = client(); code, html, h = call(c, '/p/ridge-24'); csrf = re.search(r'name="csrf" value="(\w+)"', html)[1]; csp = h['Content-Security-Policy']
check('Security policy blocks unknown inline scripts', "'unsafe-inline'" not in csp and "'unsafe-eval'" not in csp)
check('Page cannot be framed by another site', "frame-ancestors 'none'" in csp)
check('File types are not guessed', h['X-Content-Type-Options'] == 'nosniff')
check('Server does not name its version', not h['X-Powered-By'])
cookie = ' '.join(h.get_all('Set-Cookie') or []).lower()
check('Session cookie is hidden from scripts', 'httponly' in cookie and 'samesite=lax' in cookie)
if BASE.startswith('https'): check('HTTPS is forced', bool(h['Strict-Transport-Security']) and 'secure' in cookie)

check('Form without a token is refused', call(c, '/cart/add', {'variant': 1, 'qty': 1})[0] == 419)
check('Token from another visitor is refused', call(client(), '/cart/add', {'variant': 1, 'qty': 1, 'csrf': csrf})[0] == 419)
for path in ('/admin', '/admin/orders', '/admin/export?what=customers', '/admin/live', '/admin/security'):
    code, body, h2 = call(client(), path); check(f'{path} needs a sign-in', code in (302, 303, 401) and 'example.com' not in body)
for path in ('/.env', '/../.env', '/composer.json', '/var/log/', '/database/seed.php', '/.git/config', '/%2e%2e/.env'):
    code, body, _ = call(client(), path); check(f'{path} is not served', 'DB_PASS' not in body and code in (400, 403, 404), code)

attack = "' OR '1'='1' -- "; c = client(); _, html, _ = call(c, '/track'); t = re.search(r'name="csrf" value="(\w+)"', html)[1]
code, body, _ = call(c, '/track', {'csrf': t, 'order': attack, 'phone': '9876543210'}); check('SQL injection in order search', code == 404 and 'SQL' not in body)
for p in ("/p/ridge-24?v=" + parse.quote(attack), '/p/' + parse.quote("x' UNION SELECT 1")): code, body, _ = call(client(), p); check(f'SQL injection in the address {p[:22]}', code in (200, 404) and 'SQLSTATE' not in body)
code, body, _ = call(client(), '/p/ridge-24?v=' + parse.quote('"><script>alert(1)</script>') + '&utm_source=' + parse.quote('<script>')); check('Script in the address is not echoed', '<script>alert(1)' not in body)
for p in ('/thank-you/0123456789abcdef', '/track/0123456789abcdef', '/track/0123456789abcdef?k=' + '0' * 32, '/pay/0123456789abcdef'): check(f"{p[:28]} does not open someone else's order", call(client(), p)[0] in (301, 302, 303))
code, _, h3 = call(client(), '/product.php?slug=' + parse.quote('//evil.example')); check('Old links cannot send buyers to another site', code == 404 and 'evil' not in str(h3['Location']))
check('Payment message without a signature', call(client(), '/webhooks/razorpay', b'{"event":"payment.captured"}', {'Content-Type': 'application/json'})[0] == 400)
check('Courier message without a key', call(client(), '/webhooks/courier', b'{"awb":"x","state":"delivered"}', {'Content-Type': 'application/json'})[0] == 401)

c = client(); _, html, _ = call(c, '/p/ridge-24'); t = re.search(r'name="csrf" value="(\w+)"', html)[1]; v = re.search(r'name="variant" value="(\d+)"', html)[1]
call(c, '/cart/add', {'csrf': t, 'variant': v, 'qty': 1, 'price': 1}); code, body, _ = call(c, '/checkout/quote', {'csrf': t, 'method': 'prepaid', 'coupon': '', 'total': 100, 'price': 1}); check('Buyer cannot set the price', json.loads(body)['total'] == 219900, body[:80])
call(c, '/cart/add', {'csrf': t, 'variant': v, 'qty': -5}); code, body, _ = call(c, '/checkout/quote', {'csrf': t, 'method': 'prepaid', 'coupon': ''}); check('Negative quantity is ignored', json.loads(body)['total'] >= 219900)
code, body, _ = call(c, '/pay/callback', {'csrf': t, 'razorpay_order_id': 'order_x', 'razorpay_payment_id': 'pay_x', 'razorpay_signature': 'f' * 64}); check('Forged payment is refused', code == 400)
c = client(); _, html, _ = call(c, '/admin/login'); t = re.search(r'name="csrf" value="(\w+)"', html)[1]
codes = [call(c, '/admin/login', {'csrf': t, 'email': f'guess{i}@example.com', 'password': 'x'})[0] for i in range(10)]; check('Password guessing is stopped', 429 in codes, codes)
print(f'\n{failed} problem(s) found' if failed else '\nNothing got through.'); sys.exit(failed > 0)
