<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/stock.php';
require __DIR__ . '/paymongo.php';
require_once __DIR__ . '/notify.php';

$pdo = db();

switch (method()) {

    case 'GET':
        expire_unpaid($pdo);
        // Admin sees every order; a logged-in customer sees only their own.
        if (current_admin_id()) {
            $orders = $pdo->query('SELECT * FROM orders ORDER BY created_at DESC')->fetchAll();
        } elseif ($cid = current_customer_id()) {
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
            $stmt->execute([$cid]);
            $orders = $stmt->fetchAll();
        } else {
            json_error('Log in to view orders.', 401);
        }

        if ($orders) {
            $ids = array_column($orders, 'id');
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders)");
            $stmt->execute($ids);
            $items = $stmt->fetchAll();
            $byOrder = [];
            foreach ($items as $it) {
                $byOrder[$it['order_id']][] = [
                    'name'  => $it['product_name'],
                    'options' => (string)($it['options'] ?? ''),
                    'qty'   => (int)$it['qty'],
                    'price' => (float)$it['price'],
                ];
            }
            foreach ($orders as &$o) {
                $o['items']        = $byOrder[$o['id']] ?? [];
                $o['subtotal']     = (float)$o['subtotal'];
                $o['shipping_fee'] = (float)$o['shipping_fee'];
                $o['total']        = (float)$o['total'];
                $o['date']         = substr($o['created_at'], 0, 10);
                $o['received_date'] = !empty($o['received_at']) ? substr((string)$o['received_at'], 0, 10) : null;
                $o['customer']     = $o['customer_name'];
            }
        }

        json_out(['orders' => $orders]);
        break;

    case 'POST':
        // Place a new order. Guests may fill a cart, but must log in to check out.
        if (!current_customer_id()) {
            json_error('Please login first to continue checking out!', 401);
        }
        $b = read_json_body();
        $name    = trim((string)($b['name'] ?? ''));
        $phone   = trim((string)($b['phone'] ?? ''));
        $address = trim((string)($b['address'] ?? ''));
        $items   = $b['items'] ?? [];
        $pay     = (string)($b['payment'] ?? '');
        if ($pay === '') { $pay = pm_online_enabled() ? 'online' : 'cod'; }
        if (!in_array($pay, ['online', 'cod'], true) || ($pay === 'online' && !pm_online_enabled()) || ($pay === 'cod' && !pm_cod_enabled())) {
            json_error('That payment method isn\'t available.');
        }

        if ($name === '' || $phone === '' || $address === '') {
            json_error('Please fill in your name, phone number and address.');
        }
        if (!is_array($items) || count($items) === 0) {
            json_error('Your cart is empty.');
        }

        // Re-price every line item from the DB so the client can't tamper with prices.
        $ids = array_map(fn($it) => (string)($it['id'] ?? ''), $items);
        $ids = array_values(array_filter($ids));
        if (!$ids) {
            json_error('Invalid cart items.');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id, name, price, stock, options FROM products WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        $catalog = [];
        foreach ($stmt->fetchAll() as $p) {
            $catalog[$p['id']] = $p;
        }

        $lineItems = [];
        $subtotal  = 0.0;
        foreach ($items as $it) {
            $pid = (string)($it['id'] ?? '');
            $qty = max(1, (int)($it['qty'] ?? 1));
            if (!isset($catalog[$pid])) {
                continue;
            }
            $p = $catalog[$pid];
            $optStr = build_options_string(decode_options_def($p['options']), $it['options'] ?? [], $p['name']);
            $lineItems[] = ['id' => $pid, 'name' => $p['name'], 'options' => $optStr, 'qty' => $qty, 'price' => (float)$p['price']];
            $subtotal += $qty * (float)$p['price'];
        }
        if (!$lineItems) {
            json_error('Invalid cart items.');
        }

        $shipping = $subtotal >= 3000 ? 0.0 : ($subtotal > 0 ? 120.0 : 0.0);
        $total    = $subtotal + $shipping;
        $customerId = current_customer_id(); // null for guest checkout

        $pdo->beginTransaction();
        try {
            // Order number: MBT-YYMM### (year, month, and which order of the month it is). FOR UPDATE makes simultaneous orders wait their turn.
            $ym = (new DateTime('now', new DateTimeZone('Asia/Manila')))->format('ym');
            $seq = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING(id, 9) AS UNSIGNED)), 0) FROM orders WHERE id REGEXP ? FOR UPDATE");
            $seq->execute(['^MBT-' . $ym . '[0-9]+$']);
            $orderId = 'MBT-' . $ym . str_pad((string)((int)$seq->fetchColumn() + 1), 3, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare(
                'INSERT INTO orders (id, customer_id, customer_name, phone, address, status, payment_method, subtotal, shipping_fee, total)
                 VALUES (?, ?, ?, ?, ?, "pending", ?, ?, ?, ?)'
            );
            $stmt->execute([$orderId, $customerId, $name, $phone, $address, $pay, $subtotal, $shipping, $total]);

            $itemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, options, qty, price) VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($lineItems as $li) {
                $itemStmt->execute([$orderId, $li['id'], $li['name'], $li['options'], $li['qty'], $li['price']]);
                // Take the stock only if enough is left (atomic, so two buyers can't both get the last one).
                $take = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?');
                $take->execute([$li['qty'], $li['id'], $li['qty']]);
                if ($take->rowCount() !== 1) {
                    throw new RuntimeException('Sorry, there isn\'t enough stock of "' . $li['name'] . '" for that quantity.');
                }
            }

            // Clear the customer's server-side cart, if any.
            if ($customerId) {
                $pdo->prepare('DELETE FROM cart_items WHERE customer_id = ?')->execute([$customerId]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $short = $e instanceof RuntimeException;
            json_error($short ? $e->getMessage() : 'Could not place the order. Please try again.', $short ? 409 : 500);
        }

        $checkoutUrl = null;
        if ($pay === 'online') {
            $sess = pm_create_session(['id' => $orderId, 'shipping_fee' => $shipping], $lineItems);
            if (!$sess) {
                $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$orderId]);
                release_stock($pdo, $orderId);
                json_error('Online payment isn\'t available right now. Please try again or choose another method.', 502);
            }
            $pdo->prepare('UPDATE orders SET paymongo_session = ? WHERE id = ?')->execute([$sess['id'], $orderId]);
            $checkoutUrl = $sess['url'];
        }

        // Tell the customer it landed, and tell the shop there's something new to process.
        notify_order_status($pdo, $orderId, 'pending');
        notify_admin_order($pdo, $orderId, $name, $total, 'new');

        json_out([
            'ok'       => true,
            'order_id' => $orderId,
            'total'    => $total,
            'payment'  => $pay,
            'checkout_url' => $checkoutUrl,
        ]);
        break;

    case 'PUT':
        // Admin: update an order's status.
        require_admin();
        $b = read_json_body();
        $id      = (string)($b['id'] ?? '');
        $status  = (string)($b['status'] ?? '');
        $payS    = (string)($b['payment_status'] ?? '');
        $allowed = ['pending', 'processing', 'shipped', 'completed', 'cancelled'];
        $cur = $pdo->prepare('SELECT status, payment_method, payment_status FROM orders WHERE id = ?');
        $cur->execute([$id]);
        $cur = $cur->fetch();
        if (!$cur) { json_error('Order not found.', 404); }
        // The dashboard says which status it was looking at. If the order has moved on since (e.g. the customer
        // just cancelled it), refuse instead of silently overriding or reopening it.
        $from = (string)($b['from'] ?? '');
        if ($status !== '' && $from !== '' && $from !== $cur['status']) {
            json_error('This order was just changed by someone else (for example, the customer cancelled it). Refresh to see the latest.', 409);
        }
        if ($payS !== '') {
            if (!in_array($payS, ['unpaid', 'paid', 'refunded'], true)) { json_error('Invalid payment status.'); }
            $pdo->prepare('UPDATE orders SET payment_status = ?, paid_at = IF(? = "paid", COALESCE(paid_at, NOW()), paid_at) WHERE id = ?')->execute([$payS, $payS, $id]);
            if ($payS !== $cur['payment_status']) { notify_payment($pdo, $id, $payS); }
        }
        if ($status !== '') {
            if (!in_array($status, $allowed, true)) { json_error('Invalid order status.'); }
            $paidNow = $payS !== '' ? $payS : $cur['payment_status'];
            if ($cur['payment_method'] === 'online' && $paidNow !== 'paid' && in_array($status, ['processing', 'shipped', 'completed'], true)) {
                json_error('This order hasn\'t been paid yet. Mark it as paid first, or wait for the payment.', 409);
            }
            if ($status !== $cur['status']) {
                // Only change the order if it is STILL in the state we just read. Otherwise someone else got there first
                // (for example the customer cancelled while you were pressing "Accept order") and we must not overwrite it.
                $claim = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ? AND status = ?');
                $claim->execute([$status, $id, $cur['status']]);
                if ($claim->rowCount() !== 1) {
                    json_error('This order was just changed by someone else (for example, the customer cancelled it). Refresh to see the latest.', 409);
                }
                if ($status === 'cancelled') {
                    release_stock($pdo, $id);                   // cancelled orders give their stock back
                } elseif ($cur['status'] === 'cancelled' && !reclaim_stock($pdo, $id)) {
                    $pdo->prepare('UPDATE orders SET status = ? WHERE id = ? AND status = ?')->execute(['cancelled', $id, $status]);   // put it back
                    json_error('Not enough stock to reopen this order.', 409);
                }
            } elseif ($status === 'cancelled') {
                release_stock($pdo, $id);                       // same as before: harmless repeat
            }
            try {   // remember who cancelled; clear it if the order is reopened
                if ($status === 'cancelled' && $cur['status'] !== 'cancelled') { $pdo->prepare("UPDATE orders SET cancelled_by = 'admin', cancel_reason = NULL, cancelled_at = NOW() WHERE id = ?")->execute([$id]); }
                elseif ($status !== 'cancelled' && $cur['status'] === 'cancelled') { $pdo->prepare('UPDATE orders SET cancelled_by = NULL, cancel_reason = NULL, cancelled_at = NULL WHERE id = ?')->execute([$id]); }
            } catch (Throwable $e) { }
            if ($status !== $cur['status']) {
                // Moving an order away from "completed" (or reopening it) voids the customer's confirmation.
                if ($cur['status'] === 'completed') { try { $pdo->prepare('UPDATE orders SET received_at = NULL WHERE id = ?')->execute([$id]); } catch (Throwable $e) { } }
                // "Undo" in the admin panel sends undo:true. If the customer hasn't seen the notice for the step being undone, take it back instead of sending a confusing second one.
                $retracted = false;
                if (!empty($b['undo']) && isset(ORDER_NOTES[$cur['status']])) {
                    try {
                        $f = $pdo->prepare('SELECT id FROM notifications WHERE recipient_type = "customer" AND order_id = ? AND type = ? AND is_read = 0 ORDER BY id DESC LIMIT 1');
                        $f->execute([$id, ORDER_NOTES[$cur['status']][0]]);
                        if ($nid = $f->fetchColumn()) { $pdo->prepare('DELETE FROM notifications WHERE id = ?')->execute([$nid]); $retracted = true; }
                    } catch (Throwable $e) { }
                }
                if (!$retracted) { notify_order_status($pdo, $id, $status); }
            }
            if ($status === 'completed' && $cur['payment_method'] === 'cod') {
                $pdo->prepare("UPDATE orders SET payment_status = 'paid', paid_at = COALESCE(paid_at, NOW()) WHERE id = ?")->execute([$id]);
            }
        }
        json_out(['ok' => true]);
        break;

    default:
        json_error('Method not allowed', 405);
}
