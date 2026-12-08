<?php
/**
 * Emails for orders, payments and chat messages.
 *
 * Nothing here ever sends mail while the customer waits: each email is saved in the
 * email_outbox table and sent right after the page has finished responding. If sending
 * fails (Gmail hiccup, wrong password) it is retried a few times. Every function swallows
 * its own errors, so an email problem can never break an order.
 *
 * Optional setting in api/config.php, inside the 'mail' block:
 *   'admin_emails' => ['owner@gmail.com', 'staff@gmail.com'],   // blank = every admin account's email
 */
declare(strict_types=1);
require_once __DIR__ . '/mailer.php';

/* ---------- small helpers ---------- */

function mail_site_url(): string
{
    $cfg = require __DIR__ . '/config.php';
    if (!empty($cfg['paymongo']['site_url'])) { return rtrim((string)$cfg['paymongo']['site_url'], '/'); }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

function mail_peso(float $v): string
{
    return '₱' . number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2);
}

function mail_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function admin_emails(PDO $pdo): array
{
    $cfg = require __DIR__ . '/config.php';
    $list = $cfg['mail']['admin_emails'] ?? [];
    if (!is_array($list) || !$list) {
        $list = $pdo->query('SELECT email FROM admins')->fetchAll(PDO::FETCH_COLUMN);
    }
    return array_values(array_unique(array_filter(array_map('trim', $list), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
}

/** Branded wrapper, same look as the verification-code emails. */
function mail_layout(string $heading, string $bodyHtml, string $ctaLabel = '', string $ctaPath = ''): string
{
    $base = mail_site_url();
    // A logo image only works when the site is on a public address; on localhost show the name as text.
    $local = (bool)preg_match('#^https?://(localhost|127\.|10\.|192\.168\.|\[::1\])#i', $base);
    $logo = $local
        ? '<span style="font-size:19px;font-weight:bold;color:#ffffff;">Master Bait\'s Tackle</span>'
        : '<img src="' . mail_h($base) . '/images/logo-horizontal-dark.png" alt="Master Bait\'s Tackle" height="38" style="display:block;border:0;height:38px;color:#ffffff;font-size:18px;font-weight:bold;">';
    $cta = $ctaLabel === '' ? '' :
        '<div style="margin:26px 0 6px;"><a href="' . mail_h($base . '/' . ltrim($ctaPath, '/')) . '" style="display:inline-block;background:#F2542D;color:#ffffff;text-decoration:none;font-weight:bold;font-size:14px;padding:13px 24px;border-radius:10px;">' . mail_h($ctaLabel) . '</a></div>';
    return '<!DOCTYPE html><html><body style="margin:0;background:#F4F6F3;font-family:Arial,Helvetica,sans-serif;color:#12211F;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 14px;">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;">'
        . '<tr><td style="background:#1B4B4A;padding:18px 26px;">' . $logo . '</td></tr>'
        . '<tr><td style="padding:28px 26px 24px;">'
        . '<h2 style="margin:0 0 14px;font-size:21px;line-height:1.25;">' . mail_h($heading) . '</h2>'
        . $bodyHtml . $cta
        . '</td></tr>'
        . '<tr><td style="padding:16px 26px 22px;border-top:1px solid #E4E9E5;color:#7A8884;font-size:12px;line-height:1.6;">'
        . 'Master Bait\'s Tackle &middot; Fishing gear, Cebu<br>You\'re getting this because of activity on your account. Please don\'t reply to this email; use Messages in your account instead.'
        . '</td></tr></table></td></tr></table></body></html>';
}

function mail_p(string $text): string
{
    return '<p style="margin:0 0 14px;font-size:14.5px;line-height:1.65;color:#33423F;">' . $text . '</p>';
}

/* ---------- outbox: save now, send after the response ---------- */

function queue_email(PDO $pdo, string $to, string $subject, string $html, string $text, string $kind, ?string $orderId = null, ?string $dedupe = null, ?string $thread = null): void
{
    try {
        $pdo->prepare('INSERT IGNORE INTO email_outbox (to_email, subject, html, body_text, kind, order_id, dedupe_key, thread) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$to, str_cut($subject, 0, 250), $html, $text, $kind, $orderId, $dedupe ? str_cut($dedupe, 0, 190) : null, $thread]);
        schedule_outbox_delivery();
    } catch (Throwable $e) {
        error_log('email_outbox not ready (run database/migration_email_outbox.sql): ' . $e->getMessage());
    }
}

/** Send whatever is waiting once this request has been answered. */
function schedule_outbox_delivery(): void
{
    static $scheduled = false;
    if ($scheduled) { return; }
    $scheduled = true;
    ob_start();
    register_shutdown_function(function () {
        // 1) Answer the visitor first. PHP/Apache usually keep an output buffer open, so take
        //    everything that is buffered and send it in one piece with an explicit length.
        $out = '';
        while (ob_get_level() > 0) { $out = (string)ob_get_clean() . $out; }
        if (!headers_sent()) {
            header('Content-Encoding: identity');          // stops Apache from compressing (compression holds the response open)
            header('Connection: close');
            header('Content-Length: ' . strlen($out));
        }
        echo $out;
        if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); } else { @flush(); }
        // 2) Don't hold the session lock while we talk to the mail server.
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        ignore_user_abort(true);
        @set_time_limit(90);
        try { deliver_outbox(db(), 10); } catch (Throwable $e) { error_log('deliver_outbox: ' . $e->getMessage()); }
    });
}

/** Called from the bell's polling request: if mail is waiting (e.g. a retry), send it. */
function kick_outbox(PDO $pdo): void
{
    try {
        $q = $pdo->query("SELECT 1 FROM email_outbox WHERE status = 'queued' AND attempts < 5 AND next_try_at <= NOW() LIMIT 1");
        if ($q && $q->fetchColumn()) { schedule_outbox_delivery(); }
    } catch (Throwable $e) { }
}

function deliver_outbox(PDO $pdo, int $limit = 10): void
{
    $pdo->exec("UPDATE email_outbox SET status = 'queued' WHERE status = 'sending' AND claimed_at < (NOW() - INTERVAL 5 MINUTE)");
    $pdo->exec("UPDATE email_outbox SET status = 'failed' WHERE status = 'queued' AND created_at < (NOW() - INTERVAL 1 DAY)");
    $rows = $pdo->query("SELECT id, to_email, subject, html, body_text, attempts FROM email_outbox
                         WHERE status = 'queued' AND attempts < 5 AND next_try_at <= NOW() ORDER BY id LIMIT " . (int)$limit)->fetchAll();
    foreach ($rows as $r) {
        $claim = $pdo->prepare("UPDATE email_outbox SET status = 'sending', claimed_at = NOW(), attempts = attempts + 1 WHERE id = ? AND status = 'queued'");
        $claim->execute([$r['id']]);
        if ($claim->rowCount() !== 1) { continue; }   // another request took it
        $ok = false;
        try { $ok = send_mail($r['to_email'], $r['subject'], $r['html'], $r['body_text']); } catch (Throwable $e) { error_log('send_mail: ' . $e->getMessage()); }
        if ($ok) {
            $pdo->prepare("UPDATE email_outbox SET status = 'sent', sent_at = NOW(), last_error = NULL WHERE id = ?")->execute([$r['id']]);
        } else {
            $tries = (int)$r['attempts'] + 1;
            $pdo->prepare("UPDATE email_outbox SET status = ?, last_error = 'send failed (see the PHP error log)', next_try_at = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?")
                ->execute([$tries >= 5 ? 'failed' : 'queued', $tries * 2, $r['id']]);
        }
    }
}

/* ---------- order data + summary block ---------- */

function mail_order_data(PDO $pdo, string $oid): ?array
{
    $q = $pdo->prepare('SELECT o.*, c.email AS customer_email FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ?');
    $q->execute([$oid]);
    $o = $q->fetch();
    if (!$o) { return null; }
    $i = $pdo->prepare('SELECT product_name AS name, options, qty, price FROM order_items WHERE order_id = ? ORDER BY id');
    $i->execute([$oid]);
    $o['items'] = $i->fetchAll();
    return $o;
}

/** [html, text] for the items, totals, payment and delivery address. */
function mail_order_summary(array $o): array
{
    $rows = ''; $t = '';
    foreach ($o['items'] as $it) {
        $line = (float)$it['price'] * (int)$it['qty'];
        $opt = (string)($it['options'] ?? '');
        $rows .= '<tr><td style="padding:9px 0;border-bottom:1px solid #EEF1EE;font-size:14px;">' . mail_h((string)$it['name'])
              . ($opt !== '' ? '<br><span style="color:#7A8884;font-size:12.5px;">' . mail_h($opt) . '</span>' : '')
              . '<br><span style="color:#7A8884;font-size:12.5px;">Qty ' . (int)$it['qty'] . '</span></td>'
              . '<td align="right" style="padding:9px 0;border-bottom:1px solid #EEF1EE;font-size:14px;white-space:nowrap;vertical-align:top;">' . mail_peso($line) . '</td></tr>';
        $t .= '- ' . $it['name'] . ($opt !== '' ? ' (' . $opt . ')' : '') . ' x' . (int)$it['qty'] . '  ' . mail_peso($line) . "\n";
    }
    $ship = (float)$o['shipping_fee'];
    $tot = function (string $label, string $val, bool $bold = false) {
        return '<tr><td style="padding:5px 0;font-size:14px;color:#33423F;' . ($bold ? 'font-weight:bold;font-size:16px;' : '') . '">' . $label . '</td>'
             . '<td align="right" style="padding:5px 0;font-size:14px;' . ($bold ? 'font-weight:bold;font-size:16px;' : '') . '">' . $val . '</td></tr>';
    };
    $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 14px;">' . $rows . '</table>'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;">'
          . $tot('Subtotal', mail_peso((float)$o['subtotal']))
          . $tot('Shipping', $ship > 0 ? mail_peso($ship) : 'Free')
          . $tot('Total', mail_peso((float)$o['total']), true) . '</table>'
          . '<div style="background:#F4F6F3;border-radius:10px;padding:14px 16px;font-size:13.5px;line-height:1.6;color:#33423F;">'
          . '<b>Deliver to</b><br>' . mail_h((string)$o['customer_name']) . '<br>' . mail_h((string)$o['phone']) . '<br>' . nl2br(mail_h((string)$o['address'])) . '</div>';
    $text = $t . "\nSubtotal: " . mail_peso((float)$o['subtotal']) . "\nShipping: " . ($ship > 0 ? mail_peso($ship) : 'Free')
          . "\nTotal: " . mail_peso((float)$o['total']) . "\n\nDeliver to:\n" . $o['customer_name'] . "\n" . $o['phone'] . "\n" . $o['address'] . "\n";
    return [$html, $text];
}

/* ---------- customer emails ---------- */

function mail_order_status(PDO $pdo, string $oid, string $status): void
{
    try {
        if (!in_array($status, ['pending', 'shipped', 'completed', 'cancelled'], true)) { return; }   // "processing" stays in-app only
        $o = mail_order_data($pdo, $oid);
        if (!$o || !filter_var((string)$o['customer_email'], FILTER_VALIDATE_EMAIL)) { return; }
        $first = trim(explode(' ', trim((string)$o['customer_name']))[0] ?? '');
        $cfg = require __DIR__ . '/config.php';
        $mins = max(5, (int)($cfg['paymongo']['pending_minutes'] ?? 30));
        $online = $o['payment_method'] === 'online';
        $paid = $o['payment_status'] === 'paid';
        [$sumHtml, $sumText] = mail_order_summary($o);
        $total = mail_peso((float)$o['total']);
        $track = '';  $trackText = '';
        if (!empty($o['courier']) || !empty($o['tracking_number'])) {   // filled in by the shipping & tracking feature
            $track = mail_p('<b>Courier:</b> ' . mail_h((string)($o['courier'] ?? '')) . (!empty($o['tracking_number']) ? '<br><b>Tracking number:</b> ' . mail_h((string)$o['tracking_number']) : ''));
            $trackText = 'Courier: ' . ($o['courier'] ?? '') . (!empty($o['tracking_number']) ? "\nTracking number: " . $o['tracking_number'] : '') . "\n\n";
        }

        switch ($status) {
            case 'pending':
                $subject = "We got your order · $oid";
                $heading = $first !== '' ? "Thanks, $first! We got your order" : 'Thanks! We got your order';
                $intro = "Order <b>$oid</b> is in. We'll email you when it ships.";
                $pay = !$online ? "Payment: <b>Cash on delivery</b>. Please have $total ready when your parcel arrives."
                     : ($paid ? 'Payment: <b>received</b>. Thank you!' : "Payment: <b>online, not paid yet</b>. Please finish paying within $mins minutes or the order is released.");
                $payText = !$online ? "Payment: Cash on delivery. Please have $total ready when your parcel arrives."
                         : ($paid ? 'Payment: received. Thank you!' : "Payment: online, not paid yet. Please finish paying within $mins minutes or the order is released.");
                $body = mail_p($intro) . mail_p($pay) . $sumHtml;
                $text = "$heading\n\nOrder $oid is in. We'll email you when it ships.\n$payText\n\n$sumText";
                $cta = 'View my order';
                break;
            case 'shipped':
                $subject = "Your order is on its way · $oid";
                $heading = 'Your order is on its way';
                $body = mail_p("Good news! Order <b>$oid</b> has left our shop and is heading to you.") . $track
                      . ($online || $paid ? '' : mail_p("It's cash on delivery, so please have <b>$total</b> ready.")) . $sumHtml;
                $text = "$heading\n\nOrder $oid has left our shop and is heading to you.\n\n$trackText" . ($online || $paid ? '' : "It's cash on delivery, so please have $total ready.\n\n") . $sumText;
                $cta = 'View my order';
                break;
            case 'completed':
                $subject = "Your order was delivered · $oid";
                $heading = 'Your order was delivered';
                $body = mail_p("We marked order <b>$oid</b> as delivered. Please confirm you received everything. It takes one tap in your account.")
                      . mail_p('Something wrong with your items? Send us a message from your account and we will help.') . $sumHtml;
                $text = "$heading\n\nWe marked order $oid as delivered. Please confirm you received everything in your account.\nSomething wrong with your items? Send us a message from your account.\n\n$sumText";
                $cta = 'Confirm I received it';
                break;
            default: // cancelled
                $byMe = ($o['cancelled_by'] ?? '') === 'customer';
                $subject = $byMe ? "You cancelled your order · $oid" : "Your order was cancelled · $oid";
                $heading = $byMe ? 'You cancelled your order' : 'Your order was cancelled';
                if ($byMe) {
                    $why = $online && $paid ? "You already paid online, so we'll arrange your refund and message you once it's done."
                                            : "Nothing more to do, and you haven't been charged anything.";
                } else {
                    $why = $online && $paid ? "You already paid online for this order. Send us a message from your account and we'll sort out your refund."
                         : ($online ? "It wasn't paid in time, so we released the items back to stock."
                                    : 'If this is a surprise, send us a message from your account and we will help.');
                }
                $body = mail_p($byMe ? "As you asked, order <b>$oid</b> was cancelled." : "Order <b>$oid</b> was cancelled.") . mail_p($why) . $sumHtml;
                $text = "$heading\n\nOrder $oid was cancelled.\n" . strip_tags($why) . "\n\n$sumText";
                $cta = 'Open my account';
        }
        queue_email($pdo, (string)$o['customer_email'], $subject, mail_layout($heading, $body, $cta, 'customer-dashboard.html#orders'),
                    $text . "\nOpen your account: " . mail_site_url() . "/customer-dashboard.html#orders\n", 'order_' . $status, $oid, "order_$status:$oid:customer");
    } catch (Throwable $e) { error_log('mail_order_status: ' . $e->getMessage()); }
}

function mail_payment(PDO $pdo, string $oid, string $payStatus): void
{
    try {
        if (!in_array($payStatus, ['paid', 'refunded'], true)) { return; }
        $o = mail_order_data($pdo, $oid);
        if (!$o || !filter_var((string)$o['customer_email'], FILTER_VALIDATE_EMAIL)) { return; }
        $amt = mail_peso((float)$o['total']);
        if ($payStatus === 'paid') {
            $subject = "Payment received · $oid"; $heading = 'We got your payment';
            $line = "Thank you! We received <b>$amt</b> for order <b>$oid</b>. We'll start preparing it.";
        } else {
            $subject = "Payment refunded · $oid"; $heading = 'Your payment was refunded';
            $line = "We refunded <b>$amt</b> for order <b>$oid</b>. Depending on your bank or e-wallet, it may take a few days to show up.";
        }
        queue_email($pdo, (string)$o['customer_email'], $subject, mail_layout($heading, mail_p($line), 'View my order', 'customer-dashboard.html#orders'),
                    "$heading\n\n" . strip_tags($line) . "\n\nOpen your account: " . mail_site_url() . "/customer-dashboard.html#orders\n", 'payment_' . $payStatus, $oid, "pay_$payStatus:$oid:customer");
    } catch (Throwable $e) { error_log('mail_payment: ' . $e->getMessage()); }
}

/* ---------- shop (admin) emails ---------- */

function mail_admin_order(PDO $pdo, string $oid, string $customer, float $total, string $kind): void
{
    try {
        $o = mail_order_data($pdo, $oid);
        if (!$o) { return; }
        $paid = $kind === 'paid';
        $amt = mail_peso($total);
        $subject = ($paid ? 'Order paid' : 'New order') . " · $oid · $amt";
        $heading = $paid ? "Order $oid was paid online" : "New order from $customer";
        $how = $o['payment_method'] === 'online' ? ($paid ? 'Paid online' : 'Online payment (waiting for payment)') : 'Cash on delivery';
        [$sumHtml, $sumText] = mail_order_summary($o);
        $body = mail_p('<b>' . mail_h($customer) . '</b> &middot; ' . $amt . ' &middot; ' . mail_h($how)) . $sumHtml;
        $html = mail_layout($heading, $body, 'Open in admin', 'admin-dashboard.html#orders');
        $text = "$heading\n$customer · $amt · $how\n\n$sumText\nOpen in admin: " . mail_site_url() . "/admin-dashboard.html#orders\n";
        foreach (admin_emails($pdo) as $to) {
            queue_email($pdo, $to, $subject, $html, $text, $paid ? 'admin_paid' : 'admin_new_order', $oid, ($paid ? 'admin_paid' : 'admin_new') . ":$oid:$to");
        }
    } catch (Throwable $e) { error_log('mail_admin_order: ' . $e->getMessage()); }
}

/* ---------- chat messages (at most one email per chat per 10 minutes) ---------- */

function mail_new_message(PDO $pdo, string $toSide, int $customerId, string $preview, ?string $orderId = null): void
{
    try {
        $c = $pdo->prepare('SELECT name, email FROM customers WHERE id = ?');
        $c->execute([$customerId]);
        $cust = $c->fetch();
        if (!$cust) { return; }
        $thread = 'chat:' . $customerId . ':' . $toSide;
        $ref = $orderId ? " about order $orderId" : '';
        if ($toSide === 'admin') {
            $recipients = admin_emails($pdo);
            $subject = 'New message from ' . $cust['name'] . $ref;
            $heading = 'New message from ' . $cust['name'];
            $path = 'admin-dashboard.html#messages/' . $customerId; $cta = 'Reply';
        } else {
            $recipients = filter_var((string)$cust['email'], FILTER_VALIDATE_EMAIL) ? [(string)$cust['email']] : [];
            $subject = 'New message from Master Bait\'s' . $ref;
            $heading = 'You have a new message';
            $path = 'customer-dashboard.html#messages'; $cta = 'Read and reply';
        }
        $body = mail_p(($toSide === 'admin' ? mail_h((string)$cust['name']) . ' wrote' : 'Master Bait\'s wrote') . mail_h($ref) . ':')
              . '<div style="border-left:4px solid #57C9C4;background:#F4F6F3;border-radius:6px;padding:12px 16px;font-size:14.5px;line-height:1.6;color:#12211F;">' . mail_h($preview) . '</div>';
        $text = "$heading\n\n\"$preview\"\n\nOpen: " . mail_site_url() . "/$path\n";
        foreach ($recipients as $to) {
            $recent = $pdo->prepare("SELECT 1 FROM email_outbox WHERE kind = 'message' AND thread = ? AND to_email = ? AND created_at > (NOW() - INTERVAL 10 MINUTE) LIMIT 1");
            $recent->execute([$thread, $to]);
            if ($recent->fetchColumn()) { continue; }    // they were just emailed about this chat
            queue_email($pdo, $to, $subject, mail_layout($heading, $body, $cta, $path), $text, 'message', $orderId, null, $thread);
        }
    } catch (Throwable $e) { error_log('mail_new_message: ' . $e->getMessage()); }
}

/** To the shop: a customer cancelled their own order. */
function mail_admin_cancelled(PDO $pdo, string $oid, string $customer, bool $refundNeeded, string $reason): void
{
    try {
        $o = mail_order_data($pdo, $oid);
        if (!$o) { return; }
        $amt = mail_peso((float)$o['total']);
        $subject = 'Customer cancelled · ' . $oid . ($refundNeeded ? ' · refund needed' : '');
        $heading = $customer . ' cancelled order ' . $oid;
        [$sumHtml, $sumText] = mail_order_summary($o);
        $warn = $refundNeeded
            ? '<div style="background:#FCE9E4;border:1px solid #F2542D;border-radius:10px;padding:12px 16px;margin:0 0 14px;font-size:14px;line-height:1.55;color:#7A2A12;"><b>Refund needed.</b> They already paid ' . $amt . ' online. Refund it in your PayMongo dashboard, then mark the order refunded.</div>' : '';
        $body = mail_p('Reason: <b>' . mail_h($reason) . '</b>') . $warn . mail_p('The items went back into stock automatically.') . $sumHtml;
        $text = "$heading\nReason: $reason\n" . ($refundNeeded ? "REFUND NEEDED: they already paid $amt online. Refund it in PayMongo, then mark the order refunded.\n" : '') . "\n$sumText\nOpen in admin: " . mail_site_url() . "/admin-dashboard.html#orders\n";
        foreach (admin_emails($pdo) as $to) {
            queue_email($pdo, $to, $subject, mail_layout($heading, $body, 'Open in admin', 'admin-dashboard.html#orders'), $text, 'admin_cancelled', $oid, "admin_cancel:$oid:$to");
        }
    } catch (Throwable $e) { error_log('mail_admin_cancelled: ' . $e->getMessage()); }
}

/** A payment arrived for an order the customer had already cancelled: tell both sides a refund is due. */
function mail_paid_after_cancel(PDO $pdo, string $oid): void
{
    try {
        $o = mail_order_data($pdo, $oid);
        if (!$o) { return; }
        $amt = mail_peso((float)$o['total']);
        if (filter_var((string)$o['customer_email'], FILTER_VALIDATE_EMAIL)) {
            $line = "You cancelled order <b>$oid</b>, but a payment of <b>$amt</b> still went through. We'll refund it and message you once it's done.";
            queue_email($pdo, (string)$o['customer_email'], "We'll refund your payment · $oid", mail_layout('We received a payment for a cancelled order', mail_p($line), 'Open my account', 'customer-dashboard.html#orders'),
                        strip_tags($line) . "\n", 'payment_after_cancel', $oid, "pay_after_cancel:$oid:customer");
        }
        $warn = "<b>" . mail_h((string)$o['customer_name']) . "</b> cancelled order <b>$oid</b> but then paid $amt online. Please refund it in PayMongo.";
        foreach (admin_emails($pdo) as $to) {
            queue_email($pdo, $to, "Refund needed · $oid", mail_layout('Refund needed', mail_p($warn), 'Open in admin', 'admin-dashboard.html#orders'),
                        strip_tags($warn) . "\n", 'admin_refund_needed', $oid, "admin_refund:$oid:$to");
        }
    } catch (Throwable $e) { error_log('mail_paid_after_cancel: ' . $e->getMessage()); }
}

