# What the app learned, and how to check it

The app ranks parcels by how likely they are to miss their promised day, at the moment the seller hands them to the courier. It learned this from real orders. See it at `/admin/real-data` and `/admin/training`.

## The data

| | Olist orders | Online Retail II |
|---|---|---|
| What | 99,441 orders, Brazil, 2016 to 2018 | 1,067,371 sales rows, UK, 2009 to 2011 |
| Used for | Dashboard, training | Speed test only |
| From | [github.com/olist/work-at-olist-data](https://github.com/olist/work-at-olist-data), Olist's own account, commit `d9e4980` | [UCI Machine Learning Repository](https://archive.ics.uci.edu/dataset/502/online+retail+ii) by Daqing Chen, through a public copy |
| Licence | MIT in that repository. Olist's Kaggle page uses CC BY-NC-SA 4.0 | CC BY 4.0 |
| In this repository | One packed file, `database/real/orders.csv.gz`, one row per order, no names or reviews | Only the timings, `resources/speed.json` |

Online Retail II file: 45,622,278 bytes, SHA-256 `bcbe73b35f5b7babf197fb0cb983a11f5d9ff929078d4aa53d171b1f2df2e980`. The fingerprints of the Olist files are in `resources/real_data.json`.

## The split

| | Parcels | Used for |
|---|---|---|
| Jan 2017 to Jan 2018 | 43,996 | Learning |
| Feb to Apr 2018 | 20,381 | Choosing between methods |
| May to Aug 2018 | 25,692 | The final score |

- Late records of a route count only parcels whose outcome was already known when the order was placed, so the future never leaks in.
- Parcels already past their promise when they left are not counted. Spotting those is not a prediction.

## The result

Checking the riskiest 10% of parcels finds 42% of all late ones. "Fewest days left" finds 36% and "most km per day" finds 31%. ROC AUC is 0.78, between 0.77 and 0.80.

## What to know before trusting it

- An earlier try predicted lateness when the order is placed. It scored 0.67 on the same final months, no better than a simple rule, so the question changed. Those months were therefore looked at once before, for a different question.
- Its percentages are far too high: the riskiest tenth was expected to be 59% late and was 17% late. Learning included a bad spring. Use the order, not the number.
- On average precision the simplest rule is as good (0.22 against 0.21).
- It knows Brazil from 2017 and 2018. It does not score Nomara's own parcels.

## Run it again

```bash
pip install pandas scikit-learn
git clone https://github.com/olist/work-at-olist-data
python3 ml/train.py work-at-olist-data/datasets --test   # writes resources/model.json
python3 ml/export.py work-at-olist-data/datasets         # packs the orders and their fingerprints
php bin/console real-data                                # loads them and scores the unseen ones in PHP
```
