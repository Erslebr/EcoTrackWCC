<?php
// Public, read-only status for the landing page. No user data, no counts, only "is it alive" info.
require __DIR__ . '/../includes/config.php';
try {
    $pdo = db();
    $age = $pdo->query('SELECT TIMESTAMPDIFF(SECOND, MAX(timestamp), NOW()) FROM vehicle_counts')->fetchColumn();
    $lastV = $pdo->query('SELECT MAX(timestamp) FROM vehicle_counts')->fetchColumn();
    $lastA = $pdo->query('SELECT MAX(date) FROM aircraft_logs')->fetchColumn();
    $today = date('Y-m-d');
    out([
        'camera_live'   => $age !== null && $age !== false && (int) $age < 300,
        'camera_age'    => ($age === null || $age === false) ? null : (int) $age,
        'camera_last'   => $lastV ? date('M j, g:i A', strtotime($lastV)) : null,
        'aircraft_last' => $lastA ? ($lastA === $today ? 'today' : date('M j', strtotime($lastA))) : null,
    ]);
} catch (Throwable $e) { fail('Status unavailable', 500); }
