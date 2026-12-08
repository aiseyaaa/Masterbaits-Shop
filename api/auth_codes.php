<?php
/**
 * One-time email codes (account verification + password reset).
 * Codes are 6 digits, stored only as an HMAC hash, expire after a few minutes,
 * allow a limited number of wrong guesses, and can be re-sent at most once a minute.
 */

declare(strict_types=1);
require_once __DIR__ . '/mailer.php';

const CODE_MAX_ATTEMPTS = 5;
const CODE_RESEND_SECONDS = 60;

function code_ttl_minutes(): int
{
    $cfg = require __DIR__ . '/config.php';
    return max(1, (int)($cfg['code_ttl_minutes'] ?? 10));
}

function code_hash(string $code, string $email, string $purpose): string
{
    $cfg = require __DIR__ . '/config.php';
    $key = ($cfg['pass'] ?? '') . '|' . ($cfg['dbname'] ?? '') . '|masterbaits-codes';
    return hash_hmac('sha256', $code, $key . '|' . $email . '|' . $purpose);
}

/**
 * Creates a fresh code for $email and emails it.
 * Returns 'sent', 'throttled' (asked again too soon) or 'failed' (mail could not be sent).
 */
function issue_code(PDO $pdo, string $email, string $purpose, string $accountType): string
{
    $q = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM email_codes WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1'
    );
    $q->execute([$email, $purpose]);
    $age = $q->fetchColumn();
    if ($age !== false && $age !== null && (int)$age < CODE_RESEND_SECONDS) {
        return 'throttled';
    }

    $code = (string)random_int(100000, 999999);
    $ttl = code_ttl_minutes();

    $pdo->prepare('DELETE FROM email_codes WHERE email = ? AND purpose = ?')->execute([$email, $purpose]);
    $pdo->prepare(
        'INSERT INTO email_codes (email, purpose, account_type, code_hash, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
    )->execute([$email, $purpose, $accountType, code_hash($code, $email, $purpose), $ttl]);

    if ($purpose === 'verify') {
        [$html, $text] = code_email('Verify your email', 'Thanks for signing up! Enter this code on the sign-up page to activate your account.', $code, $ttl);
        $subject = 'Your verification code: ' . $code;
    } else {
        [$html, $text] = code_email('Reset your password', 'We received a request to reset your password. Enter this code on the reset page to choose a new one.', $code, $ttl);
        $subject = 'Your password reset code: ' . $code;
    }

    if (!send_mail($email, $subject, $html, $text)) {
        $pdo->prepare('DELETE FROM email_codes WHERE email = ? AND purpose = ?')->execute([$email, $purpose]);
        return 'failed';
    }
    return 'sent';
}

/**
 * Checks a submitted code. On success the code is consumed.
 * Returns ['ok' => bool, 'error' => string, 'account_type' => string].
 */
function check_code(PDO $pdo, string $email, string $purpose, string $code): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'account_type' => ''];

    $q = $pdo->prepare(
        'SELECT id, account_type, code_hash, attempts, (expires_at < NOW()) AS expired FROM email_codes WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1'
    );
    $q->execute([$email, $purpose]);
    $row = $q->fetch();

    if (!$row) {
        return $fail('No active code for this email. Please request a new one.');
    }
    if ((int)$row['expired'] === 1) {
        $pdo->prepare('DELETE FROM email_codes WHERE id = ?')->execute([$row['id']]);
        return $fail('That code has expired. Please request a new one.');
    }
    if ((int)$row['attempts'] >= CODE_MAX_ATTEMPTS) {
        $pdo->prepare('DELETE FROM email_codes WHERE id = ?')->execute([$row['id']]);
        return $fail('Too many wrong attempts. Please request a new code.');
    }

    $pdo->prepare('UPDATE email_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);

    $code = preg_replace('/\D+/', '', $code);
    if (!hash_equals($row['code_hash'], code_hash($code, $email, $purpose))) {
        return $fail('That code is incorrect.');
    }

    $pdo->prepare('DELETE FROM email_codes WHERE id = ?')->execute([$row['id']]);
    return ['ok' => true, 'error' => '', 'account_type' => (string)$row['account_type']];
}
