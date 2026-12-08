<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();

switch (method()) {
    case 'GET':
        $row = $pdo->query('SELECT eyebrow, headline, subtext, about1, about2 FROM site_content WHERE id = 1')->fetch();
        json_out(['content' => $row]);
        break;

    case 'PUT':
        require_admin();
        $b = read_json_body();
        $eyebrow  = (string)($b['eyebrow'] ?? '');
        $headline = (string)($b['headline'] ?? '');
        $subtext  = (string)($b['subtext'] ?? '');
        $about1   = (string)($b['about1'] ?? '');
        $about2   = (string)($b['about2'] ?? '');

        $stmt = $pdo->prepare(
            'UPDATE site_content SET eyebrow=?, headline=?, subtext=?, about1=?, about2=? WHERE id=1'
        );
        $stmt->execute([$eyebrow, $headline, $subtext, $about1, $about2]);
        json_out(['ok' => true]);
        break;

    default:
        json_error('Method not allowed', 405);
}
