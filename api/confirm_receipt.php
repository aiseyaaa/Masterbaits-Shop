<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/notify.php';

// POST {order_id} — a logged-in customer confirms their order arrived.
// Only works on their own order, and only once the shop has marked it completed.
if (method() !== 'POST') { json_error('Method not allowed', 405); }
$cid = require_customer();
$id = (string)(read_json_body()['order_id'] ?? '');
$pdo = db();
try {
    $q = $pdo->prepare('SELECT id, status, customer_name, received_at FROM orders WHERE id = ? AND customer_id = ?');
    $q->execute([$id, $cid]);
    $o = $q->fetch();
    if (!$o) { json_error('Order not found.', 404); }
    if ($o['status'] !== 'completed') { json_error('You can confirm once the shop marks the order as delivered.', 409); }
    if (!empty($o['received_at'])) { json_out(['ok' => true, 'already' => true]); }
    $u = $pdo->prepare("UPDATE orders SET received_at = NOW() WHERE id = ? AND received_at IS NULL AND status = 'completed'");
    $u->execute([$id]);
    if ($u->rowCount() === 1) { notify_admin_received($pdo, $id, (string)$o['customer_name']); }
    json_out(['ok' => true]);
} catch (PDOException $e) {
    json_error('Order confirmation isn\'t set up yet. Run database/migration_received.sql once.', 500);
}
