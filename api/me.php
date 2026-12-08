<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

if (method() !== 'GET') {
    json_error('Method not allowed', 405);
}

$pdo = db();

if ($cid = current_customer_id()) {
    $stmt = $pdo->prepare('SELECT name, email, phone, address, city, zip FROM customers WHERE id = ?');
    $stmt->execute([$cid]);
    $row = $stmt->fetch();
    if ($row) {
        json_out(['role' => 'customer', 'profile' => $row]);
    }
}

if ($aid = current_admin_id()) {
    $stmt = $pdo->prepare('SELECT email FROM admins WHERE id = ?');
    $stmt->execute([$aid]);
    json_out(['role' => 'admin', 'profile' => ['name' => 'Admin', 'email' => (string)$stmt->fetchColumn()]]);
}

json_out(['role' => 'guest']);
