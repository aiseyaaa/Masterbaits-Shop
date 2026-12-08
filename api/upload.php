<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// Admin only: upload one product image (JPG/PNG/WebP, max 4 MB).
if (method() !== 'POST') {
    json_error('Method not allowed', 405);
}
require_admin();

if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    json_error('No image received (it may be larger than the server allows).');
}
$f = $_FILES['image'];
if ($f['size'] > 4 * 1024 * 1024) {
    json_error('Image is too large (max 4 MB).');
}
$info = @getimagesize($f['tmp_name']);
$ext  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
if (!$info || !isset($ext[$info[2]])) {
    json_error('Only JPG, PNG or WebP images are allowed.');
}
$dir = dirname(__DIR__) . '/uploads/products';
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    json_error('Could not create the upload folder.', 500);
}
$name = bin2hex(random_bytes(8)) . '.' . $ext[$info[2]];
if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
    json_error('Could not save the image.', 500);
}
json_out(['ok' => true, 'url' => 'uploads/products/' . $name]);
