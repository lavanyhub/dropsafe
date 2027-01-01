# Queries checked with EXPLAIN

Measured on MariaDB 10.11 with 200,000 orders and 200,000 messages, middle value of 7 runs.

| Query | Before | After | What changed |
|---|---|---|---|
| Messages for one order (order page) | 72.8 ms, read all 198,952 rows | 0.1 ms, read 1 row | The order id was buried in JSON. It is now a generated column with an index |
| Sales per day, last 30 days (overview) | 11.2 ms, index then table | 2.6 ms, index only | One index now holds every column the query needs |

The change is `database/migrations/003_faster_reports.sql`.

These were already fine:

| Query | Index used |
|---|---|
| Expired holds (every minute) | `idx_expiry` range |
| Earlier orders from a phone number (every COD order) | `idx_phone_status` lookup |
| Next message to send (every minute) | `idx_due` range |
| Speed numbers for 28 days | `idx_metric_time` range |

To repeat it: fill a scratch database with `INSERT ... SELECT ... FROM seq_1_to_200000`, then run `EXPLAIN` before and after migration 003.
