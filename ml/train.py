"""Learns which parcels will miss their promised day, from real Olist orders.

  python3 ml/train.py <folder with the Olist CSVs>

The question is asked when the seller hands the parcel over: early enough to warn the customer or pick a faster courier.
Trained on the past, chosen on the months after it, and scored on later months that played no part in either.
(An earlier try, predicting when the order is placed, scored 0.67 on those same months, no better than a simple rule.) Writes resources/model.json,
which the shop reads in plain PHP (src/Service/LateRisk.php)."""
import json
import sys
from datetime import datetime, timezone
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.ensemble import HistGradientBoostingClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import average_precision_score, brier_score_loss, roc_auc_score
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

from features import orders

INPUTS = ['days_left', 'log_km', 'pace', 'log_weight', 'log_volume', 'days_used', 'route_late', 'recent_late']
LABELS = {'days_left': 'Days left before the promise', 'log_km': 'Distance', 'pace': 'Distance to cover per day', 'log_weight': 'Weight',
          'log_volume': 'Size', 'days_used': 'Days already used by the seller', 'route_late': 'Late record of this route', 'recent_late': 'Late share in the last 1,000 deliveries'}
LEARN, CHOOSE, TEST, END = '2017-01-01', '2018-02-01', '2018-05-01', '2018-09-01'


def table(folder):
    o = orders(folder)
    o['days_left'] = (o.promised.dt.normalize() - o.handed.dt.normalize()).dt.days
    o['days_used'] = ((o.handed - o.placed).dt.total_seconds() / 86400).clip(upper=30)
    o['log_km'] = np.log1p(o.distance_km.fillna(o.distance_km.median()))
    o['pace'] = np.log1p(o.distance_km.fillna(o.distance_km.median()) / o.days_left.clip(lower=1))
    o['log_weight'], o['log_volume'] = np.log1p(o.weight_kg.fillna(0)), np.log1p(o.volume_l.fillna(0))
    o['known'] = o[['delivered', 'promised']].max(axis=1)
    usable = (o.status == 'delivered') & o.late.notna() & o.handed.notna() & (o.days_left >= 0) & (o.handed >= o.placed) & (o.handed <= o.delivered)
    return o, o[usable].copy()


def score(y, s):
    order = np.argsort(-s, kind='stable'); tenth = order[:len(y) // 10]
    return {'auc': roc_auc_score(y, s), 'ap': average_precision_score(y, s), 'hit': y[tenth].mean(), 'caught': y[tenth].sum() / y.sum()}


def simple():
    return make_pipeline(StandardScaler(), LogisticRegression(max_iter=1000))


def trees():
    return HistGradientBoostingClassifier(max_iter=200, learning_rate=.05, max_leaf_nodes=15, min_samples_leaf=150, l2_regularization=5, random_state=7)


if __name__ == '__main__':
    everything, o = table(sys.argv[1])
    past = lambda day: o[(o.placed >= LEARN) & (o.known < day)]  # only orders whose outcome was already known on that day
    middle = o[(o.handed >= CHOOSE) & (o.handed < TEST)]
    chosen = {name: score(middle.late.to_numpy(), make().fit(past(CHOOSE)[INPUTS], past(CHOOSE).late).predict_proba(middle[INPUTS])[:, 1])
              for name, make in (('Simple model (logistic regression)', simple), ('Tree model (gradient boosting)', trees))}
    chosen['Rule: most km per day left'] = score(middle.late.to_numpy(), middle.pace.to_numpy())
    chosen['Rule: fewest days left'] = score(middle.late.to_numpy(), -middle.days_left.to_numpy())
    for name, s in chosen.items():
        print('choose', name, {k: round(float(v), 3) for k, v in s.items()})
    if '--test' not in sys.argv:
        sys.exit()
    train, test = past(TEST), o[(o.handed >= TEST) & (o.handed < END)]
    model = simple().fit(train[INPUTS], train.late)
    y, s = test.late.to_numpy(), model.predict_proba(test[INPUTS])[:, 1]
    final = {'This model': score(y, s), 'Rule: most km per day left': score(y, test.pace.to_numpy()), 'Rule: fewest days left': score(y, -test.days_left.to_numpy())}
    for name, v in final.items():
        print('TEST', name, {k: round(float(x), 3) for k, x in v.items()})
    rng = np.random.default_rng(7)
    picks = [rng.integers(0, len(y), len(y)) for _ in range(400)]
    spread = [float(x) for x in np.percentile([roc_auc_score(y[p], s[p]) for p in picks], [2.5, 97.5])]
    steps = [int(len(y) * k / 100) for k in range(0, 101)]

    def gain(v):
        found = np.cumsum(y[np.argsort(-v, kind='stable')]) / y.sum()
        return [float(found[n - 1]) if n else 0.0 for n in steps]

    tenths = np.array_split(np.argsort(s, kind='stable'), 10)
    scale, line = model[0], model[1]
    out = {
        'trained_at': datetime.now(timezone.utc).strftime('%Y-%m-%d %H:%M UTC'),
        'inputs': [{'key': k, 'label': LABELS[k], 'mean': float(m), 'scale': float(d), 'weight': float(w)} for k, m, d, w in zip(INPUTS, scale.mean_, scale.scale_, line.coef_[0])],
        'intercept': float(line.intercept_[0]),
        'split': {'learn': [LEARN, CHOOSE, len(past(CHOOSE))], 'choose': [CHOOSE, TEST, len(middle)], 'train': len(train), 'test': [TEST, END, len(test)], 'late': int(y.sum())},
        'chosen': chosen, 'final': final, 'auc_range': spread, 'brier': [brier_score_loss(y, s), float(y.mean() * (1 - y.mean()))],
        'gain': gain(s), 'rule_gain': gain(-test.days_left.to_numpy()),
        'ranks': [float(v) for v in np.quantile(s, np.linspace(0, 1, 101))],
        'honest': [{'said': float(s[t].mean()), 'was': float(y[t].mean())} for t in tenths],
    }
    root = Path(__file__).resolve().parent.parent
    (root / 'resources/model.json').write_text(json.dumps(out, indent=1, default=float) + '\n')
    test.assign(score=s)[['id', 'score', *INPUTS]].to_pickle('/tmp/scored.pkl')
    everything.to_pickle('/tmp/everything.pkl')
    print('AUC range', spread, 'brier', out['brier'], [(round(h['said'], 3), round(h['was'], 3)) for h in out['honest']])
    print({i['label']: round(i['weight'], 2) for i in out['inputs']})
