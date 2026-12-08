-- Run ONCE on your existing database (keeps all products, images and orders).
ALTER TABLE orders
  ADD COLUMN payment_method   ENUM('cod','online') NOT NULL DEFAULT 'cod'    AFTER status,
  ADD COLUMN payment_status   ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid' AFTER payment_method,
  ADD COLUMN paymongo_session VARCHAR(80) NULL AFTER payment_status,
  ADD COLUMN paid_at          DATETIME NULL AFTER paymongo_session,
  ADD COLUMN stock_held       TINYINT(1) NOT NULL DEFAULT 1 AFTER paid_at;
-- stock_held = 1 means the order's items are currently taken out of stock.
