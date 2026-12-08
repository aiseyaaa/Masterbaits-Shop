<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth_codes.php';

if (method() !== 'POST') {
    json_error('Method not allowed', 405);
}

$body  = read_json_body();
$email = trim(strtolower((string)($body['email'] ?? '')));
$code  = (string)($body['code'] ?? '');

if ($email === '' || $code === '') {
    json_error('Please enter the 6-digit code we emailed you.');
}

$pdo = db();
$res = check_code($pdo, $email, 'verify', $code);
if (!$res['ok']) {
    json_error($res['error'], 400);
}

$pdo->prepare('UPDATE customers SET email_verified = 1 WHERE email = ?')->execute([$email]);

$stmt = $pdo->prepare('SELECT id, name, email, phone, address, city, zip FROM customers WHERE email = ?');
$stmt->execute([$email]);
$row = $stmt->fetch();
if (!$row) {
    json_error('Account not found.', 404);
}

session_regenerate_id(true);
unset($_SESSION['admin_id']);
$_SESSION['customer_id'] = (int)$row['id'];
unset($row['id']);

json_out(['ok' => true, 'profile' => $row]);
