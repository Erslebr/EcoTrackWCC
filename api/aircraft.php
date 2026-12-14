<?php
// GET = recent logs, POST = add (calculates CO2e), DELETE ?id= = remove
require __DIR__ . '/../includes/config.php';
$m = $_SERVER['REQUEST_METHOD'];
$user = $m === 'GET' ? require_login() : require_role('admin', 'encoder');
try {
    $pdo = db();
    if ($m === 'GET') {
        $r = $pdo->query('SELECT a.log_id id, a.date, a.aircraft_type, a.operation_type, a.activity_value, a.user_id uid, a.computed_co2e co2e, f.unit, u.name `by`
                          FROM aircraft_logs a LEFT JOIN emission_factors f ON f.category = a.aircraft_type LEFT JOIN users u ON u.user_id = a.user_id
                          ORDER BY a.date DESC, a.log_id DESC LIMIT 50')->fetchAll();
        foreach ($r as &$x) { $x['id'] = (int) $x['id']; $x['uid'] = (int) $x['uid']; $x['activity_value'] = (float) $x['activity_value']; $x['co2e'] = (float) $x['co2e']; }
        out($r);
    }
    if ($m === 'DELETE') {
        // encoders may delete only their own entries; admins any
        $pdo->prepare('DELETE FROM aircraft_logs WHERE log_id = ?' . ($user['role'] === 'admin' ? '' : ' AND user_id = ?'))
            ->execute($user['role'] === 'admin' ? [(int) ($_GET['id'] ?? 0)] : [(int) ($_GET['id'] ?? 0), $user['id']]);
        out(['ok' => true]);
    }
    if ($m === 'POST') {
        $b = body();
        $date = (string) ($b['date'] ?? '');
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) fail('Enter a valid date');
        if ($date > date('Y-m-d')) fail('The date cannot be in the future');
        if (!in_array($b['operation_type'] ?? '', ['Taxi', 'Ground run', 'Training sortie', 'Other'], true)) fail('Choose an operation type');
        $v = num($b['activity_value'] ?? null, 10000);
        if (!$v) fail('Enter an amount greater than 0 (up to 10,000)');
        $s = $pdo->prepare("SELECT emission_factor FROM emission_factors WHERE category = ? AND type = 'aircraft'");
        $s->execute([(string) ($b['aircraft_type'] ?? '')]);
        $f = $s->fetchColumn();
        if ($f === false) fail('Choose an aircraft or fuel profile');
        $co2e = round($v * (float) $f, 3);
        $pdo->prepare('INSERT INTO aircraft_logs (user_id, date, aircraft_type, operation_type, activity_value, computed_co2e) VALUES (?,?,?,?,?,?)')
            ->execute([$user['id'], $date, $b['aircraft_type'], $b['operation_type'], $v, $co2e]);
        out(['ok' => true, 'computed_co2e' => $co2e], 201);
    }
    fail('Method not allowed', 405);
} catch (Throwable $e) { fail('Database error', 500); }
