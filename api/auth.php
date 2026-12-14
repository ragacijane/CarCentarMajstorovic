<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// GET  auth.php              -> {user, csrf} ili 401
// POST auth.php {action:"login", email, password}
// POST auth.php {action:"logout"}
// POST auth.php {action:"account", email, current, new}   (promena emaila/šifre)

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $u = current_user();
    if (!$u) json_error('Niste prijavljeni.', 401);
    json_out(['user' => ['email' => $u['email']], 'csrf' => csrf_token()]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error('Metod nije dozvoljen.', 405);

$in = read_json();
$action = $in['action'] ?? '';

if ($action === 'login') {
    $pdo = db();
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '?', 0, 45);
    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY");
    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 10) json_error('Previše neuspešnih pokušaja. Pokušajte ponovo za 15 minuta.', 429);

    $email = mb_strtolower(trim((string)($in['email'] ?? '')));
    $pass = (string)($in['password'] ?? '');
    $st = $pdo->prepare('SELECT id, email, password_hash FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u || !password_verify($pass, $u['password_hash'])) {
        $pdo->prepare('INSERT INTO login_attempts (ip, attempted_at) VALUES (?, UTC_TIMESTAMP())')->execute([$ip]);
        usleep(400000);
        json_error('Pogrešan email ili šifra.', 401);
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    start_session();
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id'], 'seen' => time(), 'csrf' => bin2hex(random_bytes(32))];
    json_out(['user' => ['email' => $u['email']], 'csrf' => $_SESSION['csrf']]);
}

if ($action === 'logout') {
    start_session();
    $_SESSION = [];
    session_destroy();
    json_out(['ok' => true]);
}

if ($action === 'account') {
    $u = require_user();
    $pdo = db();
    $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    if (!password_verify((string)($in['current'] ?? ''), (string)$st->fetchColumn())) json_error('Trenutna šifra nije tačna.');
    $email = mb_strtolower(trim((string)($in['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_error('Upišite ispravan email.');
    $new = (string)($in['new'] ?? '');
    if ($new !== '' && mb_strlen($new) < 8) json_error('Nova šifra mora imati najmanje 8 znakova.');
    $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
    $st->execute([$email, $u['id']]);
    if ($st->fetchColumn()) json_error('Taj email već koristi drugi nalog.');
    if ($new !== '') {
        $pdo->prepare('UPDATE users SET email = ?, password_hash = ? WHERE id = ?')->execute([$email, password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
    } else {
        $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$email, $u['id']]);
    }
    json_out(['user' => ['email' => $email], 'csrf' => $_SESSION['csrf']]);
}

json_error('Nepoznata akcija.');
