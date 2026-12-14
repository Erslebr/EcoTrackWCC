<?php
// For later: the CCTV counter POSTs here. Not used yet.
// POST header X-Api-Key, JSON body {"vehicle_type":"car_suv","direction":"incoming","count":1}
require __DIR__ . '/../includes/config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Method not allowed', 405);
if (!hash_equals(CCTV_API_KEY, $_SERVER['HTTP_X_API_KEY'] ?? '')) fail('Invalid API key', 401);
$b = body();
$count = isset($b['count']) && is_int($b['count']) ? $b['count'] : 1;
if (!in_array($b['direction'] ?? '', ['incoming', 'outgoing'], true) || $count < 1 || $count > 1000) fail('direction must be incoming/outgoing and count 1-1000');
try {
    $pdo = db();
    $s = $pdo->prepare("SELECT emission_factor FROM emission_factors WHERE category = ? AND type = 'vehicle'");
    $s->execute([(string) ($b['vehicle_type'] ?? '')]);
    $f = $s->fetchColumn();
    if ($f === false) fail('Unknown vehicle_type');
    $co2e = round($count * (float) $f, 3);
    $pdo->prepare('INSERT INTO vehicle_counts (vehicle_type, direction, vehicle_count, computed_co2e) VALUES (?,?,?,?)')->execute([$b['vehicle_type'], $b['direction'], $count, $co2e]);
    out(['ok' => true, 'computed_co2e' => $co2e], 201);
} catch (Throwable $e) { fail('Database error', 500); }
