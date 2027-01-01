"""One row per real order, using only what the shop knows at the moment the order is placed."""
import sys
from pathlib import Path

import numpy as np
import pandas as pd

NUMBERS = ['promised_days', 'distance_km', 'same_state', 'weight_kg', 'volume_l', 'price', 'freight', 'items', 'sellers',
           'month', 'weekday', 'seller_orders', 'seller_late', 'route_late', 'recent_late', 'seller_handling']


def orders(folder):
    d = Path(folder)
    read = lambda name, **k: pd.read_csv(d / f'olist_{name}_dataset.csv', **k)
    times = ['order_purchase_timestamp', 'order_approved_at', 'order_delivered_carrier_date', 'order_delivered_customer_date', 'order_estimated_delivery_date']
    o = read('orders', parse_dates=times)
    o.columns = ['id', 'customer_id', 'status', 'placed', 'approved', 'handed', 'delivered', 'promised']
    c = read('customers')[['customer_id', 'customer_zip_code_prefix', 'customer_state']]
    c.columns = ['customer_id', 'zip', 'state']
    s = read('sellers')[['seller_id', 'seller_zip_code_prefix', 'seller_state']]
    s.columns = ['seller_id', 'seller_zip', 'seller_state']
    p = read('products')
    words = pd.read_csv(d / 'product_category_name_translation.csv', encoding='utf-8-sig').set_index('product_category_name').iloc[:, 0]
    p['category'] = p.product_category_name.map(words).fillna('other').str.replace('_', ' ')
    p['volume_l'] = p.product_length_cm * p.product_height_cm * p.product_width_cm / 1000
    i = read('order_items').merge(p[['product_id', 'category', 'product_weight_g', 'volume_l']], how='left').merge(s, how='left').sort_values(['order_id', 'price'], ascending=[True, False])
    items = i.groupby('order_id').agg(price=('price', 'sum'), freight=('freight_value', 'sum'), items=('price', 'size'), sellers=('seller_id', 'nunique'),
                                      weight_kg=('product_weight_g', lambda w: w.sum() / 1000), volume_l=('volume_l', 'sum'),
                                      seller_id=('seller_id', 'first'), seller_zip=('seller_zip', 'first'), seller_state=('seller_state', 'first'), category=('category', 'first'))
    pay = read('order_payments')
    paid = pay.groupby('order_id').payment_value.sum().rename('paid')
    how = pay.sort_values('payment_value', ascending=False).drop_duplicates('order_id').set_index('order_id').payment_type.rename('method')
    stars = read('order_reviews').drop_duplicates('order_id', keep='last').set_index('order_id').review_score.rename('stars')
    o = o.merge(c, how='left').join(items, on='id').join(paid, on='id').join(how, on='id').join(stars, on='id')

    g = read('geolocation')
    g = g[g.geolocation_lat.between(-34, 6) & g.geolocation_lng.between(-74, -34)]  # a few points fall outside Brazil
    g = g.groupby('geolocation_zip_code_prefix')[['geolocation_lat', 'geolocation_lng']].median()
    a, b = np.radians(g.reindex(o.zip).to_numpy()), np.radians(g.reindex(o.seller_zip).to_numpy())
    h = np.sin((a[:, 0] - b[:, 0]) / 2) ** 2 + np.cos(a[:, 0]) * np.cos(b[:, 0]) * np.sin((a[:, 1] - b[:, 1]) / 2) ** 2
    o['distance_km'] = 12742 * np.arcsin(np.sqrt(h))
    o['promised_days'] = (o.promised.dt.normalize() - o.placed.dt.normalize()).dt.days
    o['same_state'] = (o.state == o.seller_state).astype(int)
    o['month'], o['weekday'] = o.placed.dt.month, o.placed.dt.weekday
    o['late'] = np.where(o.delivered.notna(), (o.delivered.dt.normalize() > o.promised.dt.normalize()).astype(float), np.nan)
    return history(o.sort_values('placed', ignore_index=True))


def history(o):
    """Track records, as they stood when each order was placed. An order counts only after its outcome is known, so the future never leaks in."""
    seen = {'all': [0, 0.0]}
    seller, route, handling, recent = {}, {}, {}, []
    known = o[o.late.notna()].assign(when=lambda d: d[['delivered', 'promised']].max(axis=1)).sort_values('when')
    queue, k, out = list(known[['when', 'seller_id', 'state', 'seller_state', 'late']].itertuples(index=False)), 0, []
    hand = o[o.handed.notna() & o.approved.notna()].sort_values('handed')
    hand_q, j = list(zip(hand.handed, hand.seller_id, ((hand.handed - hand.approved).dt.total_seconds() / 86400).clip(0, 30))), 0
    for r in o[['placed', 'seller_id', 'state', 'seller_state']].itertuples(index=False):
        while k < len(queue) and queue[k].when < r.placed:
            q = queue[k]; k += 1
            for store, key in ((seen, 'all'), (seller, q.seller_id), (route, (q.seller_state, q.state))):
                t = store.setdefault(key, [0, 0.0]); t[0] += 1; t[1] += q.late
            recent.append(q.late)
        while j < len(hand_q) and hand_q[j][0] < r.placed:
            t = handling.setdefault(hand_q[j][1], [0, 0.0]); t[0] += 1; t[1] += hand_q[j][2]; j += 1
        base = (seen['all'][1] + 3) / (seen['all'][0] + 50)
        rate = lambda t, pull: (t[1] + pull * base) / (t[0] + pull)  # few orders: stay near the average
        s, h = seller.get(r.seller_id, [0, 0.0]), handling.get(r.seller_id, [0, 0.0])
        out.append((s[0], rate(s, 20), rate(route.get((r.seller_state, r.state), [0, 0.0]), 50), (sum(recent[-1000:]) + 50 * base) / (len(recent[-1000:]) + 50), (h[1] + 2.5 * 5) / (h[0] + 5)))
    o[['seller_orders', 'seller_late', 'route_late', 'recent_late', 'seller_handling']] = out
    return o


if __name__ == '__main__':
    table = orders(sys.argv[1]); table.to_pickle(sys.argv[2]); print(table.shape, table.late.mean())
