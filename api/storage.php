<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// GET storage.php -> {bytes, files, limit}: koliko prostora zauzimaju slike
require_user();
session_write_close();
$dir = uploads_dir();
$bytes = 0; $files = 0;
if (is_dir($dir)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && strtolower($f->getExtension()) === 'jpg') { $bytes += $f->getSize(); $files++; }
    }
}
$limit = (int)round((float)config()['storage_limit_gb'] * 1024 ** 3);
json_out(['bytes' => $bytes, 'files' => $files, 'limit' => $limit]);
