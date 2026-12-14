<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/tables.php';

/*
 * POST sync.php
 * {
 *   "workshop": {...}                       (opciono, ceo objekat podešavanja)
 *   "tables": { "customers": { "insert": [...], "update": [...], "delete": [id, ...] }, ... }
 * }
 * Sve se upisuje u jednoj transakciji. Ako "insert" naiđe na id koji već postoji
 * (neko drugi je u međuvremenu dodao zapis), vraća 409 i ništa se ne upisuje.
 */
require_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Metod nije dozvoljen.', 405);
$in = read_json();
$pdo = db();
$tables = is_array($in['tables'] ?? null) ? $in['tables'] : [];
$deletedFiles = [];

$pdo->beginTransaction();
try {
    if (isset($in['workshop']) && is_array($in['workshop'])) {
        $oldLogo = load_workshop($pdo)['logo'] ?? null;
        save_workshop($pdo, $in['workshop']);
        if ($oldLogo && $oldLogo !== ($in['workshop']['logo'] ?? null)) $deletedFiles[] = $oldLogo;
    }

    // brisanje: od zavisnih ka glavnim tabelama
    foreach (array_reverse(array_keys(TABLES)) as $table) {
        $ids = array_values(array_filter(array_map('intval', (array)($tables[$table]['delete'] ?? [])), fn($i) => $i > 0));
        if (!$ids) continue;
        $ph = implode(',', array_fill(0, count($ids), '?'));
        if ($table === 'work_order_images') {
            $st = $pdo->prepare("SELECT path FROM work_order_images WHERE id IN ($ph)");
            $st->execute($ids);
            $deletedFiles = array_merge($deletedFiles, $st->fetchAll(PDO::FETCH_COLUMN));
        }
        $pdo->prepare("DELETE FROM `$table` WHERE id IN ($ph)")->execute($ids);
    }

    // upis: od glavnih ka zavisnim tabelama
    foreach (TABLES as $table => $_) {
        foreach (['insert' => true, 'update' => false] as $kind => $insertOnly) {
            foreach ((array)($tables[$table][$kind] ?? []) as $row) {
                if (!is_array($row)) throw new InvalidArgumentException('Neispravan zapis.');
                if ($table === 'work_order_images' && !is_valid_upload_path((string)($row['path'] ?? ''))) {
                    throw new InvalidArgumentException('Neispravna putanja slike.');
                }
                upsert_row($pdo, $table, $row, $insertOnly);
            }
        }
    }
    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    if (($e->errorInfo[1] ?? 0) === 1062) json_error('Podaci su u međuvremenu izmenjeni na drugom uređaju.', 409);
    throw $e;
} catch (InvalidArgumentException $e) {
    $pdo->rollBack();
    json_error($e->getMessage());
}

// fajlove brišemo tek posle uspešnog upisa
foreach ($deletedFiles as $p) {
    if (is_valid_upload_path($p)) @unlink(uploads_dir() . '/' . $p);
}
json_out(['ok' => true]);
