<?php
require __DIR__ . '/../includes/config.php';
require_login();
try {
    $pdo = db();
    $today = date('Y-m-d'); $tom = date('Y-m-d', strtotime('+1 day')); $yest = date('Y-m-d', strtotime('-1 day'));
    $ms = date('Y-m-01'); $lms = date('Y-m-01', strtotime('first day of last month'));
    $lme = min($ms, date('Y-m-d', strtotime("$lms +" . (int) date('j') . ' days'))); // same span of last month

    $V = $pdo->prepare("SELECT COALESCE(SUM(vehicle_count),0) c, COALESCE(SUM(computed_co2e),0) e,
        COALESCE(SUM(CASE WHEN direction='incoming' THEN vehicle_count END),0) i,
        COALESCE(SUM(CASE WHEN direction='outgoing' THEN vehicle_count END),0) o
        FROM vehicle_counts WHERE timestamp >= ? AND timestamp < ?");
    $A = $pdo->prepare('SELECT COUNT(*) c, COALESCE(SUM(computed_co2e),0) e FROM aircraft_logs WHERE date >= ? AND date < ?');
    $vs = function ($f, $t) use ($V) { $V->execute([$f, $t]); return array_map('floatval', $V->fetch()); };
    $as = function ($f, $t) use ($A) { $A->execute([$f, $t]); return array_map('floatval', $A->fetch()); };
    $pct = fn($n, $p) => $p > 0 ? (int) round(($n - $p) / $p * 100) : null;

    $vt = $vs($today, $tom); $vy = $vs($yest, $today); $at = $as($today, $tom); $ay = $as($yest, $today);
    $vm = $vs($ms, $tom);    $am = $as($ms, $tom);     $vl = $vs($lms, $lme);  $al = $as($lms, $lme);
    $co2t = $vt['e'] + $at['e']; $co2y = $vy['e'] + $ay['e'];
    $mon = $vm['e'] + $am['e'];  $monPrev = $vl['e'] + $al['e'];

    // last 7 days for the trend chart
    $start = date('Y-m-d', strtotime('-6 day'));
    $days = [];
    for ($i = 6; $i >= 0; $i--) { $k = date('Y-m-d', strtotime("-$i day")); $days[$k] = ['d' => date('D', strtotime($k)), 'v' => 0, 'a' => 0]; }
    $q = $pdo->prepare('SELECT DATE(timestamp) d, SUM(computed_co2e) e FROM vehicle_counts WHERE timestamp >= ? GROUP BY d');
    $q->execute([$start]);
    foreach ($q as $r) if (isset($days[$r['d']])) $days[$r['d']]['v'] = round((float) $r['e'], 1);
    $q = $pdo->prepare('SELECT date d, SUM(computed_co2e) e FROM aircraft_logs WHERE date >= ? GROUP BY date');
    $q->execute([$start]);
    foreach ($q as $r) if (isset($days[$r['d']])) $days[$r['d']]['a'] = round((float) $r['e'], 1);

    // recent activity: newest vehicle rows + aircraft logs merged
    $ev = [];
    foreach ($pdo->query('SELECT timestamp, vehicle_type, direction, vehicle_count FROM vehicle_counts ORDER BY timestamp DESC, count_id DESC LIMIT 3') as $r) {
        $ts = strtotime($r['timestamp']);
        $w = date('Y-m-d', $ts) === $today ? date('g:i A', $ts) : date('M j, g:i A', $ts);
        $ev[] = ['key' => $r['timestamp'], 'k' => 'vehicle', 'title' => 'Vehicle Count Updated',
                 'sub' => $w . ' • +' . (int) $r['vehicle_count'] . ' ' . pretty($r['vehicle_type']) . ' (' . ($r['direction'] === 'incoming' ? 'In' : 'Out') . ')'];
    }
    foreach ($pdo->query('SELECT a.date, a.aircraft_type, a.activity_value, f.unit FROM aircraft_logs a LEFT JOIN emission_factors f ON f.category = a.aircraft_type ORDER BY a.date DESC, a.log_id DESC LIMIT 3') as $r) {
        $w = $r['date'] === $today ? 'Today' : date('M j', strtotime($r['date']));
        $ev[] = ['key' => $r['date'] . ' 00:00:00', 'k' => 'aircraft', 'title' => 'Aircraft Log Added',
                 'sub' => $w . ' • ' . pretty($r['aircraft_type']) . ' • ' . (float) $r['activity_value'] . (str_ends_with((string) $r['unit'], 'litre') ? ' L' : ' hrs')];
    }
    usort($ev, fn($a, $b) => strcmp($b['key'], $a['key']));
    $act = array_map(fn($e) => ['k' => $e['k'], 'title' => $e['title'], 'sub' => $e['sub']], array_slice($ev, 0, 3));

    // "live" = a CCTV count arrived within the last 5 minutes
    $age = $pdo->query('SELECT TIMESTAMPDIFF(SECOND, MAX(timestamp), NOW()) FROM vehicle_counts')->fetchColumn();

    out([
        'today' => ['vehicles' => (int) $vt['c'], 'aircraft' => (int) $at['c'], 'co2e' => round($co2t, 1), 'in' => (int) $vt['i'], 'out' => (int) $vt['o']],
        'pct'   => ['veh' => $pct($vt['c'], $vy['c']), 'air' => $pct($at['c'], $ay['c']), 'co2' => $pct($co2t, $co2y), 'month' => $pct($mon, $monPrev)],
        'month' => ['veh' => round($vm['e'], 2), 'air' => round($am['e'], 2), 'total' => round($mon, 2)],
        'days'  => array_values($days),
        'activity' => $act,
        'live'  => $age !== null && $age !== false && (int) $age < 300,
    ]);
} catch (Throwable $e) { fail('Database unavailable', 500); }
