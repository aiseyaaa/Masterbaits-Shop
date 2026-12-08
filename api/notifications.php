<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

/*
 * The bell. Works for whoever is logged in (customer or admin).
 *   GET            -> {notifications: [...latest 30], unread, messages_unread}   (the page polls this)
 *   PUT {id}       -> mark one as read
 *   PUT {all:true} -> mark everything as read
 */
$isAdmin = (bool)current_admin_id();
$cid = current_customer_id();
if (!$isAdmin && !$cid) { json_error('Not logged in.', 401); }
$rt  = $isAdmin ? 'admin' : 'customer';
$rid = $isAdmin ? 0 : (int)$cid;
$pdo = db();

try {
    if (method() === 'GET') {
        require_once __DIR__ . '/order_mail.php';
        kick_outbox($pdo);                       // retries any email that failed to send earlier
        if ($isAdmin) { require_once __DIR__ . '/stock.php'; expire_unpaid($pdo); }   // so "cancelled: not paid in time" shows up without anyone opening Orders
        $q = $pdo->prepare('SELECT id, type, title, body, order_id, link, is_read, UNIX_TIMESTAMP(created_at) AS ts
                            FROM notifications WHERE recipient_type = ? AND recipient_id = ? ORDER BY id DESC LIMIT 30');
        $q->execute([$rt, $rid]);
        $rows = $q->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['is_read'] = (bool)$r['is_read']; $r['ts'] = (int)$r['ts']; }
        $c = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE recipient_type = ? AND recipient_id = ? AND is_read = 0');
        $c->execute([$rt, $rid]);
        // Unread chat messages (for the "Messages" tab badge).
        if ($isAdmin) {
            $m = (int)$pdo->query('SELECT COUNT(*) FROM messages WHERE sender = "customer" AND read_at IS NULL')->fetchColumn();
        } else {
            $mq = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE customer_id = ? AND sender = "admin" AND read_at IS NULL');
            $mq->execute([$cid]);
            $m = (int)$mq->fetchColumn();
        }
        json_out(['notifications' => $rows, 'unread' => (int)$c->fetchColumn(), 'messages_unread' => $m]);
    }

    if (method() === 'PUT') {
        $b = read_json_body();
        if (!empty($b['all'])) {
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE recipient_type = ? AND recipient_id = ? AND is_read = 0')->execute([$rt, $rid]);
        } else {
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND recipient_type = ? AND recipient_id = ?')->execute([(int)($b['id'] ?? 0), $rt, $rid]);
        }
        json_out(['ok' => true]);
    }
    json_error('Method not allowed', 405);
} catch (PDOException $e) {
    // Migration not run yet: act like an empty bell instead of erroring on every page.
    json_out(['notifications' => [], 'unread' => 0, 'messages_unread' => 0, 'setup_needed' => true]);
}
