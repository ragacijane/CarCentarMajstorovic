<?php
declare(strict_types=1);
/*
 * Jednokratna instalacija: pravi tabele, uvozi servis-podaci.json i pravi nalog za prijavu.
 * Posle uspešne instalacije ovaj fajl se sam briše (ako ne može, obriši ga ručno).
 */
require __DIR__ . '/api/bootstrap.php';
require __DIR__ . '/api/tables.php';
require __DIR__ . '/api/legacy_dbf.php';
restore_exception_handler();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

function page(string $body): never {
    echo '<!doctype html><html lang="sr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>Instalacija – Majstorović Servis</title><style>body{font:16px/1.5 system-ui,sans-serif;background:#f4f5f7;margin:0;padding:24px}'
       . '.c{max-width:520px;margin:40px auto;background:#fff;border-radius:12px;padding:24px 28px;box-shadow:0 2px 12px #0001}'
       . 'label{display:block;margin:12px 0 4px;font-weight:600}input[type=email],input[type=password],input[type=file]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #ccc;border-radius:8px;font:inherit}'
       . 'button{margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#c62828;color:#fff;font:inherit;font-weight:600;cursor:pointer}'
       . '.err{color:#c62828}.ok{color:#2e7d32}code{background:#eee;padding:1px 5px;border-radius:4px}small{color:#666}</style></head><body><div class="c">'
       . $body . '</div></body></html>';
    exit;
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

if (!is_file(__DIR__ . '/config.php')) {
    page('<h1>Instalacija</h1><p class="err">Nedostaje <code>config.php</code>.</p><p>Kopiraj <code>config.example.php</code> u <code>config.php</code> i upiši ime baze, korisnika i šifru iz cPanel-a, pa osveži ovu stranicu.</p>');
}
try { $pdo = db(); } catch (Throwable $e) {
    page('<h1>Instalacija</h1><p class="err">Povezivanje sa bazom nije uspelo.</p><p><small>' . $h($e->getMessage()) . '</small></p><p>Proveri podatke u <code>config.php</code> i da je korisnik dodat u bazu (cPanel → MySQL Databases → Add User To Database, ALL PRIVILEGES).</p>');
}

$hasUsers = false;
try { $hasUsers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0; } catch (Throwable) {}
if ($hasUsers) {
    page('<h1>Već instalirano</h1><p>Baza već ima nalog za prijavu. Iz bezbednosnih razloga <b>obriši <code>install.php</code></b> sa servera.</p><p><a href="./">Otvori aplikaciju</a></p>');
}

start_session();
$jsonOnServer = __DIR__ . '/servis-podaci.json';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['install_csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) $errors[] = 'Sesija je istekla, pokušaj ponovo.';
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Upiši ispravan email.';
    if (mb_strlen($pass) < 8) $errors[] = 'Šifra mora imati najmanje 8 znakova.';
    if ($pass !== (string)($_POST['password2'] ?? '')) $errors[] = 'Šifre se ne poklapaju.';

    $data = null; $usedServerJson = false;
    try {
        $data = read_uploaded_data($_FILES['data'] ?? null);
        if (!$data && !empty($_POST['use_server_json']) && is_file($jsonOnServer)) {
            $data = json_decode((string)file_get_contents($jsonOnServer), true);
            if (!is_array($data) || !isset($data['customers'])) throw new RuntimeException('servis-podaci.json na serveru nije ispravan.');
            $usedServerJson = true;
        }
    } catch (Throwable $e) { $errors[] = $e->getMessage(); }

    if (!$errors) {
        $log = [];
        // 1) tabele
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(__DIR__ . '/schema.sql'));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $pdo->exec($stmt);
        $log[] = 'Tabele su napravljene.';

        // 2) podaci
        if ($data) {
            $pdo->beginTransaction();
            try {
                $counts = [];
                foreach (TABLES as $table => $_) {
                    $n = 0;
                    foreach ((array)($data[$table] ?? []) as $row) {
                        if (!is_array($row) || empty($row['id'])) continue;
                        if ($table === 'work_order_images') {
                            $row['path'] = save_data_url((string)($row['data'] ?? ''), 'order');
                            if (!$row['path']) continue;
                        }
                        upsert_row($pdo, $table, $row, false);
                        $n++;
                    }
                    $counts[] = "$table: $n";
                }
                $w = is_array($data['workshop'] ?? null) ? $data['workshop'] : [];
                if (!empty($w['logo']) && str_starts_with((string)$w['logo'], 'data:')) $w['logo'] = save_data_url((string)$w['logo'], 'logo');
                save_workshop($pdo, $w);
                $pdo->commit();
                $log[] = 'Uvezeni podaci (' . implode(', ', $counts) . ').';
            } catch (Throwable $e) {
                $pdo->rollBack();
                page('<h1>Greška pri uvozu</h1><p class="err">' . $h($e->getMessage()) . '</p><p><a href="install.php">Nazad</a></p>');
            }
        } else {
            $log[] = 'Podaci nisu uvezeni (počinje se sa praznom bazom).';
        }

        // 3) nalog
        $pdo->prepare('INSERT INTO users (email, password_hash) VALUES (?, ?)')->execute([$email, password_hash($pass, PASSWORD_DEFAULT)]);
        $log[] = 'Napravljen nalog <b>' . $h($email) . '</b>.';

        // 4) čišćenje
        $warn = [];
        if ($usedServerJson && !@unlink($jsonOnServer)) $warn[] = '<code>servis-podaci.json</code>';
        if (!@unlink(__FILE__)) $warn[] = '<code>install.php</code>';
        $out = '<h1 class="ok">Instalacija je završena</h1><ul><li>' . implode('</li><li>', $log) . '</li></ul>';
        $out .= $warn ? '<p class="err"><b>Obriši ručno sa servera:</b> ' . implode(', ', $warn) . '</p>' : '<p>install.php je obrisan.</p>';
        page($out . '<p><a href="./">Otvori aplikaciju i prijavi se</a></p>');
    }
}

$_SESSION['install_csrf'] = $_SESSION['install_csrf'] ?? bin2hex(random_bytes(16));
$errHtml = $errors ? '<p class="err">' . implode('<br>', array_map($h, $errors)) . '</p>' : '';
$jsonOpt = is_file($jsonOnServer)
    ? '<label style="font-weight:400"><input type="checkbox" name="use_server_json" value="1" checked> Uvezi <code>servis-podaci.json</code> koji je već na serveru</label><small>(fajl se briše posle uvoza)</small>'
    : '';
page('<h1>Instalacija</h1><p>Baza: <b>' . $h(config()['db_name']) . '</b> ✓ povezano</p>' . $errHtml . '
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="' . $h($_SESSION['install_csrf']) . '">
<label>Email za prijavu</label><input type="email" name="email" required value="' . $h($_POST['email'] ?? '') . '">
<label>Šifra (najmanje 8 znakova)</label><input type="password" name="password" required minlength="8" autocomplete="new-password">
<label>Ponovi šifru</label><input type="password" name="password2" required minlength="8" autocomplete="new-password">
<label>Postojeći podaci</label>' . $jsonOpt . '
<input type="file" name="data[]" multiple accept=".json,.zip,.dbf,.dbt,.ini">
<small>Opciono. Izaberi jedno od:<br>• <b>ZIP</b> foldera starog programa (ServisA), ili fajlove <code>Nalozi.dbf</code>, <code>Nalozi.dbt</code>, <code>Proizvodjaci.dbf</code> (i <code>ServisAutomobila.ini</code>)<br>• ili <code>servis-podaci.json</code> iz web aplikacije.<br>Ako ništa ne izabereš, kreće se sa praznom bazom.</small>
<br><button>Instaliraj</button></form>');

/** Stare slike iz JSON-a (data:image/...;base64) prebacuje u fajlove. */
function save_data_url(string $url, string $kind): ?string {
    if (!preg_match('~^data:image/[a-z+]+;base64,(.+)$~s', $url, $m)) return null;
    $img = @imagecreatefromstring((string)base64_decode($m[1]));
    if (!$img) return null;
    $rel = ($kind === 'logo' ? 'logo' : 'orders/' . gmdate('Y/m')) . '/' . bin2hex(random_bytes(16)) . '.jpg';
    $abs = uploads_dir() . '/' . $rel;
    if (!is_dir(dirname($abs))) mkdir(dirname($abs), 0755, true);
    $bg = imagecreatetruecolor(imagesx($img), imagesy($img));
    imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
    imagecopy($bg, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
    imagejpeg($bg, $abs, 85);
    return $rel;
}

/**
 * Čita podatke iz forme: servis-podaci.json, ZIP starog programa ili pojedinačne .dbf/.dbt/.ini fajlove.
 * Vraća niz u obliku servis-podaci.json ili null ako ništa nije izabrano.
 */
function read_uploaded_data(?array $up): ?array {
    if (!$up || !is_array($up['name'] ?? null)) return null;
    $files = [];
    foreach ($up['name'] as $i => $name) {
        if (($up['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        if ($up['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'][$i])) {
            throw new RuntimeException("Fajl $name nije primljen (možda je prevelik).");
        }
        $files[basename((string)$name)] = $up['tmp_name'][$i];
    }
    if (!$files) return null;

    $legacy = [];
    foreach ($files as $name => $tmp) {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === 'json') {
            $d = json_decode((string)file_get_contents($tmp), true);
            if (!is_array($d) || !isset($d['customers'])) throw new RuntimeException("$name nije ispravan servis-podaci.json.");
            return $d;
        }
        if ($ext === 'zip') {
            if (!class_exists('ZipArchive')) throw new RuntimeException('Server ne podržava ZIP. Izaberi direktno fajlove Nalozi.dbf, Nalozi.dbt i Proizvodjaci.dbf.');
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) throw new RuntimeException("$name nije ispravan ZIP.");
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string)$zip->getNameIndex($i);
                $base = basename(str_replace('\\', '/', $entry));
                if (preg_match('/\.(dbf|dbt|ini)$/i', $base) && $zip->statIndex($i)['size'] < 50 * 1024 * 1024) {
                    $legacy[$base] = (string)$zip->getFromIndex($i);
                } elseif (preg_match('/\.json$/i', $base)) {
                    $d = json_decode((string)$zip->getFromIndex($i), true);
                    if (is_array($d) && isset($d['customers'])) { $zip->close(); return $d; }
                }
            }
            $zip->close();
        } elseif (in_array($ext, ['dbf', 'dbt', 'ini'], true)) {
            $legacy[$name] = (string)file_get_contents($tmp);
        }
    }
    if (!$legacy) throw new RuntimeException('Izabrani fajlovi ne sadrže podatke (očekuje se .json, .zip ili Nalozi.dbf).');
    return legacy_to_data($legacy);
}
