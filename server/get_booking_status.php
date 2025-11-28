<?php
// get_booking_status.php (MySQLi version)
// Returns the current status and details of a booking.
// Supports lookup by `booking_id` OR composite keys: `service` (+ optional `type`), `date`, `time`.

declare(strict_types=1);
require_once __DIR__ . '/db.php'; // uses $conn (MySQLi)

function json_response(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Read POST parameters
$bookingId = isset($_POST['booking_id']) ? trim((string)$_POST['booking_id']) : '';
$service   = isset($_POST['service']) ? trim((string)$_POST['service']) : '';
$type      = isset($_POST['type']) ? trim((string)$_POST['type']) : '';
$categoryRaw = isset($_POST['category']) ? (string)$_POST['category'] : (isset($_POST['booking_category']) ? (string)$_POST['booking_category'] : '');
$category = strtoupper(trim($categoryRaw));
$allowedCategories = ['EVENT','ROOM','PHOTOSHOOT'];
if (!in_array($category, $allowedCategories, true)) { $category = ''; }
$date      = isset($_POST['date']) ? trim((string)$_POST['date']) : '';
$time      = isset($_POST['time']) ? trim((string)$_POST['time']) : '';

$row = null;

// 1) Lookup by booking_id
if ($bookingId !== '') {
    if (!ctype_digit($bookingId)) {
        json_response(['success' => false, 'error' => 'Invalid booking_id format'], 400);
    }

    $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, status, price, balance FROM bookings WHERE id = ? LIMIT 1');
    if (!$stmt) {
        json_response(['success' => false, 'error' => 'Server error: prepare failed'], 500);
    }
    $idInt = (int)$bookingId;
    $stmt->bind_param('i', $idInt);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        $row = $res->fetch_assoc();
    }
    $stmt->close();
}

// 2) Composite lookup by service/date/time (+ optional type)
if ($row === null) {
    if ($service === '' || $date === '' || $time === '') {
        json_response(['success' => false, 'error' => 'Missing required parameters (service, date, time)'], 400);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        json_response(['success' => false, 'error' => 'Invalid date format, expected YYYY-MM-DD'], 422);
    }

    if ($type !== '' && $category !== '') {
        $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, status, price, balance FROM bookings WHERE service_name = ? AND event_type = ? AND booking_category = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('sssss', $service, $type, $category, $date, $time);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
            }
            $stmt->close();
        }
        // Legacy fallback
        if ($row === null) {
            $stmt = $conn->prepare('SELECT id, service AS service_name, type AS event_type, date, time, status, price, balance FROM bookings WHERE service = ? AND type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('ssss', $service, $type, $date, $time);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    $row = $res->fetch_assoc();
                }
                $stmt->close();
            }
        }
    } elseif ($type !== '') {
        $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, status, price, balance FROM bookings WHERE service_name = ? AND event_type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('ssss', $service, $type, $date, $time);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
            }
            $stmt->close();
        }
        // Legacy fallback
        if ($row === null) {
            $stmt = $conn->prepare('SELECT id, service AS service_name, type AS event_type, date, time, status, price, balance FROM bookings WHERE service = ? AND type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('ssss', $service, $type, $date, $time);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    $row = $res->fetch_assoc();
                }
                $stmt->close();
            }
        }
    } elseif ($category !== '') {
        $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, status, price, balance FROM bookings WHERE service_name = ? AND booking_category = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('ssss', $service, $category, $date, $time);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
            }
            $stmt->close();
        }
        // Legacy fallback (no category in legacy schema)
        if ($row === null) {
            $stmt = $conn->prepare('SELECT id, service AS service_name, type AS event_type, date, time, status, price, balance FROM bookings WHERE service = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('sss', $service, $date, $time);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    $row = $res->fetch_assoc();
                }
                $stmt->close();
            }
        }
    } else {
        $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, status, price, balance FROM bookings WHERE service_name = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('sss', $service, $date, $time);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
            }
            $stmt->close();
        }
        // Legacy fallback
        if ($row === null) {
            $stmt = $conn->prepare('SELECT id, service AS service_name, type AS event_type, date, time, status, price, balance FROM bookings WHERE service = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('sss', $service, $date, $time);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    $row = $res->fetch_assoc();
                }
                $stmt->close();
            }
        }
}
}

// 3) Not found
if ($row === null) {
    json_response(['success' => false, 'error' => 'Booking not found'], 404);
}

    // 4) Normalize status; return uppercase and a lowercase key for client compatibility
    $raw = isset($row['status']) ? trim((string)$row['status']) : 'PENDING';
    $s = strtoupper($raw);
    switch ($s) {
        case 'PENDING': $status = 'PENDING'; $statusKey = 'pending'; break;
        case 'ACCEPTED': $status = 'ACCEPTED'; $statusKey = 'accepted'; break;
        case 'OVER THE COUNTER PAYMENT':
        case 'OVER_THE_COUNTER_PAYMENT': $status = 'OVER THE COUNTER PAYMENT'; $statusKey = 'over_the_counter_payment'; break;
        case 'PENDING PAYMENT':
        case 'PENDING_PAYMENT':
        case 'CONFIRM_PAYMENT': $status = 'PENDING PAYMENT'; $statusKey = 'pending_payment'; break;
        case 'PARTIALLY PAID':
        case 'PARTIALLY_PAID': $status = 'PARTIALLY PAID'; $statusKey = 'partially_paid'; break;
        case 'FULLY PAID':
        case 'FULLY_PAID':
        case 'PAID': $status = 'FULLY PAID'; $statusKey = 'fully_paid'; break;
        case 'REJECTED': $status = 'CANCELLED'; $statusKey = 'cancelled'; break; // legacy mapping
        default: $status = 'PENDING'; $statusKey = 'pending';
    }

    // Compute helpers for UI
    // Robust price parsing: handle strings like "₱2,000.00"
    $rawPrice = isset($row['price']) ? (string)$row['price'] : '';
    $normalizedPrice = preg_replace('/[^0-9.]/', '', $rawPrice);
    $priceNum = ($normalizedPrice !== '' && is_numeric($normalizedPrice)) ? (float)$normalizedPrice : 0.0;
    $downpayment = $priceNum > 0 ? round($priceNum * 0.5, 2) : 0.0;
    $balanceNum = isset($row['balance']) && is_numeric($row['balance']) ? (float)$row['balance'] : null;
    if ($status === 'PARTIALLY PAID' && ($balanceNum === null || $balanceNum <= 0) && $priceNum > 0) {
        // Fallback for legacy records: surface half of price as balance even if DB wasn't filled
        $balanceNum = round($priceNum * 0.5, 2);
    }
    $canPay = ($status === 'ACCEPTED' && $priceNum > 0);

// 5) Success response
json_response([
    'success'     => true,
    'status'      => $status,
    'status_key'  => $statusKey,
    'can_pay'     => $canPay,
    'booking_id'  => isset($row['id']) ? (int)$row['id'] : null,
    'booking_ref' => isset($row['id']) ? ('B-' . str_pad((string)$row['id'], 6, '0', STR_PAD_LEFT)) : null,
    'service'     => isset($row['service_name']) ? (string)$row['service_name'] : null,
    'type'        => isset($row['event_type']) ? (string)$row['event_type'] : '',
    'category'    => isset($row['booking_category']) ? (string)$row['booking_category'] : null,
    'date'        => isset($row['date']) ? (string)$row['date'] : null,
    'time'        => isset($row['time']) ? (string)$row['time'] : null,
    'price'       => isset($row['price']) ? (string)$row['price'] : null,
    'balance'     => $balanceNum,
    'downpayment' => $downpayment,
]);