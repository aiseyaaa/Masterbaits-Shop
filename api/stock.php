<?php
/** Stock + payment bookkeeping shared by the order, payment and webhook endpoints. */
declare(strict_types=1);
require_once __DIR__ . '/notify.php';

function order_lines(PDO $pdo, string $oid): array
{
    $s = $pdo->prepare('SELECT product_id, product_name AS name, options, qty, price FROM order_items WHERE order_id = ?');
    $s->execute([$oid]);
    return $s->fetchAll();
}

/** Give an order's stock back (cancel / unpaid expiry). Safe to call twice. */
function release_stock(PDO $pdo, string $oid): void
{
    $u = $pdo->prepare('UPDATE orders SET stock_held = 0 WHERE id = ? AND stock_held = 1');
    $u->execute([$oid]);
    if ($u->rowCount() !== 1) { return; }
    $s = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
    foreach (order_lines($pdo, $oid) as $l) {
        if ($l['product_id']) { $s->execute([$l['qty'], $l['product_id']]); }
    }
}

/** Take the stock again (reopened order / late payment). False if any item is short. */
function reclaim_stock(PDO $pdo, string $oid): bool
{
    $pdo->beginTransaction();
    try {
        $u = $pdo->prepare('UPDATE orders SET stock_held = 1 WHERE id = ? AND stock_held = 0');
        $u->execute([$oid]);
        if ($u->rowCount() === 1) {
            $s = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?');
            foreach (order_lines($pdo, $oid) as $l) {
                if (!$l['product_id']) { continue; }
                $s->execute([$l['qty'], $l['product_id'], $l['qty']]);
                if ($s->rowCount() !== 1) { $pdo->rollBack(); return false; }
            }
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        return false;
    }
}

/** Cancel online orders nobody paid for in time and return their stock. */
function expire_unpaid(PDO $pdo): void
{
    try {
        $cfg = require __DIR__ . '/config.php';
        $m = max(5, (int)($cfg['paymongo']['pending_minutes'] ?? 30));
        $ids = $pdo->query("SELECT id FROM orders WHERE payment_method = 'online' AND payment_status = 'unpaid' AND status = 'pending' AND created_at < (NOW() - INTERVAL $m MINUTE)")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $c = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ? AND payment_status = 'unpaid'");
            $c->execute([$id]);
            release_stock($pdo, (string)$id);
            if ($c->rowCount() === 1) {
                try { $pdo->prepare("UPDATE orders SET cancelled_by = 'system', cancelled_at = NOW() WHERE id = ? AND status = 'cancelled' AND cancelled_by IS NULL")->execute([$id]); } catch (Throwable $e) { }
                notify_order_status($pdo, (string)$id, 'cancelled');
            }
        }
    } catch (Throwable $e) { /* payments migration not applied yet: ignore */ }
}

/** Mark an order paid. If it was already cancelled (paid after the time limit), try to bring it back. */
function mark_paid(PDO $pdo, string $id): void
{
    $u = $pdo->prepare("UPDATE orders SET payment_status = 'paid', paid_at = COALESCE(paid_at, NOW()) WHERE id = ? AND payment_status <> 'paid'");
    $u->execute([$id]);
    $newlyPaid = $u->rowCount() === 1;
    $s = $pdo->prepare('SELECT status FROM orders WHERE id = ?');
    $s->execute([$id]);
    $status = $s->fetchColumn();
    // If the CUSTOMER cancelled this order, a late payment must not quietly bring it back:
    // it stays cancelled and the shop is told to refund.
    $byCustomer = false;
    try { $cb = $pdo->prepare('SELECT cancelled_by FROM orders WHERE id = ?'); $cb->execute([$id]); $byCustomer = $cb->fetchColumn() === 'customer'; } catch (Throwable $e) { }
    if ($status === 'cancelled' && !$byCustomer && reclaim_stock($pdo, $id)) {
        $pdo->prepare("UPDATE orders SET status = 'pending' WHERE id = ?")->execute([$id]);
    }
    if ($newlyPaid && $status === 'cancelled' && $byCustomer) { notify_paid_after_cancel($pdo, $id); return; }
    if ($newlyPaid) {
        notify_payment($pdo, $id, 'paid');
        $o = $pdo->prepare('SELECT customer_name, total FROM orders WHERE id = ?');
        $o->execute([$id]);
        if ($r = $o->fetch()) { notify_admin_order($pdo, $id, (string)$r['customer_name'], (float)$r['total'], 'paid'); }
    }
}
