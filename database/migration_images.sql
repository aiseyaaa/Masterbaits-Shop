-- Run ONCE on an existing database to add product images.
ALTER TABLE products ADD COLUMN images TEXT NULL AFTER options;
ALTER TABLE products MODIFY spec TEXT NULL;  -- allow long descriptions
