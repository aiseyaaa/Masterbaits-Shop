<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth_codes.php';

// Step 1 of password recovery: email a reset code.
// Always answers the same way so it can't be used to find out which emails have accounts.
if (method() !== 'POST') {
    json_error('Method not allowed', 405);
}

$body  = read_json_body();
$email = trim(strtolower((string)($body['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('Please enter a valid email address.');
}

$pdo = db();

$type = null;
$stmt = $pdo->prepare('SELECT 1 FROM customers WHERE email = ?');
$stmt->execute([$email]);
if ($stmt->fetchColumn()) {
    $type = 'customer';
} else {
    $stmt = $pdo->prepare('SELECT 1 FROM admins WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        $type = 'admin';
    }
}

if ($type !== null) {
    $result = issue_code($pdo, $email, 'reset', $type);
    if ($result === 'throttled') {
        json_error('Please wait a minute before asking for another code.', 429);
    }
    if ($result === 'failed') {
        error_log('Password reset email could not be sent to ' . $email);
    }
}

json_out(['ok' => true, 'message' => 'If an account exists for that email, we\'ve sent a 6-digit code.']);
