<?php
/**
 * Shared bootstrap included by every endpoint in /api.
 * Sets up the PDO connection, starts the session, and provides
 * small helper functions used across endpoints.
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0'); // never leak PHP errors into JSON responses

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');

/**
 * Read the request JSON body as an associative array.
 */
function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Send a JSON response and stop execution.
 */
function json_out($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400): void
{
    json_out(['error' => $message], $status);
}

/**
 * Open (and cache) the PDO connection for this request.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $cfg = require __DIR__ . '/config.php';
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['dbname'],
        $cfg['charset']
    );
    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        json_error('Database connection failed. Check api/config.php.', 500);
    }
    return $pdo;
}

/** Current logged-in customer id, or null. */
function current_customer_id(): ?int
{
    return $_SESSION['customer_id'] ?? null;
}

/** Current logged-in admin id, or null. */
function current_admin_id(): ?int
{
    return $_SESSION['admin_id'] ?? null;
}

function require_customer(): int
{
    $id = current_customer_id();
    if (!$id) {
        json_error('You need to be logged in.', 401);
    }
    return $id;
}

function require_admin(): int
{
    $id = current_admin_id();
    if (!$id) {
        json_error('Admin login required.', 401);
    }
    return $id;
}

function method(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

/**
 * Product options (e.g. Type: Spinning/Casting, Series: 1000/2000/3000+).
 * Stored as JSON: [{"name":"Type","values":["Spinning","Casting"]}, ...]
 */
/** Cut a string to $n characters (uses mbstring when the server has it, plain substr otherwise). */
function str_cut(string $s, int $start, int $n): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($s, $start, $n);
    }
    $r = substr($s, $start, $n);
    while ($r !== '' && !preg_match('//u', $r)) {   // don't leave half a UTF-8 character
        $r = substr($r, 0, -1);
    }
    return $r;
}

function opt_token($v): string
{
    $v = preg_replace('/[:,|]+/', ' ', (string)$v);
    $v = trim(preg_replace('/\s+/', ' ', $v));
    return str_cut($v, 0, 40);
}

function clean_options_def($raw): array
{
    $out = [];
    if (!is_array($raw)) {
        return $out;
    }
    foreach (array_slice($raw, 0, 5) as $g) {
        $name = opt_token($g['name'] ?? '');
        $vals = [];
        foreach ((array)($g['values'] ?? []) as $v) {
            $v = opt_token($v);
            if ($v !== '' && !in_array($v, $vals, true)) {
                $vals[] = $v;
            }
        }
        if ($name !== '' && $vals) {
            $out[] = ['name' => $name, 'values' => array_slice($vals, 0, 12)];
        }
    }
    return $out;
}

function decode_options_def($json): array
{
    $d = json_decode((string)$json, true);
    return is_array($d) ? clean_options_def($d) : [];
}

/**
 * Validates a customer's selection ({"Type":"Spinning",...}) against the product's
 * option groups and returns the canonical string "Type: Spinning, Series: 1000".
 */
function build_options_string(array $def, $selected, string $productName): string
{
    $selected = is_array($selected) ? $selected : [];
    $parts = [];
    foreach ($def as $g) {
        $val = (string)($selected[$g['name']] ?? '');
        if (!in_array($val, $g['values'], true)) {
            json_error('Please choose a ' . $g['name'] . ' for ' . $productName . '.');
        }
        $parts[] = $g['name'] . ': ' . $val;
    }
    return implode(', ', $parts);
}

/** Product gallery: up to 4 paths created by api/upload.php. */
function clean_images($raw): array
{
    $out = [];
    foreach ((array)$raw as $u) {
        $u = (string)$u;
        if (preg_match('#^uploads/products/[a-f0-9]{16}\.(jpg|png|webp)$#', $u) && !in_array($u, $out, true)) {
            $out[] = $u;
        }
    }
    return array_slice($out, 0, 4);
}

function decode_images($json): array
{
    $d = json_decode((string)$json, true);
    return is_array($d) ? clean_images($d) : [];
}

/** Returns $sub only if it exists and belongs to category $cat, otherwise NULL. */
function valid_sub(PDO $pdo, string $cat, $sub): ?string
{
    $sub = (string)$sub;
    if ($sub === '') {
        return null;
    }
    $q = $pdo->prepare('SELECT 1 FROM subcategories WHERE id = ? AND category_id = ?');
    $q->execute([$sub, $cat]);
    return $q->fetchColumn() ? $sub : null;
}

