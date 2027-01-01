"""Makes a copy of the running shop that needs no server, for GitHub Pages.

Every page is fetched from the real PHP app. Only the steps after "Add to bag" are played in the browser, by demo.js.
  python3 scripts/static_demo.py http://localhost:8080 https://lavanyhub.github.io/dropsafe site
Needs ADMIN_EMAIL and ADMIN_PASSWORD of a sample admin, for the read-only dashboard."""
import html, http.cookiejar, json, os, re, shutil, subprocess, sys, time
import urllib.error, urllib.parse, urllib.request

SHOP, SITE, OUT = sys.argv[1].rstrip('/'), sys.argv[2].rstrip('/'), sys.argv[3]
BASE = urllib.parse.urlparse(SITE).path.rstrip('/')
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
web.addheaders = [('User-Agent', 'static-demo crawler')]
CODE = 'https://github.com/lavanyhub/dropsafe'
REAL = 'https://dropsafe-nomara-production.up.railway.app'


def get(path, data=None):
    body = urllib.parse.urlencode(data).encode() if data else None
    with web.open(SHOP + path, body, timeout=30) as reply:
        return reply.read().decode(), reply.headers.get_content_type()


def place(url):
    """Where a page of the shop lives in the copy. None means it has no copy."""
    u = urllib.parse.urlparse(url)
    q = {k: v[0] for k, v in urllib.parse.parse_qs(u.query).items()}
    path = u.path.rstrip('/')
    if path in ('/admin/login', '/admin/logout', '/admin/live', '/product.php', '/join', '/unsubscribe'):
        return '/admin/' if path == '/admin/login' else None
    if path == '/admin/export':
        return f"/admin/{q.get('what', 'orders')}.csv"
    if path.startswith('/p/') and 'v' in q:
        return f"{path}/{q['v']}/"
    if path == '/admin/orders' and (q.get('status') or q.get('page')):
        return f"/admin/orders/{q.get('status', 'all').replace('_', '-')}-{q.get('page', '1')}/"
    return path + '/'


def rewrite(text, here):
    def link(m):
        name, url = m[1], html.unescape(m[2])
        if url.startswith(('#', 'mailto:', 'data:', 'otpauth:')) or (url.startswith('http') and not url.startswith(SHOP)):
            return m[0]
        full = urllib.parse.urljoin(SHOP + here, url)
        path = full[len(SHOP):] or '/'
        path, _, tail = path.partition('#')
        if path.startswith(('/img/', '/assets/')):
            new = path
        elif name == 'action':
            new = path
        else:
            new = place(path) or '/'
            if name == 'href' and new not in seen and not new.endswith('.csv'):
                seen.add(new)
                queue.append((path, new))
        return f'{name}="{html.escape(BASE + new + ("#" + tail if tail else ""))}"'
    text = re.sub(r'\b(href|src|action)="([^"]*)"', link, text)
    text = re.sub(r'((?:image)?srcset)="([^"]*)"', lambda m: f'{m[1]}="' + re.sub(r'(^|, )/', rf'\1{BASE}/', m[2]) + '"', text)
    text = text.replace('url(/assets/', f'url({BASE}/assets/')
    text = re.sub(r'name="csrf" value="[^"]*"', 'name="csrf" value="demo"', text)
    return text.replace(SHOP, SITE).replace(SHOP.replace('/', '\\/'), SITE.replace('/', '\\/'))


def save(path, text):
    file = OUT + path + ('index.html' if path.endswith('/') else '')
    os.makedirs(os.path.dirname(file), exist_ok=True)
    with open(file, 'w', encoding='utf-8') as f:
        f.write(text)


def dress(text, admin):
    """Says what this copy is, and adds the script that plays the server's part."""
    day = time.strftime('%-d %B %Y')
    if admin:
        real = any(f'<title>{t} |' in text for t in ('Real data', 'Training'))
        kind = ' of real, published orders' if real else ' with made-up sample data'
        note = (f'<p class="flash">Read-only copy{kind}, built on {day}. The buttons work in the real app. '
                f'<a href="{CODE}">See the code</a></p>')
        text = re.sub(r'(<main id="main">)', lambda m: m[1] + note, text, count=1)
        text = re.sub(r'<form method="post" action="[^"]*logout">.*?</form>', '', text, flags=re.S)
    else:
        note = (f'<p class="bg-white text-center text-sm px-4 py-2">Browser demo of a PHP and MySQL shop. Payments are pretend, and the reviews are sample data. '
                f'See <a class="underline" href="{BASE}/admin/">the dashboard</a>, <a class="underline" href="{REAL}">the real app</a> or <a class="underline" href="{CODE}">the code</a></p>')
        text = text.replace('<header class="top', note + '<header class="top', 1)
    boot = f'<script>window.DEMO={{base:{json.dumps(BASE)},admin:{json.dumps(admin)}}}</script><script src="{BASE}/demo.js" defer></script>'
    return re.sub(r'(<script src="[^"]*/assets/(?:app|admin)\.js)', lambda m: boot + m[1], text, count=1)


if os.path.exists(OUT):
    sys.exit(f'{OUT} already exists. Remove it first.')
shutil.copytree(f'{ROOT}/public/img', f'{OUT}/img')
shutil.copytree(f'{ROOT}/public/assets', f'{OUT}/assets')
for name in ('app.css', 'admin.css', 'app.js', 'admin.js'):
    with open(f'{OUT}/assets/{name}', encoding='utf-8') as f:
        text = f.read()
    with open(f'{OUT}/assets/{name}', 'w', encoding='utf-8') as f:
        f.write(text.replace('url(/assets/', f'url({BASE}/assets/').replace('`/img/spin/', f'`{BASE}/img/spin/')
                .replace('src="/img/', f'src="{BASE}/img/').replace('href="/p/', f'href="{BASE}/p/').replace("go.dataset.base ?? ''", f"go.dataset.base ?? '{BASE}'"))
data = subprocess.run(['php', f'{ROOT}/scripts/static_data.php'], capture_output=True, text=True, check=True).stdout
with open(f'{ROOT}/scripts/static_demo.js', encoding='utf-8') as f:
    save('/demo.js', f'const SHOP = {data};\n' + f.read())

seen, queue = {'/'}, [('/', '/')]
# The checkout is saved with one bag in it. demo.js swaps in the visitor's own.
page, _ = get('/p/ridge-24')
token = re.search(r'name="csrf" value="([^"]+)"', page)[1]
variant = re.search(r'name="variant" value="(\d+)"', page)[1]
get('/cart/add', {'csrf': token, 'variant': variant, 'qty': 1})
get('/admin/login')
login, _ = get('/admin/login', {'csrf': token, 'email': os.environ['ADMIN_EMAIL'], 'password': os.environ['ADMIN_PASSWORD']})
if 'Sales this week' not in login:
    sys.exit('The sample admin could not sign in.')
for extra in ('/bags', '/track', '/checkout', '/admin'):
    seen.add(extra + '/')
    queue.append((extra, extra + '/'))
pages = 0
while queue:
    path, new = queue.pop(0)
    try:
        text, kind = get(path)
    except urllib.error.HTTPError as e:
        print(f'  {e.code} {path}')
        continue
    if kind != 'text/html':
        continue
    save(new, dress(rewrite(text, path), new.startswith('/admin')))
    pages += 1
# Pages that exist only for one visitor's own order: the shop's frame, filled in by demo.js.
shell, _ = get('/track')
for name in ('thank-you', 'order', 'return'):
    body = re.sub(r'(<main id="main">).*?(</main>)', rf'\1<div data-view="{name}"></div><input type="hidden" name="csrf" value="demo">\2', shell, flags=re.S)
    save(f'/{name}/', dress(rewrite(body, '/track'), False))
missing = re.sub(r'(<main id="main">).*?(</main>)', rf'\1<div class="wrap pt-12"><h1 class="wide text-4xl">This page has moved on</h1><a class="btn mt-6" href="/">Back to the shop</a></div>\2', shell, flags=re.S)
save('/404.html', dress(rewrite(missing, '/track'), False))
for what in ('orders', 'customers'):
    save(f'/admin/{what}.csv', get(f'/admin/export?what={what}')[0])
for file in ('sitemap.xml', 'feed/google.xml'):
    save(f'/{file}', get(f'/{file}')[0].replace(SHOP, SITE))
save('/.nojekyll', '')
print(f'{pages} pages copied to {OUT}')
