<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();
$cid = require_customer();

switch (method()) {
    case 'GET':
        // Returns a simple { productId: qty } map, same shape the front-end already used.
        $stmt = $pdo->prepare('SELECT product_id, options, qty FROM cart_items WHERE customer_id = ?');
        $stmt->execute([$cid]);
        $cart = [];
        foreach ($stmt->fetchAll() as $row) {
            // Key is the product id, or "id::Type: Spinning, Series: 1000" when options were chosen.
            $key = $row['product_id'] . ($row['options'] !== '' ? '::' . $row['options'] : '');
            $cart[$key] = (int)$row['qty'];
        }
        json_out(['cart' => $cart]);
        break;

    case 'POST':
        // Set (or clear, if qty <= 0) the quantity for one product.
        $b   = read_json_body();
        $pid = (string)($b['product_id'] ?? '');
        $qty = (int)($b['qty'] ?? 0);
        $opts = str_cut(trim((string)($b['options'] ?? '')), 0, 250);
        if ($pid === '') {
            json_error('Missing product id.');
        }
        if ($qty <= 0) {
            $stmt = $pdo->prepare('DELETE FROM cart_items WHERE customer_id = ? AND product_id = ? AND options = ?');
            $stmt->execute([$cid, $pid, $opts]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO cart_items (customer_id, product_id, options, qty) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE qty = VALUES(qty)'
            );
            $stmt->execute([$cid, $pid, $opts, $qty]);
        }
        json_out(['ok' => true]);
        break;

    case 'DELETE':
        // Clear the whole cart (e.g. after placing an order).
        $stmt = $pdo->prepare('DELETE FROM cart_items WHERE customer_id = ?');
        $stmt->execute([$cid]);
        json_out(['ok' => true]);
        break;

    default:
        json_error('Method not allowed', 405);
}
