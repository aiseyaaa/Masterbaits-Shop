<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// Admin-only management of subcategories (the list comes with api/categories.php).
$pdo = db();
require_admin();
$b = read_json_body();

switch (method()) {
    case 'POST':
        $cat  = (string)($b['category_id'] ?? '');
        $name = trim((string)($b['name'] ?? ''));
        if ($name === '') {
            json_error('Subcategory needs a name.');
        }
        $q = $pdo->prepare('SELECT 1 FROM categories WHERE id = ?');
        $q->execute([$cat]);
        if (!$q->fetchColumn()) {
            json_error('Unknown category.');
        }
        $id = 'sub' . time() . rand(100, 999);
        $pdo->prepare('INSERT INTO subcategories (id, category_id, name, sort_order) VALUES (?, ?, ?, 99)')
            ->execute([$id, $cat, str_cut($name, 0, 120)]);
        json_out(['ok' => true, 'id' => $id]);
        break;

    case 'PUT':
        $id   = (string)($b['id'] ?? '');
        $name = trim((string)($b['name'] ?? ''));
        if ($id === '' || $name === '') {
            json_error('Missing subcategory id or name.');
        }
        $pdo->prepare('UPDATE subcategories SET name = ? WHERE id = ?')->execute([str_cut($name, 0, 120), $id]);
        json_out(['ok' => true]);
        break;

    case 'DELETE':
        $id = (string)($_GET['id'] ?? ($b['id'] ?? ''));
        if ($id === '') {
            json_error('Missing subcategory id.');
        }
        // Products stay; they just fall back to "no subcategory".
        $pdo->prepare('UPDATE products SET subcategory_id = NULL WHERE subcategory_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM subcategories WHERE id = ?')->execute([$id]);
        json_out(['ok' => true]);
        break;

    default:
        json_error('Method not allowed', 405);
}
