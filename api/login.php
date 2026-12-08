<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/auth_codes.php';

// One login for everyone: admins and customers both sign in here.
if (method() !== 'POST') {
    json_error('Method not allowed', 405);
}

$body = read_json_body();
$email    = trim(strtolower((string)($body['email'] ?? '')));
$password = (string)($body['password'] ?? '');

if ($email === '' || $password === '') {
    json_error('Please enter your email and password.');
}

$pdo = db();

// 1) Admin?
$stmt = $pdo->prepare('SELECT id, password_hash FROM admins WHERE email = ?');
$stmt->execute([$email]);
$admin = $stmt->fetch();
if ($admin && password_verify($password, $admin['password_hash'])) {
    session_regenerate_id(true);
    unset($_SESSION['customer_id']);
    $_SESSION['admin_id'] = (int)$admin['id'];
    json_out(['ok' => true, 'role' => 'admin', 'redirect' => 'baitworks-tackle-shop.html']);
}

// 2) Customer?
$stmt = $pdo->prepare('SELECT * FROM customers WHERE email = ?');
$stmt->execute([$email]);
$row = $stmt->fetch();

if (!$row || !password_verify($password, $row['password_hash'])) {
    json_error('No account matches that email and password.', 401);
}

if ((int)$row['email_verified'] !== 1) {
    // Password is right but the email was never confirmed: send a fresh code (if not too soon).
    $result = issue_code($pdo, $email, 'verify', 'customer');
    json_out([
        'error'              => 'Please verify your email first. ' . ($result === 'failed'
            ? 'We couldn\'t send the code just now, use "Resend code".'
            : 'We\'ve sent a 6-digit code to ' . $email . '.'),
        'needs_verification' => true,
        'email'              => $email,
    ], 403);
}

session_regenerate_id(true);
unset($_SESSION['admin_id']);
$_SESSION['customer_id'] = (int)$row['id'];

json_out([
    'ok'       => true,
    'role'     => 'customer',
    'redirect' => 'baitworks-tackle-shop.html',
    'profile'  => [
        'name'    => $row['name'],
        'email'   => $row['email'],
        'phone'   => $row['phone'],
        'address' => $row['address'],
        'city'    => $row['city'],
        'zip'     => $row['zip'],
    ],
]);
