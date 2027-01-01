"""Stand-ins for Claude, Amazon, Flipkart, Shiprocket and Notion, so the real client code can be run from end to end without accounts.
python3 tests/fakes/services.py 9099   then point ANTHROPIC_BASE_URL, AMAZON_API_URL and AMAZON_AUTH_URL at it."""
import json, sys
from http.server import BaseHTTPRequestHandler, HTTPServer

stock, asked, notion, parcels = {}, [], {}, []

class Fake(BaseHTTPRequestHandler):
    def log_message(self, *a): pass
    def reply(self, data, code=200):
        body = json.dumps(data).encode(); self.send_response(code); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(body))); self.end_headers(); self.wfile.write(body)
    def body(self): return json.loads(self.rfile.read(int(self.headers.get('Content-Length', 0))) or '{}')
    def do_GET(self):
        if self.path == '/seen': return self.reply(dict(stock=stock, asked=asked, notion=notion, parcels=parcels))
        if self.path.startswith('/orders/2026-01-01/orders'):
            if self.headers.get('x-amz-access-token') != 'token-1': return self.reply({}, 403)
            second = 'paginationToken=page-2' in self.path
            order = lambda i, status, sku, q: dict(orderId=f'403-000000{i}-1', fulfillment=dict(fulfillmentStatus=status, fulfilledBy='MERCHANT'), proceeds=dict(grandTotal=dict(amount='2199.00', currencyCode='INR')), orderItems=[dict(orderItemId='1', quantityOrdered=q, product=dict(sellerSku=sku))])
            return self.reply(dict(orders=[order(3, 'UNSHIPPED', 'NOT-OURS', 1)] if second else [order(1, 'UNSHIPPED', 'RIDGE-24-COBALT', 2), order(2, 'PENDING', 'RIDGE-24-COBALT', 1)], pagination={} if second else dict(nextToken='page-2')))
        if self.path.startswith('/oauth-service/oauth/token'):
            import base64
            good = self.headers.get('Authorization') == 'Basic ' + base64.b64encode(b'app:secret').decode() and 'scope=Seller_Api' in self.path
            return self.reply(dict(access_token='fk-1', expires_in=3330779), 200 if good else 401)
        if self.path.startswith('/sellers/v3/shipments'):
            if self.headers.get('Authorization') != 'Bearer fk-1': return self.reply({}, 401)
            line = lambda o, s: dict(orderItems=[dict(orderId=o, orderItemId=o + '-1', sku='LOOP-6-GRAPHITE', quantity=1, status=s, priceComponents=dict(totalPrice=1499.0))])
            if 'orderIds=' in self.path: return self.reply(dict(shipments=[line(o, 'SHIPPED') for o in self.path.split('orderIds=')[1].split('%2C')]))
            return self.reply(dict(shipments=[line('OD2', 'PACKED')], hasMore=False))
        if self.path.startswith('/ship/'):
            if self.headers.get('Authorization') != 'Bearer sr-1': return self.reply({}, 401)
            if 'serviceability' in self.path: return self.reply(dict(data=dict(available_courier_companies=[dict(courier_company_id=7, courier_name='Fake Road', rate=61.5, estimated_delivery_days='3', cod=1, rating=4.4)])))
            return self.reply(dict(tracking_data=dict(shipment_status=17)))
        self.reply({}, 404)
    def do_PATCH(self):
        b = self.body(); stock[self.path.split('/')[-1].split('?')[0]] = b['patches'][0]['value'][0]['quantity']; self.reply(dict(status='ACCEPTED'))
    def do_POST(self):
        b = self.body()
        if self.path == '/token': return self.reply(dict(access_token='token-1', expires_in=3600))
        if self.path == '/sellers/v3/shipments/filter/':
            if b['filter']['type'] != 'preDispatch' or not b['filter']['states'] or b['pagination']['pageSize'] > 20: return self.reply({}, 400)
            return self.reply(dict(shipments=[dict(orderItems=[dict(orderId='OD1', orderItemId='OD1-1', sku='LOOP-6-GRAPHITE', quantity=2, status='APPROVED', priceComponents=dict(totalPrice=2998.0))])], hasMore=True, nextPageUrl='https://somewhere-else.example/sellers/v3/shipments/filter/?page=2'))
        if self.path == '/sellers/listings/v3/update/inventory':
            if len(b) > 10 or any(len(v['product_id']) < 13 for v in b.values()): return self.reply({}, 400)
            for sku, v in b.items(): stock['fk:' + sku] = v['locations'][0]['inventory']
            return self.reply({sku: dict(status='success') for sku in b})
        if self.path == '/ship/auth/login': return self.reply(dict(token='sr-1'))
        if self.path.startswith('/ship/'):
            need = dict(adhoc=['billing_city', 'billing_state', 'billing_pincode', 'billing_phone'], **{'return': ['pickup_city', 'pickup_state', 'shipping_city', 'shipping_phone', 'shipping_address']}).get(self.path.split('/')[-1], [])
            if self.headers.get('Authorization') != 'Bearer sr-1' or any(not b.get(k) for k in need): return self.reply(dict(missing=need), 422)
            parcels.append([self.path[5:], b]); n = len(parcels)
            return self.reply(dict(response=dict(data=dict(awb_code=f'SR{n}'))) if self.path.endswith('/awb') else dict(shipment_id=n))
        if self.path.startswith('/notion/'):
            if self.headers.get('Notion-Version') != '2025-09-03': return self.reply({}, 400)
            if self.path.endswith('/query'): return self.reply(dict(results=[1] if b['filter']['rich_text']['equals'] in notion else []))
            notion[b['properties']['Key']['rich_text'][0]['text']['content']] = b['properties']['Name']['title'][0]['text']['content']; return self.reply(dict(id='page'))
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
