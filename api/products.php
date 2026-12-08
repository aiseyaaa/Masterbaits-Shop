<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();

switch (method()) {
    case 'GET':
        require_once __DIR__ . '/stock.php';
        expire_unpaid($pdo);   // unpaid online orders return their stock after the time limit
        // Public: anyone can browse the catalog.
        $rows = $pdo->query('SELECT id, category_id AS cat, subcategory_id AS sub, name, spec, price, stock, icon, badge, options, images FROM products ORDER BY category_id, name')->fetchAll();
        foreach ($rows as &$r) {
            $r['price'] = (float)$r['price'];
            $r['stock'] = (int)$r['stock'];
            $r['options'] = decode_options_def($r['options']);
            $r['images']  = decode_images($r['images']);
        }
        json_out(['products' => $rows]);
        break;

    case 'POST':
        // Admin: add a new product.
        require_admin();
        $b = read_json_body();
        $name = trim((string)($b['name'] ?? ''));
        if ($name === '') {
            json_error('Product needs a name.');
        }
        $id    = 'p' . time() . rand(100, 999);
        $cat   = (string)($b['cat'] ?? '');
        $price = (float)($b['price'] ?? 0);
        $spec  = trim((string)($b['spec'] ?? ''));
        $stock = (int)($b['stock'] ?? 0);
        $icon  = (string)($b['icon'] ?? 'i-fish');
        $opts  = json_encode(clean_options_def($b['options'] ?? []), JSON_UNESCAPED_UNICODE);
        $imgs  = json_encode(clean_images($b['images'] ?? []));
        $sub   = valid_sub($pdo, $cat, $b['sub'] ?? '');

        $stmt = $pdo->prepare(
            'INSERT INTO products (id, category_id, subcategory_id, name, spec, price, stock, icon, options, images) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$id, $cat, $sub, $name, $spec, $price, $stock, $icon, $opts, $imgs]);
        json_out(['ok' => true, 'id' => $id]);
        break;

    case 'PUT':
        // Admin: update an existing product (full edit, or partial e.g. price/stock only).
        require_admin();
        $b  = read_json_body();
        $id = (string)($b['id'] ?? '');
        if ($id === '') {
            json_error('Missing product id.');
        }
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $stmt->execute([$id]);
        $existing = $stmt->fetch();
        if (!$existing) {
            json_error('Product not found.', 404);
        }

        $name  = array_key_exists('name', $b) ? trim((string)$b['name']) : $existing['name'];
        $cat   = array_key_exists('cat', $b) ? (string)$b['cat'] : $existing['category_id'];
        $price = array_key_exists('price', $b) ? (float)$b['price'] : (float)$existing['price'];
        $spec  = array_key_exists('spec', $b) ? trim((string)$b['spec']) : $existing['spec'];
        $stock = array_key_exists('stock', $b) ? (int)$b['stock'] : (int)$existing['stock'];
        $icon  = array_key_exists('icon', $b) ? (string)$b['icon'] : $existing['icon'];
        $opts  = array_key_exists('options', $b)
            ? json_encode(clean_options_def($b['options']), JSON_UNESCAPED_UNICODE)
            : $existing['options'];
        $imgs  = array_key_exists('images', $b)
            ? json_encode(clean_images($b['images']))
            : $existing['images'];
        if (array_key_exists('sub', $b)) {
            $sub = valid_sub($pdo, $cat, $b['sub']);
        } else {
            $sub = $cat === $existing['category_id'] ? $existing['subcategory_id'] : null;
        }

        $stmt = $pdo->prepare(
            'UPDATE products SET category_id=?, subcategory_id=?, name=?, spec=?, price=?, stock=?, icon=?, options=?, images=? WHERE id=?'
        );
        $stmt->execute([$cat, $sub, $name, $spec, $price, $stock, $icon, $opts, $imgs, $id]);
        json_out(['ok' => true]);
        break;

    case 'DELETE':
        // Admin: remove a product.
        require_admin();
        $id = (string)($_GET['id'] ?? '');
        if ($id === '') {
            $b  = read_json_body();
            $id = (string)($b['id'] ?? '');
        }
        if ($id === '') {
            json_error('Missing product id.');
        }
        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$id]);
        json_out(['ok' => true]);
        break;

    default:
        json_error('Method not allowed', 405);
}
