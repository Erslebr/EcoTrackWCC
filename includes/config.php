<?php
// Database settings. XAMPP defaults: user "root", empty password.
const DB_HOST = 'localhost', DB_NAME = 'ecotrack_wcc', DB_USER = 'root', DB_PASS = '';
// Use the same time zone as your MySQL server / PC so "today" lines up.
date_default_timezone_set('Asia/Manila');
// The CCTV counter (later) must send this in the X-Api-Key header. Change it.
const CCTV_API_KEY = 'change-me';

function db(bool $withName = true): PDO {
    $dsn = 'mysql:host=' . DB_HOST . ($withName ? ';dbname=' . DB_NAME : '') . ';charset=utf8mb4';
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}
function out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
function fail(string $msg, int $code = 400): void { out(['error' => $msg], $code); }
function body(): array { $j = json_decode(file_get_contents('php://input'), true); return is_array($j) ? $j : []; }
function num($v, float $max = 1e5): ?float {
    return (is_int($v) || is_float($v) || (is_string($v) && trim($v) !== '')) && is_numeric($v) && $v >= 0 && $v <= $max ? (float) $v : null;
}
function pretty(string $s): string { return ucwords(str_replace('_', ' ', $s)); }

// ---- sessions, login and roles ----
// viewer = read only | encoder = viewer + add aircraft logs | admin = everything (factors, users)
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $id = $_SESSION['uid'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] === 'GET') session_write_close();
    if (!$id) return $u = null;
    try {
        // Read from the database on every request so role/status changes apply immediately.
        $s = db()->prepare("SELECT user_id id, name, email, role FROM users WHERE user_id = ? AND status = 'active'");
        $s->execute([$id]);
        $r = $s->fetch();
    } catch (Throwable $e) { fail('Database unavailable', 500); }
    if ($r) $r['id'] = (int) $r['id'];
    return $u = ($r ?: null);
}
// Browsers cannot add this header on a cross-site request, which blocks CSRF.
function check_csrf(): void {
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'OPTIONS'], true) && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') fail('Bad request', 400);
}
function require_login(): array {
    check_csrf();
    $u = current_user();
    if (!$u) fail('Please sign in', 401);
    return $u;
}
function require_role(string ...$roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) fail('You do not have permission to do that', 403);
    return $u;
}
