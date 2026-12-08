-- Run ONCE on an existing database: lets customers cancel their own orders.
ALTER TABLE orders
  ADD COLUMN cancelled_by  VARCHAR(10)  NULL,   -- 'customer', 'admin' or 'system' (unpaid online order timed out)
  ADD COLUMN cancel_reason VARCHAR(255) NULL,
  ADD COLUMN cancelled_at  DATETIME     NULL;
