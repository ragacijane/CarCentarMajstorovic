<?php
declare(strict_types=1);

/**
 * Opis tabela koje front (index.html) čita i menja. Tip kolone određuje konverziju:
 * int, num (decimal), str, text, dt (ISO datum), sb (servisna knjižica: string ili false).
 * Redosled tabela je bitan: upis ide odozgo nadole, brisanje odozdo nagore.
 */
const TABLES = [
    'manufacturers' => ['id' => 'int', 'name' => 'str', 'created_at' => 'dt'],
    'customers' => [
        'id' => 'int', 'first_name' => 'str', 'last_name' => 'str', 'phone' => 'str', 'email' => 'str',
        'address' => 'text', 'pib' => 'str', 'notes' => 'text', 'created_at' => 'dt', 'updated_at' => 'dt',
    ],
    'vehicles' => [
        'id' => 'int', 'customer_id' => 'int', 'manufacturer_id' => 'int', 'model' => 'str', 'registration' => 'str',
        'vin' => 'str', 'engine_number' => 'str', 'engine_code' => 'str', 'year' => 'int', 'fuel_type' => 'str',
        'current_mileage' => 'int', 'service_book' => 'sb', 'equipment' => 'text', 'notes' => 'text',
        'created_at' => 'dt', 'updated_at' => 'dt',
    ],
    'work_orders' => [
        'id' => 'int', 'order_number' => 'str', 'vehicle_id' => 'int', 'customer_id' => 'int', 'mileage' => 'int',
        'reported_problem' => 'text', 'service_notes' => 'text', 'status' => 'str',
        'estimated_parts_price' => 'num', 'estimated_labour_price' => 'num', 'estimated_total' => 'num',
        'parts_total' => 'num', 'labour_total' => 'num', 'total' => 'num',
        'next_service_mileage' => 'int', 'next_service_date' => 'dt', 'user_name' => 'str',
        'created_at' => 'dt', 'updated_at' => 'dt',
    ],
    'work_order_items' => [
        'id' => 'int', 'work_order_id' => 'int', 'type' => 'str', 'description' => 'text', 'code' => 'str',
        'quantity' => 'num', 'unit_price' => 'num', 'total' => 'num',
    ],
    'work_order_images' => ['id' => 'int', 'work_order_id' => 'int', 'name' => 'str', 'path' => 'str', 'created_at' => 'dt'],
];

/** Podešavanja servisa koja front sme da menja (settings.workshop). */
const WORKSHOP_KEYS = [
    'workshop_name', 'subtitle', 'address', 'phone', 'email', 'pib', 'mb', 'account', 'user_name',
    'pdf_footer', 'pdf_show_items', 'pdf_show_signatures', 'pdf_show_logo', 'logo',
];

/** Vrednost iz JSON-a -> vrednost za bazu. */
function to_db(string $type, $v) {
    if ($v === null || $v === '') return $type === 'str' || $type === 'text' ? ($v === '' ? '' : null) : null;
    switch ($type) {
        case 'int': return is_numeric($v) ? (int)round((float)$v) : null;
        case 'num': return is_numeric($v) ? (string)$v : null;
        case 'dt':  return iso_to_db($v);
        case 'sb':  return $v === false ? null : ($v === true ? 'da' : mb_substr((string)$v, 0, 100));
        case 'str': return is_scalar($v) ? mb_substr((string)$v, 0, 255) : null;
        default:    return is_scalar($v) ? (string)$v : null;
    }
}

/** Vrednost iz baze -> JSON (isti oblik kao u starom servis-podaci.json). */
function from_db(string $type, $v) {
    if ($v === null) return $type === 'sb' ? false : null;
    switch ($type) {
        case 'int': return (int)$v;
        case 'num': $f = (float)$v; return floor($f) == $f && abs($f) < 1e15 ? (int)$f : $f;
        case 'dt':  return db_to_iso($v);
        default:    return $v;
    }
}

function row_from_db(string $table, array $r): array {
    $out = [];
    foreach (TABLES[$table] as $col => $type) $out[$col] = from_db($type, $r[$col] ?? null);
    return $out;
}

function upsert_row(PDO $pdo, string $table, array $row, bool $insertOnly): void {
    $cols = TABLES[$table];
    $vals = [];
    foreach ($cols as $col => $type) $vals[$col] = to_db($type, $row[$col] ?? null);
    if (!$vals['id'] || $vals['id'] < 1) throw new InvalidArgumentException("Neispravan id u $table");
    $names = array_keys($cols);
    $sql = "INSERT INTO `$table` (`" . implode('`,`', $names) . '`) VALUES (' . implode(',', array_fill(0, count($names), '?')) . ')';
    if (!$insertOnly) {
        $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(',', array_map(fn($c) => "`$c`=VALUES(`$c`)", array_slice($names, 1)));
    }
    $pdo->prepare($sql)->execute(array_values($vals));
}

function load_workshop(PDO $pdo): array {
    $v = $pdo->query("SELECT value FROM settings WHERE name='workshop'")->fetchColumn();
    $w = $v ? json_decode($v, true) : [];
    return is_array($w) ? $w : [];
}

function save_workshop(PDO $pdo, array $w): void {
    $clean = [];
    foreach (WORKSHOP_KEYS as $k) if (array_key_exists($k, $w)) $clean[$k] = is_scalar($w[$k]) || $w[$k] === null ? $w[$k] : null;
    if (isset($clean['logo']) && !is_valid_upload_path((string)$clean['logo'])) $clean['logo'] = null;
    $pdo->prepare("INSERT INTO settings (name, value) VALUES ('workshop', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
        ->execute([json_encode($clean, JSON_UNESCAPED_UNICODE)]);
}

/** Relativna putanja do slike, npr. orders/2026/12/ab12....jpg ili logo/ab12....jpg */
function is_valid_upload_path(string $p): bool {
    return (bool)preg_match('~^(orders/\d{4}/\d{2}|logo)/[a-f0-9]{32}\.jpg$~', $p);
}
