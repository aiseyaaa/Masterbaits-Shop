-- Run ONCE on an existing database: splits Rods and Reels, adds subcategories.
CREATE TABLE IF NOT EXISTS subcategories (
  id          VARCHAR(40) PRIMARY KEY,
  category_id VARCHAR(30) NOT NULL,
  name        VARCHAR(120) NOT NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE products ADD COLUMN subcategory_id VARCHAR(40) NULL AFTER category_id;

UPDATE categories SET name = 'Rods' WHERE id = 'rods';
UPDATE categories SET sort_order = sort_order + 1 WHERE sort_order >= 2;
INSERT IGNORE INTO categories (id, name, icon, sort_order) VALUES ('reels', 'Reels', 'i-reel', 2);
-- Products in the old "Rods & Reels" group whose name mentions "reel" move to Reels:
UPDATE products SET category_id = 'reels' WHERE category_id = 'rods' AND LOWER(name) LIKE '%reel%';
UPDATE products SET icon = 'i-reel' WHERE category_id = 'reels' AND icon = 'i-rod';

INSERT IGNORE INTO subcategories (id, category_id, name, sort_order) VALUES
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

-- Auto-assign existing products to a subcategory by keywords in the name (adjust any in the admin afterwards):
UPDATE products SET subcategory_id='sub_rods_spinning' WHERE category_id='rods' AND subcategory_id IS NULL AND LOWER(name) LIKE '%spinning%';
UPDATE products SET subcategory_id='sub_rods_casting' WHERE category_id='rods' AND subcategory_id IS NULL AND LOWER(name) LIKE '%cast%';
UPDATE products SET subcategory_id='sub_rods_telescopic' WHERE category_id='rods' AND subcategory_id IS NULL AND LOWER(name) LIKE '%telescop%';
UPDATE products SET subcategory_id='sub_rods_jigging' WHERE category_id='rods' AND subcategory_id IS NULL AND LOWER(name) LIKE '%jig%';
UPDATE products SET subcategory_id='sub_rods_surf' WHERE category_id='rods' AND subcategory_id IS NULL AND LOWER(name) LIKE '%surf%';
UPDATE products SET subcategory_id='sub_reels_spinning' WHERE category_id='reels' AND subcategory_id IS NULL AND LOWER(name) LIKE '%spinning%';
UPDATE products SET subcategory_id='sub_reels_baitcasting' WHERE category_id='reels' AND subcategory_id IS NULL AND LOWER(name) LIKE '%baitcast%';
UPDATE products SET subcategory_id='sub_reels_spincast' WHERE category_id='reels' AND subcategory_id IS NULL AND LOWER(name) LIKE '%spincast%';
UPDATE products SET subcategory_id='sub_lures_topwater' WHERE category_id='lures' AND subcategory_id IS NULL AND LOWER(name) LIKE '%popper%';
UPDATE products SET subcategory_id='sub_lures_topwater' WHERE category_id='lures' AND subcategory_id IS NULL AND LOWER(name) LIKE '%topwater%';
UPDATE products SET subcategory_id='sub_lures_crankbaits' WHERE category_id='lures' AND subcategory_id IS NULL AND LOWER(name) LIKE '%crank%';
UPDATE products SET subcategory_id='sub_lures_softplastics' WHERE category_id='lures' AND subcategory_id IS NULL AND LOWER(name) LIKE '%soft plastic%';
UPDATE products SET subcategory_id='sub_lures_spoons' WHERE category_id='lures' AND subcategory_id IS NULL AND LOWER(name) LIKE '%spoon%';
UPDATE products SET subcategory_id='sub_lures_jigs' WHERE category_id='lures' AND subcategory_id IS NULL AND LOWER(name) LIKE '%jig%';
UPDATE products SET subcategory_id='sub_lines_braided' WHERE category_id='lines' AND subcategory_id IS NULL AND LOWER(name) LIKE '%braid%';
UPDATE products SET subcategory_id='sub_lines_mono' WHERE category_id='lines' AND subcategory_id IS NULL AND LOWER(name) LIKE '%mono%';
UPDATE products SET subcategory_id='sub_lines_fluoro' WHERE category_id='lines' AND subcategory_id IS NULL AND LOWER(name) LIKE '%fluoro%';
UPDATE products SET subcategory_id='sub_lines_fluoro' WHERE category_id='lines' AND subcategory_id IS NULL AND LOWER(name) LIKE '%leader%';
UPDATE products SET subcategory_id='sub_hooks_hooks' WHERE category_id='hooks' AND subcategory_id IS NULL AND LOWER(name) LIKE '%hook%';
UPDATE products SET subcategory_id='sub_hooks_sinkers' WHERE category_id='hooks' AND subcategory_id IS NULL AND LOWER(name) LIKE '%sinker%';
UPDATE products SET subcategory_id='sub_hooks_rigs' WHERE category_id='hooks' AND subcategory_id IS NULL AND LOWER(name) LIKE '%rig%';
UPDATE products SET subcategory_id='sub_hooks_swivels' WHERE category_id='hooks' AND subcategory_id IS NULL AND LOWER(name) LIKE '%swivel%';
UPDATE products SET subcategory_id='sub_hooks_swivels' WHERE category_id='hooks' AND subcategory_id IS NULL AND LOWER(name) LIKE '%snap%';
UPDATE products SET subcategory_id='sub_boxes_boxes' WHERE category_id='boxes' AND subcategory_id IS NULL AND LOWER(name) LIKE '%box%';
UPDATE products SET subcategory_id='sub_boxes_bags' WHERE category_id='boxes' AND subcategory_id IS NULL AND LOWER(name) LIKE '%bag%';
UPDATE products SET subcategory_id='sub_boxes_bags' WHERE category_id='boxes' AND subcategory_id IS NULL AND LOWER(name) LIKE '%backpack%';
UPDATE products SET subcategory_id='sub_boxes_wallets' WHERE category_id='boxes' AND subcategory_id IS NULL AND LOWER(name) LIKE '%wallet%';
