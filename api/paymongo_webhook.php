<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/stock.php';
require __DIR__ . '/paymongo.php';

// Register this URL in the PayMongo dashboard (Developers > Webhooks) for the event: checkout_session.payment.paid
$raw = file_get_contents('php://input') ?: '';
$j = json_decode($raw, true) ?: [];
$ev = $j['data'] ?? [];
$type = $ev['type'] ?? ($ev['attributes']['type'] ?? '');
$res = $ev['data'] ?? ($ev['attributes']['data'] ?? []);
if ($type !== 'checkout_session.payment.paid') { json_out(['ok' => true, 'ignored' => (string)$type]); }

$cs = (string)($res['id'] ?? '');
$ref = (string)($res['attributes']['reference_number'] ?? '');
$pdo = db();
$q = $pdo->prepare('SELECT id FROM orders WHERE id = ? OR paymongo_session = ? LIMIT 1');
$q->execute([$ref, $cs]);
$id = $q->fetchColumn();
if (!$id) { json_out(['ok' => true, 'note' => 'no matching order']); }

// Trust it if the signature checks out, or if PayMongo itself says the session is paid.
if (!pm_sig_ok($raw, $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '') && !(strpos($cs, 'cs_') === 0 && pm_session_paid($cs) === true)) {
    json_error('Could not verify this event.', 400);
}
mark_paid($pdo, (string)$id);
json_out(['ok' => true]);
