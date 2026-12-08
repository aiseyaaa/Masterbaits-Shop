-- Run ONCE on your existing database. Adds "customer confirmed they received the order".
ALTER TABLE orders ADD COLUMN received_at DATETIME NULL AFTER paid_at;
