<?php
// ?action=me (GET) | login, logout, password (POST)
require __DIR__ . '/../includes/config.php';
$a = $_GET['action'] ?? 'me';
$m = $_SERVER['REQUEST_METHOD'];

if ($a === 'me' && $m === 'GET') { $u = current_user(); $u ? out($u) : fail('Not signed in', 401); }
check_csrf();

if ($a === 'login' && $m === 'POST') {
    if (($_SESSION['lock'] ?? 0) > time()) fail('Too many attempts. Try again in a minute.', 429);
    $b = body();
    try {
        $s = db()->prepare("SELECT user_id, password_hash FROM users WHERE email = ? AND status = 'active'");
        $s->execute([strtolower(trim((string) ($b['email'] ?? '')))]);
        $u = $s->fetch();
    } catch (Throwable $e) { fail('Database unavailable', 500); }
    if ($u && password_verify((string) ($b['password'] ?? ''), $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $u['user_id'];
        unset($_SESSION['fails'], $_SESSION['lock']);
        out(['ok' => true]);
    }
    $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
    if ($_SESSION['fails'] >= 5) { $_SESSION['lock'] = time() + 60; $_SESSION['fails'] = 0; }
    usleep(400000);
    fail('Incorrect email or password', 401);
}

if ($a === 'logout' && $m === 'POST') { $_SESSION = []; session_destroy(); out(['ok' => true]); }

if ($a === 'password' && $m === 'POST') {
    $me = require_login();
    $b = body();
    $new = (string) ($b['new'] ?? '');
    if (strlen($new) < 8) fail('The new password must be at least 8 characters');
    try {
        $pdo = db();
        $s = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ?');
        $s->execute([$me['id']]);
        if (!password_verify((string) ($b['current'] ?? ''), (string) $s->fetchColumn())) fail('Your current password is incorrect');
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        out(['ok' => true]);
    } catch (PDOException $e) { fail('Database error', 500); }
}
fail('Not found', 404);
