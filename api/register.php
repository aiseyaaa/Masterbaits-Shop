<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth_codes.php';

if (method() !== 'POST') {
    json_error('Method not allowed', 405);
}

$body = read_json_body();
$name     = trim((string)($body['name'] ?? ''));
$email    = trim(strtolower((string)($body['email'] ?? '')));
$phone    = trim((string)($body['phone'] ?? ''));
$password = (string)($body['password'] ?? '');

if ($name === '' || $email === '' || $password === '') {
    json_error('Please fill in your name, email and password.');
}
if (strlen($password) < 6) {
    json_error('Password should be at least 6 characters.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('Please enter a valid email address.');
}

$pdo = db();

// The admin email can't also be registered as a customer.
$stmt = $pdo->prepare('SELECT id FROM admins WHERE email = ?');
$stmt->execute([$email]);
if ($stmt->fetch()) {
    json_error('An account with this email already exists.');
}

$stmt = $pdo->prepare('SELECT id, email_verified FROM customers WHERE email = ?');
$stmt->execute([$email]);
$existing = $stmt->fetch();

$hash = password_hash($password, PASSWORD_DEFAULT);

if ($existing) {
    if ((int)$existing['email_verified'] === 1) {
        json_error('An account with this email already exists.');
    }
    // Earlier sign-up was never verified: let them start over with the new details.
    $pdo->prepare('UPDATE customers SET name = ?, phone = ?, password_hash = ? WHERE id = ?')
        ->execute([$name, $phone, $hash, $existing['id']]);
} else {
    $pdo->prepare(
        'INSERT INTO customers (name, email, phone, password_hash, address, city, zip, email_verified) VALUES (?, ?, ?, ?, "", "", "", 0)'
    )->execute([$name, $email, $phone, $hash]);
}

$result = issue_code($pdo, $email, 'verify', 'customer');
if ($result === 'failed') {
    json_error('Your account was created, but we couldn\'t send the verification email. Please try "Resend code" in a moment.', 500);
}

json_out([
    'ok'                 => true,
    'needs_verification' => true,
    'email'              => $email,
]);
