<?php
// Run once in the browser: http://localhost/ecotrack/database/setup.php
require __DIR__ . '/../includes/config.php';
header('Content-Type: text/plain; charset=utf-8');
try {
    $pdo = db(false);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4');
    $pdo->exec('USE `' . DB_NAME . '`');
    if ($pdo->query("SHOW TABLES LIKE 'users'")->fetch()) exit("Already set up. Open pages/dashboard.html through localhost.\n");

    $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/schema.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $q) $pdo->exec($q);

    $pdo->prepare('INSERT INTO users (name,email,password_hash,role) VALUES (?,?,?,?)')
        ->execute(['Administrator', 'admin@wcc.edu', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);

    $f  = $pdo->query('SELECT category, emission_factor FROM emission_factors')->fetchAll(PDO::FETCH_KEY_PAIR);
    $iv = $pdo->prepare('INSERT INTO vehicle_counts (timestamp,vehicle_type,direction,vehicle_count,computed_co2e) VALUES (?,?,?,?,?)');
    $ia = $pdo->prepare('INSERT INTO aircraft_logs (user_id,date,aircraft_type,operation_type,activity_value,computed_co2e) VALUES (1,?,?,?,?,?)');
    $base = ['motorcycle' => 40, 'car_suv' => 90, 'van_truck' => 15];
    for ($i = 13; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-$i day"));
        $wk  = date('N', strtotime($day)) > 5 ? 0.4 : 1;
        foreach ($base as $type => $n) foreach (['incoming', 'outgoing'] as $dir) {
            $c = (int) round($n * $wk * mt_rand(80, 120) / 100);
            $iv->execute([$day . ' 12:00:00', $type, $dir, $c, round($c * $f[$type], 3)]);
        }
        if ($wk == 1 || mt_rand(0, 1)) {
            $h = mt_rand(3, 18) / 10;
            $ia->execute([$day, 'cessna_172', ['Training sortie', 'Ground run', 'Taxi'][mt_rand(0, 2)], $h, round($h * $f['cessna_172'], 3)]);
        }
    }
    echo "Done. Database '" . DB_NAME . "' created with sample data.\nAdmin (for later): admin@wcc.edu / admin123\nNow open pages/dashboard.html through localhost.\n";
} catch (Throwable $e) {
    http_response_code(500);
    echo "Setup failed: " . $e->getMessage() . "\nCheck that MySQL is running and includes/config.php is correct.\n";
}
