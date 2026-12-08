<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();

switch (method()) {
    case 'GET':
        $rows = $pdo->query('SELECT id, name, icon FROM categories ORDER BY sort_order, name')->fetchAll();
        $subs = [];
        foreach ($pdo->query('SELECT id, category_id, name FROM subcategories ORDER BY sort_order, name')->fetchAll() as $s) {
            $subs[$s['category_id']][] = ['id' => $s['id'], 'name' => $s['name']];
        }
        foreach ($rows as &$r) {
            $r['subs'] = $subs[$r['id']] ?? [];
        }
        unset($r);
        json_out(['categories' => $rows]);
        break;

    case 'POST':
        require_admin();
        $b = read_json_body();
        $name = trim((string)($b['name'] ?? ''));
        if ($name === '') {
            json_error('Category needs a name.');
        }
        $id   = 'cat' . time() . rand(100, 999);
        $icon = (string)($b['icon'] ?? 'i-fish');
        $stmt = $pdo->prepare('INSERT INTO categories (id, name, icon, sort_order) VALUES (?, ?, ?, 99)');
        $stmt->execute([$id, $name, $icon]);
        json_out(['ok' => true, 'id' => $id]);
        break;

    case 'PUT':
        require_admin();
        $b  = read_json_body();
        $id = (string)($b['id'] ?? '');
        $name = trim((string)($b['name'] ?? ''));
        if ($id === '' || $name === '') {
            json_error('Missing category id or name.');
        }
        $stmt = $pdo->prepare('UPDATE categories SET name = ? WHERE id = ?');
        $stmt->execute([$name, $id]);
        json_out(['ok' => true]);
        break;

    case 'DELETE':
        require_admin();
        $id = (string)($_GET['id'] ?? '');
        if ($id === '') {
            $b  = read_json_body();
            $id = (string)($b['id'] ?? '');
        }
        if ($id === '') {
            json_error('Missing category id.');
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) c FROM products WHERE category_id = ?');
        $stmt->execute([$id]);
        if ((int)$stmt->fetch()['c'] > 0) {
            json_error("Can't remove — products still use this category.");
        }
        $stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        json_out(['ok' => true]);
        break;

    default:
        json_error('Method not allowed', 405);
}
