
<?php
require __DIR__ . '/../includes/config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = db();

    // Accept JSON data from Python
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        http_response_code(400);
        exit(json_encode([
            'success' => false,
            'message' => 'Invalid JSON input'
        ]));
    }

    // Validate required fields
    $vehicle_type = $data['vehicle_type'] ?? '';
    $direction = $data['direction'] ?? '';
    $vehicle_count = (int) ($data['vehicle_count'] ?? 0);

    $allowed_types = [
        'motorcycle',
        'car_suv',
        'van_truck'
    ];

    $allowed_directions = [
        'incoming',
        'outgoing'
    ];

    if (
        !in_array($vehicle_type, $allowed_types, true) ||
        !in_array($direction, $allowed_directions, true) ||
        $vehicle_count < 1
    ) {
        http_response_code(400);
        exit(json_encode([
            'success' => false,
            'message' => 'Invalid vehicle data'
        ]));
    }

    // Retrieve emission factor
    $stmt = $pdo->prepare(
        'SELECT emission_factor
         FROM emission_factors
         WHERE category = ?'
    );

    $stmt->execute([$vehicle_type]);

    $factor = $stmt->fetchColumn();

    if ($factor === false) {
        http_response_code(400);
        exit(json_encode([
            'success' => false,
            'message' => 'Emission factor not found'
        ]));
    }

    // Calculate emissions
    $computed_co2e = round(
        $vehicle_count * (float) $factor,
        3
    );

    // Insert vehicle record
    $stmt = $pdo->prepare(
        'INSERT INTO vehicle_counts
        (timestamp, vehicle_type, direction, vehicle_count, computed_co2e)
        VALUES (NOW(), ?, ?, ?, ?)'
    );

    $stmt->execute([
        $vehicle_type,
        $direction,
        $vehicle_count,
        $computed_co2e
    ]);

    http_response_code(201);

    echo json_encode([
        'success' => true,
        'message' => 'Vehicle record saved',
        'data' => [
            'vehicle_type' => $vehicle_type,
            'direction' => $direction,
            'vehicle_count' => $vehicle_count,
            'computed_co2e' => $computed_co2e
        ]
    ]);

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Database unavailable'
    ]);
}
