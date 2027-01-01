"""Packs the real orders into one small file for the shop's database, with a fingerprint of every source file.
  python3 ml/export.py <folder with the Olist CSVs>     (after ml/train.py --test)"""
import gzip
import hashlib
import json
import subprocess
import sys
from pathlib import Path

import numpy as np
import pandas as pd

src, root = Path(sys.argv[1]), Path(__file__).resolve().parent.parent
o = pd.read_pickle('/tmp/everything.pkl')
scored = pd.read_pickle('/tmp/scored.pkl').set_index('id').score
o['test'] = o.id.isin(scored.index).astype(int)
t = lambda c: o[c].dt.strftime('%Y-%m-%d %H:%M:%S')
out = pd.DataFrame({
    'id': o.id.str[:16], 'status': o.status, 'placed': t('placed'), 'handed': t('handed'), 'delivered': t('delivered'), 'promised': o.promised.dt.strftime('%Y-%m-%d'),
    'state': o.state, 'seller_state': o.seller_state, 'category': o.category, 'price': (o.price * 100).round().astype('Int64'), 'freight': (o.freight * 100).round().astype('Int64'),
    'paid': (o.paid * 100).round().astype('Int64'), 'method': o.method, 'stars': o.stars.astype('Int64'), 'km': o.distance_km.fillna(o.distance_km.median()).round(3),
    'grams': (o.weight_kg.fillna(0) * 1000).round().astype('Int64'), 'litres': o.volume_l.fillna(0).round(4), 'route_late': o.route_late.round(6), 'recent_late': o.recent_late.round(6), 'unseen': o.test})
assert out.id.is_unique
(root / 'database/real').mkdir(exist_ok=True)
file = root / 'database/real/orders.csv.gz'
with open(file, 'wb') as raw, gzip.GzipFile(fileobj=raw, mode='wb', compresslevel=9, mtime=0, filename='') as z:
    z.write(out.to_csv(index=False).encode())
sha = lambda p: hashlib.sha256(Path(p).read_bytes()).hexdigest()
git = lambda *a: subprocess.run(['git', '-C', str(src), *a], capture_output=True, text=True).stdout.strip()
proof = {
    'commit': git('rev-parse', 'HEAD'), 'commit_date': git('log', '-1', '--format=%as'), 'packed': sha(file),
    'files': [{'name': p.name, 'rows': int(len(pd.read_csv(p))), 'bytes': p.stat().st_size, 'sha256': sha(p)} for p in sorted(src.glob('*.csv'))],
}
(root / 'resources/real_data.json').write_text(json.dumps(proof, indent=1) + '\n')
pick = o[o.test == 1].sample(40, random_state=1)
(root / 'tests/fakes/late_risk.json').write_text(json.dumps([{'id': i[:16], 'score': float(scored[i])} for i in pick.id], indent=1) + '\n')
print(file.stat().st_size, out.shape, out.iloc[5000].to_dict())
