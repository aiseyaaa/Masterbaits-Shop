<?php
/**
 * Notification helpers shared by the order, payment and message endpoints.
 * Every function swallows errors on purpose: a notification problem (for example the
 * messaging migration hasn't been run yet) must never break placing or updating an order.
 */
declare(strict_types=1);
require_once __DIR__ . '/order_mail.php';   // the same events also go out as emails

const ORDER_NOTES = [
    'pending'    => ['order_placed',     'Order placed',        'We received your order and will start preparing it soon.'],
    'processing' => ['order_processing', 'Order is being prepared', 'We\'re packing your items.'],
    'shipped'    => ['order_shipped',    'Order shipped',       'Your order is on its way.'],
    'completed'  => ['order_completed',  'Order delivered',     'Your order is complete. Thank you for shopping with us!'],
    'cancelled'  => ['order_cancelled',  'Order cancelled',     'This order was cancelled. Message us if you have questions.'],
];

/** Add one notification. recipient: 'customer' (with the customer id) or 'admin' (id 0). */
function notify(PDO $pdo, string $rtype, ?int $rid, string $type, string $title, string $body = '', ?string $orderId = null, string $link = ''): void
{
    if ($rtype === 'customer' && !$rid) { return; }             // guest order: nobody to notify
    try {
        $pdo->prepare('INSERT INTO notifications (recipient_type, recipient_id, type, title, body, order_id, link) VALUES (?,?,?,?,?,?,?)')
            ->execute([$rtype, $rtype === 'admin' ? 0 : (int)$rid, $type, str_cut($title, 0, 190), str_cut($body, 0, 255), $orderId, $link]);
    } catch (Throwable $e) { /* tables missing: ignore */ }
}

/** "Your order moved to <status>" for the order's customer. */
function notify_order_status(PDO $pdo, string $orderId, string $status): void
{
    if (!isset(ORDER_NOTES[$status])) { return; }
    try {
        $q = $pdo->prepare('SELECT customer_id FROM orders WHERE id = ?');
        $q->execute([$orderId]);
        $cid = $q->fetchColumn();
        [$type, $title, $body] = ORDER_NOTES[$status];
        notify($pdo, 'customer', $cid ? (int)$cid : null, $type, $title . ' · ' . $orderId, $body, $orderId, 'customer-dashboard.html#orders');
        mail_order_status($pdo, $orderId, $status);
    } catch (Throwable $e) { }
}

function notify_payment(PDO $pdo, string $orderId, string $payStatus): void
{
    $text = ['paid' => ['payment_paid', 'Payment received', 'We got your payment. Thank you!'],
             'refunded' => ['payment_refunded', 'Payment refunded', 'Your payment was refunded.']];
    if (!isset($text[$payStatus])) { return; }
    try {
        $q = $pdo->prepare('SELECT customer_id FROM orders WHERE id = ?');
        $q->execute([$orderId]);
        $cid = $q->fetchColumn();
        [$type, $title, $body] = $text[$payStatus];
        notify($pdo, 'customer', $cid ? (int)$cid : null, $type, $title . ' · ' . $orderId, $body, $orderId, 'customer-dashboard.html#orders');
        mail_payment($pdo, $orderId, $payStatus);
    } catch (Throwable $e) { }
}

/** Tell the shop a customer confirmed the parcel arrived. */
function notify_admin_received(PDO $pdo, string $orderId, string $customer): void
{
    notify($pdo, 'admin', null, 'order_received', 'Order received · ' . $orderId, $customer . ' confirmed the order arrived.', $orderId, 'admin-dashboard.html#orders');
}

/** The admin inbox hears about new orders and paid online orders. */
function notify_admin_order(PDO $pdo, string $orderId, string $customer, float $total, string $kind): void
{
    $peso = '₱' . number_format($total, 0);
    if ($kind === 'paid') {
        notify($pdo, 'admin', null, 'order_paid', 'Order paid · ' . $orderId, $customer . ' paid ' . $peso . ' online.', $orderId, 'admin-dashboard.html#orders');
    } else {
        notify($pdo, 'admin', null, 'new_order', 'New order · ' . $orderId, $customer . ' · ' . $peso, $orderId, 'admin-dashboard.html#orders');
    }
    mail_admin_order($pdo, $orderId, $customer, $total, $kind);
}

/** A customer cancelled their own order. If they had already paid online, flag it so you refund them. */
function notify_admin_cancelled(PDO $pdo, string $orderId, string $customer, bool $refundNeeded, string $reason): void
{
    notify($pdo, 'admin', null, 'order_cancelled', 'Customer cancelled · ' . $orderId,
        $customer . ' cancelled it (' . $reason . ').' . ($refundNeeded ? ' Paid online: refund needed.' : ''),
        $orderId, 'admin-dashboard.html#orders');
    mail_admin_cancelled($pdo, $orderId, $customer, $refundNeeded, $reason);
}

/** Money arrived for an order the customer had already cancelled (they paid on the PayMongo page after cancelling). */
function notify_paid_after_cancel(PDO $pdo, string $orderId): void
{
    try {
        $q = $pdo->prepare('SELECT customer_id, customer_name FROM orders WHERE id = ?');
        $q->execute([$orderId]);
        $o = $q->fetch();
        if (!$o) { return; }
        notify($pdo, 'admin', null, 'payment_refund_needed', 'Refund needed · ' . $orderId,
            $o['customer_name'] . ' paid after cancelling this order.', $orderId, 'admin-dashboard.html#orders');
        notify($pdo, 'customer', $o['customer_id'] ? (int)$o['customer_id'] : null, 'payment_refund_needed', 'Payment received after cancelling · ' . $orderId,
            'You cancelled this order, so we\'ll refund your payment and message you when it\'s done.', $orderId, 'customer-dashboard.html#orders');
        mail_paid_after_cancel($pdo, $orderId);
    } catch (Throwable $e) { }
}

