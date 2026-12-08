-- ============================================================
-- Master Bait's Tackle — Database Schema
-- Import this once into a MySQL database, e.g.:
--   mysql -u root -p masterbaits < schema.sql
-- (create the database first: CREATE DATABASE masterbaits;)
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- Customers (shop accounts created via login.html "Sign up")
-- ------------------------------------------------------------
DROP TABLE IF EXISTS customers;
CREATE TABLE customers (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(150) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  phone         VARCHAR(40)  DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  email_verified TINYINT(1)  NOT NULL DEFAULT 0,
  address       VARCHAR(255) DEFAULT '',
  city          VARCHAR(120) DEFAULT '',
  zip           VARCHAR(20)  DEFAULT '',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Admin users (owner/staff login)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS admins;
CREATE TABLE admins (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default admin login: owner@masterbaitstackle.ph / admin123
-- (bcrypt hash — compatible with PHP's password_verify(); CHANGE THIS PASSWORD after first login)
INSERT INTO admins (email, password_hash) VALUES
('owner@masterbaitstackle.ph', '$2b$12$Lohk8P6wJ3nJaCNX.AShbeG6xJXD6zZAc1VOjrBQefH1FZ5/mBmhe');

-- ------------------------------------------------------------
-- One-time email codes (sign-up verification + password reset)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS email_codes;
CREATE TABLE email_codes (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(190) NOT NULL,
  purpose      ENUM('verify','reset') NOT NULL,
  account_type ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  code_hash    CHAR(64) NOT NULL,
  attempts     TINYINT NOT NULL DEFAULT 0,
  expires_at   DATETIME NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_email_purpose (email, purpose)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Categories
-- ------------------------------------------------------------
DROP TABLE IF EXISTS categories;
CREATE TABLE categories (
  id    VARCHAR(30) PRIMARY KEY,
  name  VARCHAR(120) NOT NULL,
  icon  VARCHAR(30) NOT NULL DEFAULT 'i-fish',
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO categories (id, name, icon, sort_order) VALUES
('rods',  'Rods',                   'i-rod',  1),
('reels', 'Reels',                  'i-reel', 2),
('lures', 'Lures & Baits',          'i-lure', 3),
('lines', 'Lines & Leaders',        'i-line', 4),
('hooks', 'Hooks, Sinkers & Rigs',  'i-hook', 5),
('boxes', 'Tackle Boxes & Bags',    'i-box',  6);

-- Subcategories: every category can have its own
DROP TABLE IF EXISTS subcategories;
CREATE TABLE subcategories (
  id          VARCHAR(40) PRIMARY KEY,
  category_id VARCHAR(30) NOT NULL,
  name        VARCHAR(120) NOT NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO subcategories (id, category_id, name, sort_order) VALUES
('sub_rods_spinning','rods','Spinning Rods',1),
('sub_rods_casting','rods','Casting Rods',2),
('sub_rods_telescopic','rods','Telescopic Rods',3),
('sub_rods_jigging','rods','Jigging Rods',4),
('sub_rods_surf','rods','Surf Rods',5),
('sub_reels_spinning','reels','Spinning Reels',1),
('sub_reels_baitcasting','reels','Baitcasting Reels',2),
('sub_reels_spincast','reels','Spincast Reels',3),
('sub_reels_overhead','reels','Overhead Reels',4),
('sub_lures_topwater','lures','Topwater Lures',1),
('sub_lures_crankbaits','lures','Crankbaits',2),
('sub_lures_softplastics','lures','Soft Plastics',3),
('sub_lures_spoons','lures','Spoons',4),
('sub_lures_jigs','lures','Jigs & Jig Heads',5),
('sub_lines_braided','lines','Braided Line',1),
('sub_lines_mono','lines','Monofilament',2),
('sub_lines_fluoro','lines','Fluorocarbon & Leaders',3),
('sub_hooks_hooks','hooks','Hooks',1),
('sub_hooks_sinkers','hooks','Sinkers',2),
('sub_hooks_rigs','hooks','Ready-made Rigs',3),
('sub_hooks_swivels','hooks','Swivels & Snaps',4),
('sub_boxes_boxes','boxes','Tackle Boxes',1),
('sub_boxes_bags','boxes','Bags & Backpacks',2),
('sub_boxes_wallets','boxes','Lure Wallets',3);

-- ------------------------------------------------------------
-- Products
-- ------------------------------------------------------------
DROP TABLE IF EXISTS products;
CREATE TABLE products (
  id          VARCHAR(30) PRIMARY KEY,
  category_id VARCHAR(30) NOT NULL,
  subcategory_id VARCHAR(40) NULL,
  name        VARCHAR(190) NOT NULL,
  spec        TEXT NULL,
  price       DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock       INT NOT NULL DEFAULT 0,
  icon        VARCHAR(30) NOT NULL DEFAULT 'i-fish',
  badge       VARCHAR(60) DEFAULT NULL,
  options     TEXT NULL,
  images      TEXT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO products (id, category_id, name, spec, price, stock, icon, badge) VALUES
('rr1','rods','Drift Series 7ft Spinning Rod','Medium action, 2-piece, inshore',2450,14,'i-rod','Best seller'),
('rr2','reels','Baitcaster Reel 200','7.1:1 gear ratio, 5+1 bearings',3200,8,'i-reel',NULL),
('rr3','rods','Telescopic Travel Rod 6ft','Collapses to 18in, carry case included',1650,10,'i-rod',NULL),
('rr4','reels','Saltwater Spinning Reel 4000','Sealed drag, corrosion resistant',2890,7,'i-reel',NULL),
('lb1','lures','Popper Lure Set (3pc)','Topwater, assorted colors',480,22,'i-lure','Popular'),
('lb2','lures','Soft Plastic Jerkbait Pack','10pc, paddle tail',320,18,'i-lure',NULL),
('lb3','lures','Spoon Lure — Silver','14g, flutter action',150,25,'i-lure',NULL),
('lb4','lures','Live Bait Jig Heads (10pc)','Mixed weights, 1/4-1oz',220,16,'i-lure',NULL),
('ll1','lines','Braided Line 30lb, 150m','4-strand, low stretch',890,3,'i-line',NULL),
('ll2','lines','Fluorocarbon Leader 40lb','30m spool, abrasion resistant',560,12,'i-line',NULL),
('ll3','lines','Monofilament Line 20lb, 300m','All-purpose, clear',420,20,'i-line',NULL),
('hs1','hooks','Circle Hooks, Assorted (20pc)','Sizes 2/0-6/0',180,40,'i-hook',NULL),
('hs2','hooks','Sinker Weight Set','Bank & egg sinkers, mixed weights',150,30,'i-hook',NULL),
('hs3','hooks','Ready-to-Fish Sabiki Rig','6-hook, size 8',210,15,'i-hook',NULL),
('hs4','hooks','Swivel & Snap Kit','40pc, barrel & ball-bearing',140,28,'i-hook',NULL),
('tb1','boxes','4-Tray Tackle Box','Waterproof seal, 200 compartments',950,6,'i-box',NULL),
('tb2','boxes','Waterproof Tackle Backpack','30L, rod holders, dry pocket',1890,5,'i-box',NULL),
('tb3','boxes','Compact Lure Wallet','Slim profile, 24 slots',480,14,'i-box',NULL);

-- ------------------------------------------------------------
-- Orders + order line items
-- ------------------------------------------------------------
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;

CREATE TABLE orders (
  id            VARCHAR(20) PRIMARY KEY,
  customer_id   INT NULL,
  customer_name VARCHAR(150) NOT NULL,
  phone         VARCHAR(40) DEFAULT '',
  address       VARCHAR(255) DEFAULT '',
  status        ENUM('pending','processing','shipped','completed','cancelled') NOT NULL DEFAULT 'pending',
  payment_method   ENUM('cod','online') NOT NULL DEFAULT 'cod',
  payment_status   ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  paymongo_session VARCHAR(80) NULL,
  paid_at          DATETIME NULL,
  received_at      DATETIME NULL,          -- set when the customer presses "Order received"
  cancelled_by     VARCHAR(10)  NULL,      -- 'customer', 'admin' or 'system' (unpaid online order timed out)
  cancel_reason    VARCHAR(255) NULL,
  cancelled_at     DATETIME     NULL,
  stock_held       TINYINT(1) NOT NULL DEFAULT 1,
  subtotal      DECIMAL(10,2) NOT NULL DEFAULT 0,
  shipping_fee  DECIMAL(10,2) NOT NULL DEFAULT 0,
  total         DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_items (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  order_id      VARCHAR(20) NOT NULL,
  product_id    VARCHAR(30) NULL,
  product_name  VARCHAR(190) NOT NULL,
  options       VARCHAR(255) NOT NULL DEFAULT '',
  qty           INT NOT NULL DEFAULT 1,
  price         DECIMAL(10,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Per-customer server-side cart (used once a customer is logged in)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS cart_items;
CREATE TABLE cart_items (
  customer_id INT NOT NULL,
  product_id  VARCHAR(30) NOT NULL,
  options     VARCHAR(255) NOT NULL DEFAULT '',
  qty         INT NOT NULL DEFAULT 1,
  PRIMARY KEY (customer_id, product_id, options),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- Editable homepage/site content (admin "Content" tab)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS site_content;
CREATE TABLE site_content (
  id       INT PRIMARY KEY DEFAULT 1,
  eyebrow  VARCHAR(190) NOT NULL DEFAULT '',
  headline VARCHAR(255) NOT NULL DEFAULT '',
  subtext  TEXT,
  about1   TEXT,
  about2   TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO site_content (id, eyebrow, headline, subtext, about1, about2) VALUES
(1,
 'Cebu-based · ships nationwide',
 'Gear that holds up past the first bite.',
 'Rods, reels, lures and rigging picked for reef, offshore and everything in between — tested by anglers who actually fish this water.',
 'Master Bait''s Tackle started as a weekend stall selling extra jigs out of a tackle box in Mactan. A few seasons in, it''s grown into a full shop — but the reason for opening is the same: too much gear sold locally wasn''t built for how hard the water here actually fishes.',
 'Every rod, reel and rig in the catalog gets tested on reef and open water before it''s stocked. If it can''t take a GT run or a full day on the banca, it doesn''t make the shelf.'
);

-- Sample historical orders so the admin dashboard isn't empty on first login
INSERT INTO orders (id, customer_id, customer_name, phone, address, status, subtotal, shipping_fee, total, created_at) VALUES
('MB-1042', NULL, 'Ana Reyes',     '0917 555 2201', '12 Seaview St, Lapu-Lapu City', 'pending',    4230, 0,   4230, '2026-09-15 10:00:00'),
('MB-1041', NULL, 'Miguel Santos', '0928 441 0099', '45 Harbor Rd, Mandaue City',    'processing', 1440, 120, 1560, '2026-09-14 09:00:00'),
('MB-1040', NULL, 'Grace Villar',  '0919 220 7743', '8 Reef Lane, Cebu City',        'shipped',    1310, 120, 1430, '2026-09-12 09:00:00'),
('MB-1039', NULL, 'Paolo Cruz',    '0917 883 4410', '21 Marina Blvd, Talisay',       'completed',  3200, 0,   3200, '2026-09-10 09:00:00');

INSERT INTO order_items (order_id, product_id, product_name, qty, price) VALUES
('MB-1042','rr1','Drift Series 7ft Spinning Rod',1,2450),
('MB-1042','ll1','Braided Line 30lb, 150m',2,890),
('MB-1041','lb1','Popper Lure Set (3pc)',3,480),
('MB-1040','tb1','4-Tray Tackle Box',1,950),
('MB-1040','hs1','Circle Hooks, Assorted (20pc)',2,180),
('MB-1039','rr2','Baitcaster Reel 200',1,3200);

-- ------------------------------------------------------------
-- Messaging (customer <-> admin) + notifications
-- ------------------------------------------------------------
DROP TABLE IF EXISTS messages;
CREATE TABLE messages (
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

DROP TABLE IF EXISTS notifications;
CREATE TABLE notifications (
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

SET FOREIGN_KEY_CHECKS = 1;

-- Example options: spinning/casting + reel series on rods & reels
UPDATE products SET options = '[{"name":"Type","values":["Spinning","Casting"]},{"name":"Series","values":["1000","2000","3000 and above"]}]' WHERE id = 'rr1';
UPDATE products SET options = '[{"name":"Series","values":["1000","2000","3000 and above"]}]' WHERE id = 'rr4';

-- Assign sample products to subcategories
UPDATE products SET subcategory_id='sub_rods_spinning' WHERE id='rr1';
UPDATE products SET subcategory_id='sub_rods_telescopic' WHERE id='rr3';
UPDATE products SET subcategory_id='sub_reels_baitcasting' WHERE id='rr2';
UPDATE products SET subcategory_id='sub_reels_spinning' WHERE id='rr4';
UPDATE products SET subcategory_id='sub_lures_topwater' WHERE id='lb1';
UPDATE products SET subcategory_id='sub_lures_softplastics' WHERE id='lb2';
UPDATE products SET subcategory_id='sub_lures_spoons' WHERE id='lb3';
UPDATE products SET subcategory_id='sub_lures_jigs' WHERE id='lb4';
UPDATE products SET subcategory_id='sub_lines_braided' WHERE id='ll1';
UPDATE products SET subcategory_id='sub_lines_fluoro' WHERE id='ll2';
UPDATE products SET subcategory_id='sub_lines_mono' WHERE id='ll3';
UPDATE products SET subcategory_id='sub_hooks_hooks' WHERE id='hs1';
UPDATE products SET subcategory_id='sub_hooks_sinkers' WHERE id='hs2';
UPDATE products SET subcategory_id='sub_hooks_rigs' WHERE id='hs3';
UPDATE products SET subcategory_id='sub_hooks_swivels' WHERE id='hs4';
UPDATE products SET subcategory_id='sub_boxes_boxes' WHERE id='tb1';
UPDATE products SET subcategory_id='sub_boxes_bags' WHERE id='tb2';
UPDATE products SET subcategory_id='sub_boxes_wallets' WHERE id='tb3';

-- Outgoing order / payment / message emails (sent in the background)
DROP TABLE IF EXISTS email_outbox;
CREATE TABLE email_outbox (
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
