<?php
// create_booking_mysqli.php (updated)
// Inserts a booking using MySQLi via db.php, aligned with the expanded status flow.

header('Content-Type: application/json; charset=utf-8');
// Optional: allow your app origin
// header('Access-Control-Allow-Origin: https://casapelaezcebu.swuitapp.com');

require_once __DIR__ . '/../db.php'; // expects $conn (MySQLi)

function json_error(int $code, string $error): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!isset($conn) || !$conn || $conn->connect_error) {
    json_error(500, 'db_connection_failed');
}

// Read POST data
$service = isset($_POST['service']) ? trim((string)$_POST['service']) : '';
$type    = isset($_POST['type']) ? trim((string)$_POST['type']) : '';
$categoryRaw = isset($_POST['category']) ? (string)$_POST['category'] : (isset($_POST['booking_category']) ? (string)$_POST['booking_category'] : '');
$category    = strtoupper(trim($categoryRaw));
$allowedCat  = ['EVENT','ROOM','PHOTOSHOOT'];
if (!in_array($category, $allowedCat, true)) { $category = ''; }
// Auto-infer category when not provided
if ($category === '') {
    $svc = strtoupper((string)$service);
    $typ = strtoupper((string)$type);
    if (preg_match('/PHOTO|PHOTOGRAPH|SHOOT/', $svc) || strpos($typ, 'PHOTO') !== false || strpos($typ, 'SHOOT') !== false) {
        $category = 'PHOTOSHOOT';
    } elseif (preg_match('/ROOM|SUITE|ACCOMMODATION|DELUXE|SUPERIOR|STANDARD|FAMILY/', $svc) || strpos($typ, 'ROOM') !== false) {
        $category = 'ROOM';
    } else {
        $category = 'EVENT';
    }
}
$price   = isset($_POST['price']) ? trim((string)$_POST['price']) : '';
$date    = isset($_POST['date']) ? trim((string)$_POST['date']) : '';
$time    = isset($_POST['time']) ? trim((string)$_POST['time']) : '';

// Validate required fields (price optional — defaults to 0.00 if omitted)
if ($service === '' || $date === '' || $time === '') {
    json_error(400, 'missing_fields');
}

// Validate date (YYYY-MM-DD)
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    json_error(422, 'invalid_date_format');
}

// Validate price if provided
if ($price !== '' && !preg_match('/^\d+(\.\d{1,2})?$/', $price)) {
    json_error(422, 'invalid_price');
}

// Basic time validation (length check only; format is free-form like "8:00 AM - 12:00 PM")
if (strlen($time) > 40) {
    json_error(422, 'invalid_time');
}

// Prevent duplicate active bookings for the same slot
// Block across new statuses; allow rebooking when status is 'cancelled'
$blocked = "('pending','accepted','confirmed','over_the_counter_payment','pending_payment','partially_paid','fully_paid','paid')";

// Check using new columns first (service_name/event_type + optional booking_category)
if ($category !== '') {
    $dup = $conn->prepare(
        "SELECT id FROM bookings WHERE service_name = ? AND event_type = ? AND booking_category = ? AND date = ? AND time = ? AND status IN $blocked ORDER BY id DESC LIMIT 1"
    );
} else {
    $dup = $conn->prepare(
        "SELECT id FROM bookings WHERE service_name = ? AND event_type = ? AND date = ? AND time = ? AND status IN $blocked ORDER BY id DESC LIMIT 1"
    );
}
if (!$dup) {
    json_error(500, 'dup_stmt_prepare_failed');
}
if ($category !== '') {
    $dup->bind_param('sssss', $service, $type, $category, $date, $time);
} else {
    $dup->bind_param('ssss', $service, $type, $date, $time);
}
if (!$dup->execute()) {
    $dup->close();
    json_error(500, 'dup_stmt_execute_failed');
}
$dup->store_result();
if ($dup->num_rows > 0) {
    $dup->close();
    json_error(409, 'already_booked');
}
$dup->close();

// Prepare insert (default initial status: 'pending')
$priceValue = ($price === '' ? 0.00 : (float)$price);

if ($category !== '') {
    $stmt = $conn->prepare(
        "INSERT INTO bookings (service_name, event_type, booking_category, price, date, time, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')"
    );
} else {
    $stmt = $conn->prepare(
        "INSERT INTO bookings (service_name, event_type, price, date, time, status) VALUES (?, ?, ?, ?, ?, 'pending')"
    );
}
if (!$stmt) {
    json_error(500, 'stmt_prepare_failed');
}

if ($category !== '') {
    $stmt->bind_param('sssdss', $service, $type, $category, $priceValue, $date, $time);
} else {
    $stmt->bind_param('ssdss', $service, $type, $priceValue, $date, $time);
}

if ($stmt->execute()) {
    http_response_code(201);
    echo json_encode(['ok' => true, 'id' => $stmt->insert_id, 'category' => ($category !== '' ? $category : null)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} else {
    // 1062 => duplicate entry (unique constraint violation)
    if ($conn->errno === 1062) {
        $stmt->close();
        json_error(409, 'already_booked');
    }
    $stmt->close();
    json_error(500, 'db_error');
}

$stmt->close();
$conn->close();
?>