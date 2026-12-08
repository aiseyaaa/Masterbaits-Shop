<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth_codes.php';

// Step 2 of password recovery: check the emailed code and set a new password.
if (method() !== 'POST') {
    json_error('Method not allowed', 405);
}

$body     = read_json_body();
$email    = trim(strtolower((string)($body['email'] ?? '')));
$code     = (string)($body['code'] ?? '');
$password = (string)($body['password'] ?? '');

if ($email === '' || $code === '' || $password === '') {
    json_error('Please enter the code and your new password.');
}
// Checked before the code so a too-short password doesn't use up a guess.
if (strlen($password) < 6) {
    json_error('Password should be at least 6 characters.');
}

$pdo = db();
$res = check_code($pdo, $email, 'reset', $code);
if (!$res['ok']) {
    json_error($res['error'], 400);
}

$hash = password_hash($password, PASSWORD_DEFAULT);

if ($res['account_type'] === 'admin') {
    $pdo->prepare('UPDATE admins SET password_hash = ? WHERE email = ?')->execute([$hash, $email]);
} else {
    // Receiving the code proves they own the inbox, so this also verifies the email.
    $pdo->prepare('UPDATE customers SET password_hash = ?, email_verified = 1 WHERE email = ?')->execute([$hash, $email]);
}

// Make sure nobody stays signed in on this browser with the old credentials.
$_SESSION = [];

json_out(['ok' => true]);
