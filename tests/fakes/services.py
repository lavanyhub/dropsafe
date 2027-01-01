"""Stand-ins for Claude and Amazon, so the real client code can be run from end to end without accounts.
python3 tests/fakes/services.py 9099   then point ANTHROPIC_BASE_URL, AMAZON_API_URL and AMAZON_AUTH_URL at it."""
import json, sys
from http.server import BaseHTTPRequestHandler, HTTPServer

stock, asked = {}, []

class Fake(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def reply(self, data, code=200):
        body = json.dumps(data).encode(); self.send_response(code); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(body))); self.end_headers(); self.wfile.write(body)
    def body(self): return json.loads(self.rfile.read(int(self.headers.get('Content-Length', 0))) or '{}')
    def do_GET(self):
        if self.path == '/seen': return self.reply(dict(stock=stock, asked=asked))
        if self.path.startswith('/orders/2026-01-01/orders'):
            if self.headers.get('x-amz-access-token') != 'token-1': return self.reply({}, 403)
            second = 'paginationToken=page-2' in self.path
            order = lambda i, status, sku, q: dict(orderId=f'403-000000{i}-1', fulfillment=dict(fulfillmentStatus=status, fulfilledBy='MERCHANT'), proceeds=dict(grandTotal=dict(amount='2199.00', currencyCode='INR')), orderItems=[dict(orderItemId='1', quantityOrdered=q, product=dict(sellerSku=sku))])
            return self.reply(dict(orders=[order(3, 'UNSHIPPED', 'NOT-OURS', 1)] if second else [order(1, 'UNSHIPPED', 'RIDGE-24-COBALT', 2), order(2, 'PENDING', 'RIDGE-24-COBALT', 1)], pagination={} if second else dict(nextToken='page-2')))
        self.reply({}, 404)
    def do_PATCH(self):
        b = self.body(); stock[self.path.split('/')[-1].split('?')[0]] = b['patches'][0]['value'][0]['quantity']; self.reply(dict(status='ACCEPTED'))
    def do_POST(self):
        b = self.body()
        if self.path == '/token': return self.reply(dict(access_token='token-1', expires_in=3600))
        if self.path == '/v1/messages':
            if self.headers.get('x-api-key') != 'test-key' or not self.headers.get('anthropic-version'): return self.reply({}, 401)
            asked.append(len(json.dumps(b))); turn = len(b['messages'])
            # Every tool_use must come back with its own tool_result, as the real API demands.
            if turn > 1:
                want = [c['id'] for c in b['messages'][-2]['content'] if c['type'] == 'tool_use']; got = [c['tool_use_id'] for c in b['messages'][-1]['content']]
                if want != got or any(not isinstance(c['input'], dict) for c in b['messages'][-2]['content'] if c['type'] == 'tool_use'): return self.reply(dict(error='tool_result mismatch'), 400)
            use = lambda i, n, x: dict(type='tool_use', id=f'toolu_{turn}_{i}', name=n, input=x)
            if turn == 1: content = [dict(type='text', text='Looking.'), use(1, 'sales', {}), use(2, 'stock', {})]
            elif turn == 3: content = [use(1, 'propose', dict(kind='pause_coupon', target='FIRST200', reason='Costs more than it brings in.')), use(2, 'propose', dict(kind='wipe_database', target='all', reason='no'))]
            else: content = [dict(type='text', text='Sales are steady. Pause FIRST200 first.')]
            return self.reply(dict(id='msg', role='assistant', content=content, stop_reason='end_turn' if turn > 3 else 'tool_use'))
        self.reply({}, 404)

HTTPServer(('127.0.0.1', int(sys.argv[1])), Fake).serve_forever()
