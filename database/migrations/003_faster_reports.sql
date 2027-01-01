-- Found with EXPLAIN. Before and after numbers are in docs/QUERIES.md.
ALTER TABLE outbox ADD order_id BIGINT UNSIGNED GENERATED ALWAYS AS (JSON_UNQUOTE(JSON_EXTRACT(payload, '$.order_id'))) STORED, ADD KEY idx_order (order_id);
ALTER TABLE orders DROP KEY idx_confirmed, ADD KEY idx_sales (confirmed_at, status, total, payment_method);
