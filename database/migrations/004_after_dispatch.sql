-- Everything that happens after the parcel leaves: full addresses, returns, partial refunds.
ALTER TABLE orders
  ADD city VARCHAR(80) NOT NULL DEFAULT '' AFTER address,
  ADD state VARCHAR(40) NOT NULL DEFAULT '' AFTER city,
  ADD refunded INT UNSIGNED NOT NULL DEFAULT 0 AFTER total,
  ADD delivered_at DATETIME NULL,
  MODIFY channel ENUM('site','amazon','flipkart') NOT NULL DEFAULT 'site',
  MODIFY status ENUM('awaiting_payment','cod_verify','confirmed','shipped','delivered','rto','expired','cancelled','refund_due','refunded','returned') NOT NULL,
  ADD CONSTRAINT chk_never_over_refund CHECK (refunded <= total),
  DROP KEY idx_sales,
  ADD KEY idx_sales (confirmed_at, status, total, refunded, payment_method),
  ADD KEY idx_email (email, confirmed_at);
UPDATE orders SET delivered_at = confirmed_at WHERE status = 'delivered';
UPDATE orders SET refunded = total WHERE status IN ('refund_due', 'refunded') AND gateway_payment_id IS NOT NULL;

-- "returning" is a parcel on its way back to us. Stock comes back only when it arrives.
ALTER TABLE shipments
  MODIFY state ENUM('booked','in_transit','out_for_delivery','ndr','returning','delivered','rto','lost') NOT NULL DEFAULT 'booked',
  ADD retry_on DATE NULL,
  ADD checked_at DATETIME NULL,
  ADD KEY idx_state (state, checked_at);

CREATE TABLE returns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  status ENUM('requested','pickup_booked','on_the_way','arrived','refunded','rejected') NOT NULL DEFAULT 'requested',
  reason ENUM('size','changed_mind','not_as_shown','damaged','wrong_item') NOT NULL,
  note VARCHAR(300) NOT NULL DEFAULT '',
  amount INT UNSIGNED NOT NULL DEFAULT 0,
  awb VARCHAR(40) NULL UNIQUE,
  courier VARCHAR(60) NOT NULL DEFAULT '',
  upi VARCHAR(80) NULL,
  paid_reference VARCHAR(60) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at DATETIME NULL,
  KEY idx_status (status, id),
  KEY idx_order (order_id),
  CONSTRAINT fk_return_order FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE return_items (
  return_id INT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NOT NULL,
  qty SMALLINT UNSIGNED NOT NULL,
  resellable SMALLINT UNSIGNED NULL,
  PRIMARY KEY (return_id, variant_id),
  CONSTRAINT fk_return_item FOREIGN KEY (return_id) REFERENCES returns (id),
  CONSTRAINT fk_return_variant FOREIGN KEY (variant_id) REFERENCES variants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Nobody is on this list until they press the link in the first email.
CREATE TABLE subscribers (
  email VARCHAR(160) PRIMARY KEY,
  asked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirmed_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE products ADD FULLTEXT KEY ft_words (name, category, tagline, description);
ALTER TABLE variants ADD flipkart_fsn VARCHAR(16) NULL;
