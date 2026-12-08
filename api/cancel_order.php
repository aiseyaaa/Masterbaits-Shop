<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/stock.php';
require_once __DIR__ . '/notify.php';

/*
 * POST {order_id, reason, note?}  -- a logged-in customer cancels THEIR OWN order.
 * Allowed only while the order is still "pending" (the shop hasn't accepted it yet).
 * After that the customer is pointed to the chat. The status change is one atomic
 * UPDATE, so it can't race with the shop pressing "Accept order" at the same moment.
 */
if (method() !== 'POST') { json_error('Method not allowed', 405); }
$cid = require_customer();
$b   = read_json_body();
$id  = (string)($b['order_id'] ?? '');

$REASONS = ['Ordered by mistake', 'Want to change items or size', 'Want to change the delivery address',
            'Found a better price', 'Delivery will take too long', 'Other'];
$reason = (string)($b['reason'] ?? '');
if (!in_array($reason, $REASONS, true)) { json_error('Please choose a reason.'); }
$note = trim(preg_replace('/\s+/', ' ', (string)($b['note'] ?? '')));
$reasonText = str_cut($note !== '' ? $reason . ': ' . $note : $reason, 0, 255);

$pdo = db();
try {
    $q = $pdo->prepare('SELECT id, status, payment_method, payment_status, customer_name FROM orders WHERE id = ? AND customer_id = ?');
    $q->execute([$id, $cid]);
    $o = $q->fetch();
    if (!$o) { json_error('Order not found.', 404); }

    if ($o['status'] === 'cancelled') { json_out(['ok' => true, 'already' => true]); }
    if ($o['status'] === 'processing') {
        json_error('We\'ve already started preparing this order. Send us a message and we\'ll try to stop it.', 409);
    }
    if ($o['status'] !== 'pending') {
        json_error('This order has already shipped, so it can\'t be cancelled here. If something is wrong, send us a message.', 409);
    }

    $pdo->beginTransaction();            // cancel + return the stock together, so nothing can slip in between
    $u = $pdo->prepare("UPDATE orders SET status = 'cancelled', cancelled_by = 'customer', cancel_reason = ?, cancelled_at = NOW()
                        WHERE id = ? AND customer_id = ? AND status = 'pending'");
    $u->execute([$reasonText, $id, $cid]);
    if ($u->rowCount() !== 1) {
        $pdo->rollBack();
        $now = $pdo->prepare('SELECT status FROM orders WHERE id = ? AND customer_id = ?');
        $now->execute([$id, $cid]);
        if ($now->fetchColumn() === 'cancelled') { json_out(['ok' => true, 'already' => true]); }   // cancelled in the meantime
        json_error('The shop just started working on this order, so it can\'t be cancelled here. Send us a message and we\'ll help.', 409);
    }

    release_stock($pdo, $id);                                   // the items go back on the shelf
    $pdo->commit();
    $refund = $o['payment_method'] === 'online' && $o['payment_status'] === 'paid';
    notify_order_status($pdo, $id, 'cancelled');                // the customer's own bell + confirmation email
    notify_admin_cancelled($pdo, $id, (string)$o['customer_name'], $refund, $reasonText);

    json_out(['ok' => true, 'refund_needed' => $refund]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    json_error('Cancelling isn\'t set up yet. Run database/migration_cancel.sql once.', 500);
}
