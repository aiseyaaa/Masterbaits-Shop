<?php
/** Minimal PayMongo client (Hosted Checkout). Amounts are centavos. */
declare(strict_types=1);

function pm_cfg(): array { $c = require __DIR__ . '/config.php'; return $c['paymongo'] ?? []; }
function pm_online_enabled(): bool { $p = pm_cfg(); return !empty($p['enabled']) && !empty($p['secret_key']); }
function pm_cod_enabled(): bool { $p = pm_cfg(); return !array_key_exists('cod_enabled', $p) || !empty($p['cod_enabled']); }

function pm_base_url(): string
{
    $p = pm_cfg();
    if (!empty($p['site_url'])) { return rtrim((string)$p['site_url'], '/'); }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $dir = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

/** Returns [httpCode, decodedJson]. Code 0 = could not reach PayMongo. */
function pm_call(string $method, string $path, ?array $body = null): array
{
    $p = pm_cfg();
    $ch = curl_init('https://api.paymongo.com' . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_USERPWD => ($p['secret_key'] ?? '') . ':',
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    ]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    if (($p['verify_ssl'] ?? true) === false) {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    } else {
        $ca = (string)ini_get('curl.cainfo');
        if ($ca === '' || !is_readable($ca)) {
            foreach ([dirname(PHP_BINARY) . '/extras/ssl/cacert.pem', dirname(PHP_BINARY) . '/../apache/bin/curl-ca-bundle.crt', 'C:/xampp/apache/bin/curl-ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt'] as $f) {
                if (is_readable($f)) { curl_setopt($ch, CURLOPT_CAINFO, $f); break; }
            }
        }
    }
    $out = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($out === false) { error_log('[paymongo] ' . curl_error($ch)); $code = 0; }
    curl_close($ch);
    return [$code, json_decode((string)$out, true) ?: []];
}

/** Create a hosted checkout page for an order. $items: name, options, qty, price. Returns ['id'=>, 'url'=>] or []. */
function pm_create_session(array $order, array $items): array
{
    $p = pm_cfg();
    $lines = [];
    foreach ($items as $it) {
        $name = (string)$it['name'] . (!empty($it['options']) ? ' (' . $it['options'] . ')' : '');
        $lines[] = ['name' => mb_substr($name, 0, 120), 'amount' => (int)round(((float)$it['price']) * 100), 'currency' => 'PHP', 'quantity' => (int)$it['qty']];
    }
    if ((float)$order['shipping_fee'] > 0) {
        $lines[] = ['name' => 'Shipping', 'amount' => (int)round(((float)$order['shipping_fee']) * 100), 'currency' => 'PHP', 'quantity' => 1];
    }
    $id = (string)$order['id'];
    $base = pm_base_url();
    [$code, $r] = pm_call('POST', '/v2/checkout_sessions', ['data' => ['attributes' => [
        'line_items' => $lines,
        'payment_method_types' => $p['methods'] ?? ['gcash', 'paymaya', 'card', 'qrph'],
        'reference_number' => $id,
        'description' => "Master Bait's Tackle order $id",
        'success_url' => "$base/customer-dashboard.html?order=$id&pay=return",
        'cancel_url' => "$base/customer-dashboard.html?order=$id&pay=cancel",
        'send_email_receipt' => true,
        'metadata' => ['order_id' => $id],
    ]]]);
    $url = $r['data']['attributes']['checkout_url'] ?? '';
    if ($code >= 300 || $code === 0 || $url === '') {
        error_log('[paymongo] could not create checkout session (HTTP ' . $code . '): ' . json_encode($r));
        return [];
    }
    return ['id' => (string)$r['data']['id'], 'url' => (string)$url];
}

/** true = paid, false = not paid yet, null = could not check. */
function pm_session_paid(string $cs): ?bool
{
    foreach (['/v2', '/v1'] as $v) {
        [$code, $r] = pm_call('GET', $v . '/checkout_sessions/' . rawurlencode($cs));
        if ($code !== 200) { continue; }
        $a = $r['data']['attributes'] ?? [];
        foreach (($a['payments'] ?? []) as $pay) {
            if (($pay['attributes']['status'] ?? '') === 'paid') { return true; }
        }
        return ($a['payment_intent']['attributes']['status'] ?? '') === 'succeeded';
    }
    return null;
}

/** Paymongo-Signature header: t=<time>,te=<test sig>,li=<live sig>; HMAC-SHA256 of "t.body". */
function pm_sig_ok(string $raw, string $header): bool
{
    $secret = (string)(pm_cfg()['webhook_secret'] ?? '');
    if ($secret === '' || $header === '') { return false; }
    $parts = [];
    foreach (explode(',', $header) as $kv) {
        $x = explode('=', trim($kv), 2);
        if (count($x) === 2) { $parts[$x[0]] = $x[1]; }
    }
    if (empty($parts['t'])) { return false; }
    $calc = hash_hmac('sha256', $parts['t'] . '.' . $raw, $secret);
    foreach (['te', 'li'] as $k) {
        if (!empty($parts[$k]) && hash_equals($calc, $parts[$k])) { return true; }
    }
    return false;
}
