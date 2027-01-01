-- Money is stored in paise as integers, never floats.
CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  category VARCHAR(40) NOT NULL,
  tagline VARCHAR(160) NOT NULL,
  description TEXT NOT NULL,
  specs JSON NOT NULL,
  weight_g SMALLINT UNSIGNED NOT NULL,
  hsn CHAR(8) NOT NULL DEFAULT '42029200',
  sort SMALLINT NOT NULL DEFAULT 0,
  KEY idx_category_sort (category, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  sku VARCHAR(40) NOT NULL UNIQUE,
  colour VARCHAR(40) NOT NULL,
  hex CHAR(7) NOT NULL,
  image VARCHAR(120) NOT NULL,
  price INT UNSIGNED NOT NULL,
  stock INT UNSIGNED NOT NULL DEFAULT 0,
  reserved INT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_variant_product FOREIGN KEY (product_id) REFERENCES products (id),
  CONSTRAINT chk_never_oversell CHECK (reserved <= stock),
  KEY idx_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  body VARCHAR(600) NOT NULL,
  UNIQUE KEY one_review_per_purchase (product_id, order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE coupons (
  code VARCHAR(24) PRIMARY KEY,
  kind ENUM('percent','flat') NOT NULL,
  value INT UNSIGNED NOT NULL,
  min_subtotal INT UNSIGNED NOT NULL DEFAULT 0,
  prepaid_only TINYINT(1) NOT NULL DEFAULT 0,
  usage_limit INT UNSIGNED NULL,
  used INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id CHAR(16) NOT NULL UNIQUE,
  status ENUM('awaiting_payment','cod_verify','confirmed','shipped','delivered','rto','expired','cancelled','refund_due','refunded') NOT NULL,
  payment_method ENUM('prepaid','cod') NOT NULL,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(160) NOT NULL,
  phone CHAR(10) NOT NULL,
  address VARCHAR(300) NOT NULL,
  pincode CHAR(6) NOT NULL,
  subtotal INT UNSIGNED NOT NULL,
  discount INT UNSIGNED NOT NULL DEFAULT 0,
  shipping INT UNSIGNED NOT NULL DEFAULT 0,
  total INT UNSIGNED NOT NULL,
  coupon_code VARCHAR(24) NULL,
  gateway_order_id VARCHAR(40) NULL UNIQUE,
  gateway_payment_id VARCHAR(40) NULL UNIQUE,
  reserved_until DATETIME NULL,
  rto_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
  rto_reasons JSON NULL,
  utm_source VARCHAR(60) NULL,
  utm_medium VARCHAR(60) NULL,
  utm_campaign VARCHAR(120) NULL,
  visitor_id CHAR(16) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME NULL,
  KEY idx_expiry (status, reserved_until),
  KEY idx_confirmed (confirmed_at),
  KEY idx_phone_status (phone, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_items (
  order_id BIGINT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NOT NULL,
  qty SMALLINT UNSIGNED NOT NULL,
  unit_price INT UNSIGNED NOT NULL,
  PRIMARY KEY (order_id, variant_id),
  CONSTRAINT fk_item_order FOREIGN KEY (order_id) REFERENCES orders (id),
  CONSTRAINT fk_item_variant FOREIGN KEY (variant_id) REFERENCES variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Append-only: the answer to "where did that unit go?"
CREATE TABLE stock_ledger (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id INT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  action ENUM('opening','reserve','release','commit','restock') NOT NULL,
  qty SMALLINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_variant (variant_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The primary key is what makes a repeated webhook harmless.
CREATE TABLE webhook_events (
  event_id VARCHAR(64) PRIMARY KEY,
  type VARCHAR(60) NOT NULL,
  deliveries SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Side effects are written in the same transaction as the order, then sent by a worker.
CREATE TABLE outbox (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic VARCHAR(40) NOT NULL,
  dedupe_key VARCHAR(80) NOT NULL UNIQUE,
  payload JSON NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  last_error VARCHAR(255) NULL,
  KEY idx_due (sent_at, available_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE shipments (
  order_id BIGINT UNSIGNED PRIMARY KEY,
  awb VARCHAR(40) NOT NULL UNIQUE,
  courier VARCHAR(60) NOT NULL,
  state ENUM('booked','in_transit','ndr','delivered','rto') NOT NULL DEFAULT 'booked',
  ndr_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_shipment_order FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ga4_purchases (
  transaction_id VARCHAR(40) PRIMARY KEY,
  value INT UNSIGNED NOT NULL,
  imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE exposures (
  experiment VARCHAR(40) NOT NULL,
  visitor_id CHAR(16) NOT NULL,
  arm CHAR(1) NOT NULL,
  first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (experiment, visitor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(160) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE rate_hits (
  bucket VARCHAR(120) PRIMARY KEY,
  hits INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
