-- Run this ONCE on an existing database to add product options.
ALTER TABLE products    ADD COLUMN options TEXT NULL AFTER badge;
ALTER TABLE order_items ADD COLUMN options VARCHAR(255) NOT NULL DEFAULT '' AFTER product_name;
ALTER TABLE cart_items  ADD COLUMN options VARCHAR(255) NOT NULL DEFAULT '' AFTER product_id;
ALTER TABLE cart_items  DROP PRIMARY KEY, ADD PRIMARY KEY (customer_id, product_id, options);

-- Example options: spinning/casting + reel series on rods & reels
UPDATE products SET options = '[{"name":"Type","values":["Spinning","Casting"]},{"name":"Series","values":["1000","2000","3000 and above"]}]' WHERE id = 'rr1';
UPDATE products SET options = '[{"name":"Series","values":["1000","2000","3000 and above"]}]' WHERE id = 'rr4';
