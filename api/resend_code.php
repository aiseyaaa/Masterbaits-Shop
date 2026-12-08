<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth_codes.php';

// Re-sends the sign-up verification code. Always answers the same way so it
// can't be used to find out which emails have accounts.
if (method() !== 'POST') {
    json_error('Method not allowed', 405);
}

$body  = read_json_body();
$email = trim(strtolower((string)($body['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('Please enter a valid email address.');
}

$pdo = db();
$stmt = $pdo->prepare('SELECT email_verified FROM customers WHERE email = ?');
$stmt->execute([$email]);
$row = $stmt->fetch();

if ($row && (int)$row['email_verified'] === 0) {
    $result = issue_code($pdo, $email, 'verify', 'customer');
    if ($result === 'throttled') {
        json_error('Please wait a minute before asking for another code.', 429);
    }
    if ($result === 'failed') {
        json_error('We couldn\'t send the email right now. Please try again shortly.', 500);
    }
}

json_out(['ok' => true, 'message' => 'If that account needs verification, a new code is on its way.']);
