-- Run ONCE on your existing database (keeps all products, images, customers and orders).
-- Adds the customer <-> admin messaging and the notifications feature.
CREATE TABLE IF NOT EXISTS messages (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,                       -- every conversation belongs to one customer
  sender      ENUM('customer','admin') NOT NULL,
  order_id    VARCHAR(20) NULL,                   -- optional: "this is about order MBT-..."
  body        TEXT NOT NULL,
  read_at     DATETIME NULL,                      -- when the OTHER side opened it
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_thread (customer_id, id),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  recipient_type ENUM('customer','admin') NOT NULL,
  recipient_id   INT NOT NULL DEFAULT 0,          -- customer id; 0 = the admin inbox (shared by all admins)
  type           VARCHAR(30) NOT NULL,            -- order_placed, order_processing, order_shipped, order_completed, order_cancelled, payment_paid, message, new_order ...
  title          VARCHAR(190) NOT NULL,
  body           VARCHAR(255) NOT NULL DEFAULT '',
  order_id       VARCHAR(20) NULL,
  link           VARCHAR(190) NOT NULL DEFAULT '',
  is_read        TINYINT(1) NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_recipient (recipient_type, recipient_id, is_read, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
