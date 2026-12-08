-- OPTIONAL, run once: convert ALL existing orders to the new format MBT-YYMM### (by the month they were placed),
-- e.g. MBT-2609001, MBT-2609002, MBT-2610001. It RENAMES existing order numbers, so only run it
-- while your orders are test orders (or if you're happy for old numbers to change).
SET FOREIGN_KEY_CHECKS = 0;
CREATE TEMPORARY TABLE order_map AS
  SELECT id AS old_id,
         CONCAT('XMBT-', DATE_FORMAT(created_at, '%y%m'),
                LPAD(ROW_NUMBER() OVER (PARTITION BY DATE_FORMAT(created_at, '%y%m') ORDER BY created_at, id), 3, '0')) AS new_id
  FROM orders;
UPDATE order_items i JOIN order_map m ON m.old_id = i.order_id SET i.order_id = m.new_id;
UPDATE orders o JOIN order_map m ON m.old_id = o.id SET o.id = m.new_id;
UPDATE order_items SET order_id = SUBSTRING(order_id, 2) WHERE order_id LIKE 'XMBT-%';
UPDATE orders SET id = SUBSTRING(id, 2) WHERE id LIKE 'XMBT-%';
DROP TEMPORARY TABLE order_map;
SET FOREIGN_KEY_CHECKS = 1;
