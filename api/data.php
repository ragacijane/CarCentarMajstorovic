<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/tables.php';

// GET data.php -> svi podaci u istom obliku kao stari servis-podaci.json
require_user();
$pdo = db();
// status "Naplaćen" je ukinut: stari nalozi postaju "Završen" (bezbedno i kad nema šta da se menja)
$pdo->exec("UPDATE work_orders SET status = 'COMPLETED' WHERE status = 'PAID'");
$out = ['meta' => ['format' => 'autoservis-web-mock', 'version' => 1, 'generated_at' => gmdate('Y-m-d\TH:i:s\Z')]];
$out['workshop'] = load_workshop($pdo);
foreach (TABLES as $table => $cols) {
    $rows = [];
    foreach ($pdo->query("SELECT * FROM `$table` ORDER BY id") as $r) $rows[] = row_from_db($table, $r);
    $out[$table] = $rows;
}
json_out($out);
