<?php
// GET = list, PUT ?id= = update factor/notes, POST = add aircraft/fuel profile
require __DIR__ . '/../includes/config.php';
$m = $_SERVER['REQUEST_METHOD'];
$m === 'GET' ? require_login() : require_role('admin');
try {
    $pdo = db();
    if ($m === 'GET') {
        $r = $pdo->query('SELECT factor_id, category, type, emission_factor, unit, notes FROM emission_factors ORDER BY type, category')->fetchAll();
        foreach ($r as &$x) { $x['factor_id'] = (int) $x['factor_id']; $x['emission_factor'] = (float) $x['emission_factor']; }
        out($r);
    }
    $b = body();
    $v = num($b['emission_factor'] ?? null);
    $notes = substr((string) ($b['notes'] ?? ''), 0, 255);
    if ($m === 'PUT') {
        if ($v === null) fail('Emission factor must be a number, 0 or more');
        $pdo->prepare('UPDATE emission_factors SET emission_factor = ?, notes = ? WHERE factor_id = ?')->execute([$v, $notes, (int) ($_GET['id'] ?? 0)]);
        out(['ok' => true]);
    }
    if ($m === 'POST') {
        $cat = substr(trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) ($b['name'] ?? ''))), '_'), 0, 50);
        $unit = $b['unit'] ?? '';
        if ($cat === '') fail('Enter a name for the aircraft or fuel profile');
        if (!in_array($unit, ['kg CO2e/hour', 'kg CO2e/litre'], true)) fail('Choose per hour or per litre');
        if ($v === null) fail('Emission factor must be a number, 0 or more');
        $pdo->prepare("INSERT INTO emission_factors (category, type, emission_factor, unit, notes) VALUES (?, 'aircraft', ?, ?, ?)")->execute([$cat, $v, $unit, $notes]);
        out(['ok' => true], 201);
    }
    fail('Method not allowed', 405);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') fail('That name already exists', 409);
    fail('Database error', 500);
}
