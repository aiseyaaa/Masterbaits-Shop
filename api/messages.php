<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/notify.php';

/*
 * Customer <-> admin messaging. One conversation per customer.
 *
 * Customer:  GET                       -> my conversation
 *            POST {body, order_id?}    -> send to the shop
 *            PUT                       -> mark the shop's replies as read
 * Admin:     GET                       -> list of conversations (newest first)
 *            GET  ?customer=ID         -> one conversation (+ who the customer is)
 *            POST {customer_id, body, order_id?} -> reply / start a chat about an order
 *            PUT  {customer_id}        -> mark the customer's messages as read
 */
$pdo = db();
$isAdmin = (bool)current_admin_id();
$cid     = current_customer_id();
if (!$isAdmin && !$cid) { json_error('Please log in to use messages.', 401); }

function thread(PDO $pdo, int $customerId): array
{
    $q = $pdo->prepare('SELECT id, sender, order_id, body, read_at IS NOT NULL AS is_read, UNIX_TIMESTAMP(created_at) AS ts
                        FROM messages WHERE customer_id = ? ORDER BY id DESC LIMIT 300');
    $q->execute([$customerId]);
    $rows = array_reverse($q->fetchAll());
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['is_read'] = (bool)$r['is_read']; $r['ts'] = (int)$r['ts']; }
    return $rows;
}

/** An order id the customer is allowed to mention (their own), else null. */
function own_order(PDO $pdo, int $customerId, $orderId): ?string
{
    $orderId = trim((string)$orderId);
    if ($orderId === '') { return null; }
    $q = $pdo->prepare('SELECT id FROM orders WHERE id = ? AND customer_id = ?');
    $q->execute([$orderId, $customerId]);
    $id = $q->fetchColumn();
    return $id ? (string)$id : null;
}

try {
    switch (method()) {

        case 'GET':
            if (!$isAdmin) { json_out(['messages' => thread($pdo, $cid)]); }
            if (isset($_GET['customer'])) {
                $id = (int)$_GET['customer'];
                $c = $pdo->prepare('SELECT id, name, email, phone FROM customers WHERE id = ?');
                $c->execute([$id]);
                $cust = $c->fetch();
                if (!$cust) { json_error('Customer not found.', 404); }
                json_out(['customer' => $cust, 'messages' => thread($pdo, $id)]);
            }
            $rows = $pdo->query(
                'SELECT c.id AS customer_id, c.name, c.email,
                        m.body AS last_body, m.sender AS last_sender, UNIX_TIMESTAMP(m.created_at) AS last_ts,
                        (SELECT COUNT(*) FROM messages u WHERE u.customer_id = c.id AND u.sender = "customer" AND u.read_at IS NULL) AS unread
                 FROM customers c
                 JOIN messages m ON m.id = (SELECT MAX(id) FROM messages WHERE customer_id = c.id)
                 ORDER BY m.id DESC LIMIT 200'
            )->fetchAll();
            foreach ($rows as &$r) { $r['customer_id'] = (int)$r['customer_id']; $r['unread'] = (int)$r['unread']; $r['last_ts'] = (int)$r['last_ts']; }
            json_out(['conversations' => $rows]);
            break;

        case 'POST':
            $b = read_json_body();
            $body = trim((string)($b['body'] ?? ''));
            if ($body === '') { json_error('Type a message first.'); }
            if (str_cut($body, 0, 2001) !== str_cut($body, 0, 2000)) { json_error('That message is too long (2000 characters max).'); }

            if ($isAdmin) {
                $target = (int)($b['customer_id'] ?? 0);
                $c = $pdo->prepare('SELECT name FROM customers WHERE id = ?');
                $c->execute([$target]);
                if (!$c->fetchColumn()) { json_error('Customer not found.', 404); }
                $sender = 'admin';
            } else {
                $target = $cid;
                $sender = 'customer';
                // Light flood guard: 20 messages a minute is plenty for a human.
                $f = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE customer_id = ? AND sender = "customer" AND created_at > (NOW() - INTERVAL 1 MINUTE)');
                $f->execute([$target]);
                if ((int)$f->fetchColumn() >= 20) { json_error('You\'re sending messages too fast. Please wait a moment.', 429); }
            }
            $orderId = own_order($pdo, $target, $b['order_id'] ?? '');
            $pdo->prepare('INSERT INTO messages (customer_id, sender, order_id, body) VALUES (?,?,?,?)')
                ->execute([$target, $sender, $orderId, $body]);
            $newId = (int)$pdo->lastInsertId();

            // Notify the other side. If they already have an unread "new message" notice for this chat, refresh it instead of piling up one per message.
            $preview = str_cut(preg_replace('/\s+/', ' ', $body), 0, 120);
            $ref = $orderId ? ' · ' . $orderId : '';
            if ($isAdmin) {
                $rt = 'customer'; $rid = $target; $title = 'New message from Master Bait\'s' . $ref; $link = 'customer-dashboard.html#messages';
            } else {
                $n = $pdo->prepare('SELECT name FROM customers WHERE id = ?'); $n->execute([$target]);
                $rt = 'admin'; $rid = 0; $title = 'Message from ' . $n->fetchColumn() . $ref; $link = 'admin-dashboard.html#messages/' . $target;
            }
            try {
                $u = $pdo->prepare('UPDATE notifications SET title = ?, body = ?, order_id = ?, created_at = NOW()
                                    WHERE recipient_type = ? AND recipient_id = ? AND type = "message" AND is_read = 0 AND link = ?');
                $u->execute([$title, $preview, $orderId, $rt, $rid, $link]);
                if ($u->rowCount() === 0) { notify($pdo, $rt, $rid, 'message', $title, $preview, $orderId, $link); }
            } catch (Throwable $e) { }
            mail_new_message($pdo, $isAdmin ? 'customer' : 'admin', $target, $preview, $orderId);   // email too (max one per chat per 10 min)
            json_out(['ok' => true, 'id' => $newId]);
            break;

        case 'PUT':
            if ($isAdmin) {
                $target = (int)(read_json_body()['customer_id'] ?? 0);
                $from = 'customer'; $rt = 'admin'; $rid = 0; $link = 'admin-dashboard.html#messages/' . $target;
            } else {
                $target = $cid;
                $from = 'admin'; $rt = 'customer'; $rid = $cid; $link = 'customer-dashboard.html#messages';
            }
            $pdo->prepare('UPDATE messages SET read_at = NOW() WHERE customer_id = ? AND sender = ? AND read_at IS NULL')->execute([$target, $from]);
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE recipient_type = ? AND recipient_id = ? AND type = "message" AND link = ?')->execute([$rt, $rid, $link]);
            json_out(['ok' => true]);
            break;

        default:
            json_error('Method not allowed', 405);
    }
} catch (PDOException $e) {
    json_error('Messaging isn\'t set up yet. Run database/migration_messages.sql once.', 500);
}
