<?php
declare(strict_types=1);

if (PHP_VERSION_ID < 80100) { http_response_code(500); exit('Potreban je PHP 8.1 ili noviji.'); }

const APP_ROOT = __DIR__ . '/..';

function config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $file = APP_ROOT . '/config.php';
        if (!is_file($file)) json_error('Nedostaje config.php. Kopiraj config.example.php u config.php i upiši podatke baze.', 500);
        $cfg = require $file;
        $cfg += ['db_host' => 'localhost', 'uploads_dir' => APP_ROOT . '/uploads', 'image_max' => 1600, 'image_quality' => 82, 'storage_limit_gb' => 10, 'debug' => false];
    }
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $pdo = new PDO(
            'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4',
            $c['db_user'], $c['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $pdo;
}

function json_out($data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}
function json_error(string $msg, int $code = 400): never { json_out(['error' => $msg], $code); }

set_exception_handler(function (Throwable $e) {
    error_log('[servis] ' . $e);
    $debug = false;
    try { $debug = (bool)(config()['debug'] ?? false); } catch (Throwable) {}
    json_error($debug ? $e->getMessage() : 'Greška na serveru.', 500);
});

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('servis_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 12));
    session_start();
}

function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    if (time() - ($_SESSION['seen'] ?? 0) > 60 * 60 * 12) { $_SESSION = []; return null; } // 12h neaktivnosti
    $_SESSION['seen'] = time();
    $st = db()->prepare('SELECT id, email FROM users WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    return $st->fetch() ?: null;
}

function require_user(): array {
    $u = current_user();
    if (!$u) json_error('Niste prijavljeni.', 401);
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && !hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        json_error('Sesija je istekla, osvežite stranicu.', 403);
    }
    return $u;
}

function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function read_json(): array {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw ?: 'null', true);
    if (!is_array($d)) json_error('Neispravan zahtev.');
    return $d;
}

function uploads_dir(): string {
    return rtrim((string)config()['uploads_dir'], '/\\');
}

/* ---------- datumi: ISO (JS) <-> DATETIME(3) ---------- */
function iso_to_db($v): ?string {
    if ($v === null || $v === '') return null;
    try { $d = new DateTimeImmutable((string)$v); } catch (Throwable) { return null; }
    return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
}
function db_to_iso(?string $v): ?string {
    if ($v === null) return null;
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s.v', $v, new DateTimeZone('UTC'))
      ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $v, new DateTimeZone('UTC'));
    return $d ? $d->format('Y-m-d\TH:i:s.v\Z') : null;
}
