<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();
$cid = require_customer();

switch (method()) {
    case 'GET':
        $stmt = $pdo->prepare('SELECT name, email, phone, address, city, zip FROM customers WHERE id = ?');
        $stmt->execute([$cid]);
        json_out(['profile' => $stmt->fetch()]);
        break;

    case 'PUT':
        $b = read_json_body();
        $name    = trim((string)($b['name'] ?? ''));
        $phone   = trim((string)($b['phone'] ?? ''));
        $address = trim((string)($b['address'] ?? ''));
        $city    = trim((string)($b['city'] ?? ''));
        $zip     = trim((string)($b['zip'] ?? ''));

        if ($name === '') {
            json_error('Name is required.');
        }

        $stmt = $pdo->prepare('UPDATE customers SET name=?, phone=?, address=?, city=?, zip=? WHERE id=?');
        $stmt->execute([$name, $phone, $address, $city, $zip, $cid]);
        json_out(['ok' => true]);
        break;

    default:
        json_error('Method not allowed', 405);
}
