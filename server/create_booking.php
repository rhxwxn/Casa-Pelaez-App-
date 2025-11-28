<?php
// MySQLi version aligned to db.php (no config.php)
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function require_post_params(array $required): array {
    $missing = [];
    foreach ($required as $key) {
        if (!isset($_POST[$key]) || trim((string)$_POST[$key]) === '') {
            $missing[] = $key;
        }
    }
    if (!empty($missing)) {
        json_response([
            'success' => false,
            'error' => 'Missing required parameters',
            'missing' => $missing,
        ], 400);
        exit;
    }
    $out = [];
    foreach ($required as $key) {
        $out[$key] = trim((string)$_POST[$key]);
    }
    return $out;
}

// Expects POST: service (maps to service_name), date (YYYY-MM-DD), time (string);
// optional type (event_type), price, and optional category (booking_category: EVENT|ROOM|PHOTOSHOOT)
// Requires authentication via Authorization: Bearer <token> or user_token param
$base = require_post_params(['service', 'date', 'time']);
$type = isset($_POST['type']) ? trim((string)$_POST['type']) : '';
$categoryRaw = isset($_POST['category']) ? (string)$_POST['category'] : (isset($_POST['booking_category']) ? (string)$_POST['booking_category'] : '');
$category = strtoupper(trim($categoryRaw));
$allowedCategories = ['EVENT','ROOM','PHOTOSHOOT'];
if (!in_array($category, $allowedCategories, true)) {
    $category = '';
}
// Auto-infer category when not provided
if ($category === '') {
    $svc = strtoupper((string)$base['service']);
    $typ = strtoupper((string)$type);
    if (preg_match('/PHOTO|PHOTOGRAPH|SHOOT/', $svc) || strpos($typ, 'PHOTO') !== false || strpos($typ, 'SHOOT') !== false) {
        $category = 'PHOTOSHOOT';
    } elseif (preg_match('/ROOM|SUITE|ACCOMMODATION|DELUXE|SUPERIOR|STANDARD|FAMILY/', $svc) || strpos($typ, 'ROOM') !== false) {
        $category = 'ROOM';
    } else {
        $category = 'EVENT';
    }
}
$price = isset($_POST['price']) ? trim((string)$_POST['price']) : null; // optional

try {
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception('Database connection error');
    }

    // Verify schema has required columns
    $schemaRes = $conn->query('SELECT DATABASE()');
    $schemaRow = $schemaRes ? $schemaRes->fetch_row() : null;
    $schema = $schemaRow ? $conn->real_escape_string($schemaRow[0]) : '';
    $cols = [];
    if ($schema !== '') {
        $resCols = $conn->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$schema' AND TABLE_NAME = 'bookings'");
        if ($resCols) {
            while ($row = $resCols->fetch_assoc()) { $cols[$row['COLUMN_NAME']] = true; }
        }
    }
    if (!isset($cols['user_id'])) {
        throw new Exception("Database schema missing 'user_id' in 'bookings'. Please apply the migration to add user_id.");
    }

    // Authenticate and resolve user
    $user = require_user($conn);
    $userId = (int)$user['id'];

    // Prevent duplicate active bookings for the same slot (consider type/category only if provided)
    // Block slots across the new flow; allow rebooking cancelled slots
    $blockedStatuses = "('PENDING','ACCEPTED','OVER THE COUNTER PAYMENT','PENDING PAYMENT','PARTIALLY PAID','FULLY PAID')";
    if ($type !== '' && $category !== '' && isset($cols['booking_category'])) {
        $stmt = $conn->prepare(
            "SELECT id FROM bookings WHERE service_name = ? AND event_type = ? AND booking_category = ? AND date = ? AND time = ? AND status IN $blockedStatuses ORDER BY id DESC LIMIT 1"
        );
        $stmt->bind_param('sssss', $base['service'], $type, $category, $base['date'], $base['time']);
    } elseif ($type !== '') {
        $stmt = $conn->prepare(
            "SELECT id FROM bookings WHERE service_name = ? AND event_type = ? AND date = ? AND time = ? AND status IN $blockedStatuses ORDER BY id DESC LIMIT 1"
        );
        $stmt->bind_param('ssss', $base['service'], $type, $base['date'], $base['time']);
    } elseif ($category !== '' && isset($cols['booking_category'])) {
        $stmt = $conn->prepare(
            "SELECT id FROM bookings WHERE service_name = ? AND booking_category = ? AND date = ? AND time = ? AND status IN $blockedStatuses ORDER BY id DESC LIMIT 1"
        );
        $stmt->bind_param('ssss', $base['service'], $category, $base['date'], $base['time']);
    } else {
        $stmt = $conn->prepare(
            "SELECT id FROM bookings WHERE service_name = ? AND date = ? AND time = ? AND status IN $blockedStatuses ORDER BY id DESC LIMIT 1"
        );
        $stmt->bind_param('sss', $base['service'], $base['date'], $base['time']);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $existing = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if ($existing) {
        json_response([
            'success' => false,
            'error' => 'Slot already booked',
        ], 409);
        exit;
    }

    // Insert booking; schema: id, user_id, service_name, event_type, booking_category (optional), date, time, status, price
    if ($price !== null && $price !== '') {
        $p = (float)$price;
        if ($category !== '' && isset($cols['booking_category'])) {
            $stmt = $conn->prepare("INSERT INTO bookings (user_id, service_name, event_type, booking_category, date, time, status, price) VALUES (?, ?, ?, ?, ?, ?, 'PENDING', ?) ");
            // 7 placeholders => i (user_id), s, s, s, s, s, d (price)
            $stmt->bind_param('isssssd', $userId, $base['service'], $type, $category, $base['date'], $base['time'], $p);
        } else {
            $stmt = $conn->prepare("INSERT INTO bookings (user_id, service_name, event_type, date, time, status, price) VALUES (?, ?, ?, ?, ?, 'PENDING', ?) ");
            $stmt->bind_param('issssd', $userId, $base['service'], $type, $base['date'], $base['time'], $p);
        }
    } else {
        if ($category !== '' && isset($cols['booking_category'])) {
            $stmt = $conn->prepare("INSERT INTO bookings (user_id, service_name, event_type, booking_category, date, time, status) VALUES (?, ?, ?, ?, ?, ?, 'PENDING')");
            $stmt->bind_param('isssss', $userId, $base['service'], $type, $category, $base['date'], $base['time']);
        } else {
            $stmt = $conn->prepare("INSERT INTO bookings (user_id, service_name, event_type, date, time, status) VALUES (?, ?, ?, ?, ?, 'PENDING')");
            $stmt->bind_param('issss', $userId, $base['service'], $type, $base['date'], $base['time']);
        }
    }
    $stmt->execute();
    $bookingId = (int)$stmt->insert_id;
    $stmt->close();

    json_response([
        'success' => true,
        'booking_id' => $bookingId,
        'booking_ref' => 'B-' . str_pad((string)$bookingId, 6, '0', STR_PAD_LEFT),
        'status' => 'pending',
        'user_id' => $userId,
        'service' => $base['service'],
        'type' => $type,
        'category' => $category,
        'date' => $base['date'],
        'time' => $base['time'],
        'price' => $price,
    ]);
} catch (Throwable $e) {
    json_response([
        'success' => false,
        'error' => 'Server error',
        'message' => $e->getMessage(),
    ], 500);
}