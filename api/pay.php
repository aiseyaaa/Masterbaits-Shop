<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/stock.php';
require __DIR__ . '/paymongo.php';

// GET            -> which payment methods the shop offers (public)
// GET ?verify=ID -> ask PayMongo whether this customer's order was paid (used when they come back)
// POST {order_id}-> new PayMongo checkout link for an unpaid online order ("Pay now")
if (method() === 'GET' && !isset($_GET['verify'])) {
    json_out(['online' => pm_online_enabled(), 'cod' => pm_cod_enabled()]);
}

$cid = current_customer_id();
if (!$cid) { json_error('Please log in first.', 401); }
$pdo = db();
$id = method() === 'POST' ? (string)(read_json_body()['order_id'] ?? '') : (string)($_GET['verify'] ?? '');
$st = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND customer_id = ?');
$st->execute([$id, $cid]);
$o = $st->fetch();
if (!$o) { json_error('Order not found.', 404); }

if (method() === 'GET') {
    if ($o['payment_status'] !== 'paid' && $o['payment_method'] === 'online' && $o['paymongo_session'] && pm_session_paid((string)$o['paymongo_session']) === true) {
        mark_paid($pdo, $id);
        $o['payment_status'] = 'paid';
    }
    json_out(['payment_status' => $o['payment_status']]);
}

if ($o['payment_method'] !== 'online' || $o['payment_status'] === 'paid') { json_error('This order doesn\'t need an online payment.', 409); }
if ($o['status'] === 'cancelled') { json_error('This order was cancelled. Please place a new order.', 409); }
$lines = order_lines($pdo, $id);
$s = pm_create_session($o, $lines);
if (!$s) { json_error('Online payment isn\'t available right now. Please try again shortly.', 502); }
$pdo->prepare('UPDATE orders SET paymongo_session = ? WHERE id = ?')->execute([$s['id'], $id]);
json_out(['ok' => true, 'checkout_url' => $s['url']]);
