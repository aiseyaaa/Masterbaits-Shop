-- Run ONCE on an existing database: the outbox that order, payment and message emails go through.
CREATE TABLE IF NOT EXISTS email_outbox (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  to_email    VARCHAR(190) NOT NULL,
  subject     VARCHAR(255) NOT NULL,
  html        MEDIUMTEXT NOT NULL,
  body_text   MEDIUMTEXT NOT NULL,
  kind        VARCHAR(40) NOT NULL,                -- order_shipped, payment_paid, message, ...
  order_id    VARCHAR(30) NULL,
  dedupe_key  VARCHAR(190) NULL,                   -- stops the same email going out twice
  thread      VARCHAR(60) NULL,                    -- chat throttling
  status      VARCHAR(10) NOT NULL DEFAULT 'queued',   -- queued | sending | sent | failed
  attempts    TINYINT NOT NULL DEFAULT 0,
  last_error  VARCHAR(255) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  claimed_at  DATETIME NULL,
  sent_at     DATETIME NULL,
  next_try_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dedupe (dedupe_key),
  INDEX idx_queue (status, next_try_at),
  INDEX idx_thread (kind, thread, to_email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
