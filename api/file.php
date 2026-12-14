<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/tables.php';

// GET file.php?p=orders/2026/12/<id>.jpg  -> slika (samo za prijavljene; logo je javan zbog ekrana za prijavu)
$p = (string)($_GET['p'] ?? '');
if (!is_valid_upload_path($p)) { http_response_code(404); exit; }
if (!str_starts_with($p, 'logo/') && !current_user()) { http_response_code(401); exit; }
session_write_close();

$abs = uploads_dir() . '/' . $p;
if (!is_file($abs)) { http_response_code(404); exit; }
$etag = '"' . md5($p . filemtime($abs)) . '"';
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=31536000, immutable');
header('ETag: ' . $etag);
if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
header('Content-Length: ' . filesize($abs));
readfile($abs);
