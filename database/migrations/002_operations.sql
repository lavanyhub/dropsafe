ALTER TABLE products ADD active TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE coupons ADD active TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE admins ADD role ENUM('owner','staff') NOT NULL DEFAULT 'owner', ADD totp_secret VARCHAR(64) NULL, ADD totp_last BIGINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE reviews ADD name VARCHAR(60) NOT NULL DEFAULT '', ADD status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  ADD created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD KEY idx_product_status (product_id, status);
ALTER TABLE stock_ledger MODIFY action ENUM('opening','reserve','release','commit','restock','adjust') NOT NULL, MODIFY qty INT NOT NULL;

ALTER TABLE orders
  ADD channel ENUM('site','amazon') NOT NULL DEFAULT 'site',
  ADD external_id VARCHAR(40) NULL UNIQUE,
  ADD idempotency_key CHAR(32) NULL UNIQUE,
  ADD payment_link_id VARCHAR(40) NULL UNIQUE,
  ADD payment_link_url VARCHAR(200) NULL,
  ADD consent TINYINT(1) NOT NULL DEFAULT 0,
  ADD marketing_ok TINYINT(1) NOT NULL DEFAULT 0,
  ADD ga_client_id VARCHAR(40) NULL,
  ADD fbp VARCHAR(80) NULL,
  ADD fbc VARCHAR(200) NULL,
  ADD ip VARCHAR(45) NULL,
  ADD user_agent VARCHAR(255) NULL,
  ADD browser_tracked_at DATETIME NULL,
  ADD KEY idx_created (created_at);

ALTER TABLE shipments ADD cost INT UNSIGNED NOT NULL DEFAULT 0, ADD promised_on DATE NULL;
CREATE TABLE shipment_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  state VARCHAR(20) NOT NULL,
  note VARCHAR(160) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_order (order_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE redirects (
  from_path VARCHAR(190) PRIMARY KEY,
  to_path VARCHAR(190) NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Real-visitor speed. No personal data: a metric, a number, a page and a device type.
CREATE TABLE web_vitals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  metric ENUM('LCP','INP','CLS') NOT NULL,
  value DECIMAL(10,4) NOT NULL,
  page VARCHAR(40) NOT NULL,
  device ENUM('mobile','desktop') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_metric_time (metric, device, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE funnel_daily (
  day DATE NOT NULL,
  step ENUM('view','add','checkout','order') NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (day, step)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  subject VARCHAR(80) NOT NULL DEFAULT '',
  detail VARCHAR(400) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE unsubscribes (email_hash CHAR(64) PRIMARY KEY, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE sync_state (name VARCHAR(40) PRIMARY KEY, value VARCHAR(200) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agent_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  brain VARCHAR(40) NOT NULL,
  summary TEXT NOT NULL,
  steps JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE agent_actions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  kind VARCHAR(30) NOT NULL,
  target VARCHAR(40) NOT NULL,
  qty INT NULL,
  reason VARCHAR(300) NOT NULL,
  status ENUM('proposed','done','rejected','failed') NOT NULL DEFAULT 'proposed',
  result VARCHAR(300) NOT NULL DEFAULT '',
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  KEY idx_open (status, kind, target),
  CONSTRAINT fk_action_run FOREIGN KEY (run_id) REFERENCES agent_runs (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
