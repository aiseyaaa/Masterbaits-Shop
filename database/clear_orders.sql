-- DANGER: deletes EVERY order (and its items). Make a backup first (phpMyAdmin > Export).
-- Run once, while all your orders are test orders. Afterwards the next order is MBT-<year><month>001.

-- 1) Give back the stock held by your real test orders.
--    (The four demo orders MB-1039..MB-1042 never took stock, so they are skipped.)
UPDATE products p
JOIN (
  SELECT oi.product_id, SUM(oi.qty) AS q
  FROM order_items oi JOIN orders o ON o.id = oi.order_id
  WHERE o.stock_held = 1 AND oi.product_id IS NOT NULL
    AND o.id NOT IN ('MB-1039','MB-1040','MB-1041','MB-1042')
  GROUP BY oi.product_id
) t ON t.product_id = p.id
SET p.stock = p.stock + t.q;

-- 2) Delete all orders.
DELETE FROM order_items;
DELETE FROM orders;
