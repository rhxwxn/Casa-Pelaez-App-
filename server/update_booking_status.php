<?php
// MySQLi version aligned to db.php (no config.php)
require_once __DIR__ . '/db.php';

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

// Expects POST: status, and either booking_id OR service/date/time (+ optional type)
$statusParam = require_post_params(['status']);
$status = strtoupper(trim($statusParam['status']));
$bookingId = isset($_POST['booking_id']) ? trim((string)$_POST['booking_id']) : '';
$service = isset($_POST['service']) ? trim((string)$_POST['service']) : '';
$date = isset($_POST['date']) ? trim((string)$_POST['date']) : '';
$time = isset($_POST['time']) ? trim((string)$_POST['time']) : '';
$type = isset($_POST['type']) ? trim((string)$_POST['type']) : '';

// Allowed statuses (uppercase only, no other statuses)
// ACCEPTED: enables Pay button
// OVER THE COUNTER PAYMENT: user chose OTC and marked done
// PENDING PAYMENT: user uploaded online proof, awaiting confirmation (downpayment)
// PARTIALLY PAID: downpayment confirmed; balance becomes 50% of price
// FULLY PAID: all dues settled; balance becomes 0
$allowed = [
    'PENDING',
    'ACCEPTED',
    'OVER THE COUNTER PAYMENT',
    'PENDING PAYMENT',
    'PARTIALLY PAID',
    'FULLY PAID'
];
if (!in_array($status, $allowed, true)) {
    json_response(['success' => false, 'error' => 'Invalid status'], 400);
    exit;
}

try {
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception('Database connection error');
    }

    // Resolve booking_id
    $id = null;
    if ($bookingId !== '') {
        if (!ctype_digit($bookingId)) {
            json_response(['success' => false, 'error' => 'Invalid booking_id'], 400);
            exit;
        }
        $id = (int)$bookingId;
    } else {
        // Validate composite keys
        if ($service === '' || $date === '' || $time === '') {
            json_response(['success' => false, 'error' => 'Missing service/date/time'], 400);
            exit;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            json_response(['success' => false, 'error' => 'Invalid date format'], 422);
            exit;
        }

        // Find latest matching booking
        if ($type !== '') {
            $stmt = $conn->prepare('SELECT id FROM bookings WHERE service_name = ? AND event_type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
            $stmt->bind_param('ssss', $service, $type, $date, $time);
        } else {
            $stmt = $conn->prepare('SELECT id FROM bookings WHERE service_name = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
            $stmt->bind_param('sss', $service, $date, $time);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$row) {
            // Legacy fallback using old column names
            if ($type !== '') {
                $stmt = $conn->prepare('SELECT id FROM bookings WHERE service = ? AND type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
                $stmt->bind_param('ssss', $service, $type, $date, $time);
            } else {
                $stmt = $conn->prepare('SELECT id FROM bookings WHERE service = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
                $stmt->bind_param('sss', $service, $date, $time);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            if (!$row) {
                json_response(['success' => false, 'error' => 'Booking not found'], 404);
                exit;
            }
        }
        $id = (int)$row['id'];
    }

    // Fetch current price/balance for potential adjustments
    $stmt = $conn->prepare('SELECT price, balance FROM bookings WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    // Robust price parsing: allow values like "₱2000" or "2,000.00"
    $rawPrice = isset($row['price']) ? (string)$row['price'] : '';
    $normalizedPrice = preg_replace('/[^0-9.]/', '', $rawPrice);
    $currentPrice = ($normalizedPrice !== '' && is_numeric($normalizedPrice)) ? (float)$normalizedPrice : null;
    $currentBalance = (isset($row['balance']) && is_numeric($row['balance'])) ? (float)$row['balance'] : null;

    // Update status and timestamps, applying price rules
    if ($status === 'FULLY PAID') {
        // All dues settled; set balance to 0
        $stmt = $conn->prepare('UPDATE bookings SET status = ?, balance = 0, paid_at = NOW(), updated_at = NOW() WHERE id = ?');
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
        $stmt->close();
    } elseif ($status === 'PARTIALLY PAID') {
        // Downpayment confirmed; balance becomes 50% of original price
        $newBalance = ($currentPrice !== null) ? round($currentPrice * 0.5, 2) : null;
        if ($newBalance !== null) {
            $stmt = $conn->prepare('UPDATE bookings SET status = ?, balance = ?, payment_confirmed_at = IFNULL(payment_confirmed_at, NOW()), updated_at = NOW() WHERE id = ?');
            $stmt->bind_param('sdi', $status, $newBalance, $id);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $conn->prepare('UPDATE bookings SET status = ?, updated_at = NOW() WHERE id = ?');
            $stmt->bind_param('si', $status, $id);
            $stmt->execute();
            $stmt->close();
        }
    } else {
        // Other allowed statuses: PENDING, ACCEPTED, OVER THE COUNTER PAYMENT, PENDING PAYMENT
        $stmt = $conn->prepare('UPDATE bookings SET status = ?, updated_at = NOW() WHERE id = ?');
        $stmt->bind_param('si', $status, $id);
        $stmt->execute();
        $stmt->close();
    }

    json_response(['success' => true, 'booking_id' => $id, 'status' => $status]);
} catch (Throwable $e) {
    json_response(['success' => false, 'error' => 'Server error', 'message' => $e->getMessage()], 500);
}