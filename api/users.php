<?php
// Admin only. GET = list, POST = create, PUT ?id= = change role/status/password
require __DIR__ . '/../includes/config.php';
$me = require_role('admin');
$m = $_SERVER['REQUEST_METHOD'];
const ROLES = ['admin', 'encoder', 'viewer'], STATUSES = ['active', 'inactive'];
try {
    $pdo = db();
    if ($m === 'GET') {
        $r = $pdo->query('SELECT user_id id, name, email, role, status FROM users ORDER BY name')->fetchAll();
        foreach ($r as &$x) $x['id'] = (int) $x['id'];
        out($r);
    }
    $b = body();
    $pw = (string) ($b['password'] ?? '');
    if ($m === 'POST') {
        $name = trim((string) ($b['name'] ?? ''));
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        if ($name === '' || strlen($name) > 100) fail('Enter a name (up to 100 characters)');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) fail('Enter a valid email address');
        if (!in_array($b['role'] ?? '', ROLES, true)) fail('Choose a role');
        if (strlen($pw) < 8) fail('The password must be at least 8 characters');
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)')->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT), $b['role']]);
        out(['ok' => true], 201);
    }
    if ($m === 'PUT') {
        $id = (int) ($_GET['id'] ?? 0);
        $set = []; $p = [];
        if (isset($b['role']) || isset($b['status'])) {
            if ($id === $me['id']) fail('You cannot change your own role or status');
            if (isset($b['role'])) { if (!in_array($b['role'], ROLES, true)) fail('Invalid role'); $set[] = 'role = ?'; $p[] = $b['role']; }
            if (isset($b['status'])) { if (!in_array($b['status'], STATUSES, true)) fail('Invalid status'); $set[] = 'status = ?'; $p[] = $b['status']; }
        }
        if ($pw !== '') {
            if (strlen($pw) < 8) fail('The password must be at least 8 characters');
            $set[] = 'password_hash = ?'; $p[] = password_hash($pw, PASSWORD_DEFAULT);
        }
        if ($set) { $p[] = $id; $pdo->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE user_id = ?')->execute($p); }
        out(['ok' => true]);
    }
    fail('Method not allowed', 405);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') fail('That email is already used', 409);
    fail('Database error', 500);
}
