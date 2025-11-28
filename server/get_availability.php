<?php
// MySQLi version aligned to db.php (no config.php)
require_once __DIR__ . '/db.php';

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

// Expects GET or POST: service, date (YYYY-MM-DD), optional type
$service = isset($_REQUEST['service']) ? trim((string)$_REQUEST['service']) : null;
$date = isset($_REQUEST['date']) ? trim((string)$_REQUEST['date']) : null;
$type = isset($_REQUEST['type']) ? trim((string)$_REQUEST['type']) : null;

if (!$service || !$date) {
    json_response(['success' => false, 'error' => 'Missing service or date'], 400);
}

try {
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception('Database connection error');
    }

    $blockedStatuses = "('PENDING','ACCEPTED','OVER THE COUNTER PAYMENT','PENDING PAYMENT','PARTIALLY PAID','FULLY PAID')";
    if ($type) {
        $stmt = $conn->prepare("SELECT time, status FROM bookings WHERE service_name = ? AND event_type = ? AND date = ? AND status IN $blockedStatuses");
        $stmt->bind_param('sss', $service, $type, $date);
    } else {
        $stmt = $conn->prepare("SELECT time, status FROM bookings WHERE service_name = ? AND date = ? AND status IN $blockedStatuses");
        $stmt->bind_param('ss', $service, $date);
    }

    $stmt->execute();
    $res = $stmt->get_result();

    $booked = [];
    while ($row = $res->fetch_assoc()) {
        $booked[] = [
            'time' => $row['time'],
            'status' => $row['status'],
        ];
    }
    $stmt->close();

    json_response([
        'success' => true,
        'service' => $service,
        'date' => $date,
        'type' => $type,
        'booked' => $booked,
    ]);
} catch (Throwable $e) {
    json_response([
        'success' => false,
        'error' => 'Server error',
        'message' => $e->getMessage(),
    ], 500);
}