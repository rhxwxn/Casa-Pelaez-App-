<?php
// get_booking_status_mysqli.php (updated)
// Returns booking status and details by booking_id OR by service/type/date/time.
// Uses MySQLi via db.php and maps legacy statuses to canonical values in the new flow.

header('Content-Type: application/json; charset=utf-8');
// Optional: allow your app origin
// header('Access-Control-Allow-Origin: https://casapelaezcebu.swuitapp.com');

function json_response(array $payload, int $code = 200): void {
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Status normalizer with legacy mapping
function normalize_status($raw): string {
    $s = strtolower(trim((string)$raw));
    if ($s === 'rejected') return 'cancelled';
    if ($s === 'paid') return 'fully_paid';          // legacy alias
    if ($s === 'confirm_payment') return 'partially_paid'; // legacy alias
    // keep 'accepted' to enable Pay button in the new flow
    if ($s === '') return 'pending';
    return $s;
}

require_once __DIR__ . '/../db.php'; // expects $conn (MySQLi)

if (!isset($conn) || !$conn) {
    json_response(['success' => false, 'message' => 'Database connection not initialized'], 500);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$req        = $_REQUEST;
$booking_id = isset($req['booking_id']) ? trim((string)$req['booking_id']) : '';
$service    = isset($req['service']) ? trim((string)$req['service']) : '';
$type       = isset($req['type']) ? trim((string)$req['type']) : '';
$categoryRaw= isset($req['category']) ? (string)$req['category'] : (isset($req['booking_category']) ? (string)$req['booking_category'] : '');
$category   = strtoupper(trim($categoryRaw));
$allowedCat = ['EVENT','ROOM','PHOTOSHOOT'];
if (!in_array($category, $allowedCat, true)) { $category = ''; }
$date       = isset($req['date']) ? trim((string)$req['date']) : '';
$time       = isset($req['time']) ? trim((string)$req['time']) : '';

try {
    // 1) Lookup by booking_id
    if ($booking_id !== '') {
        $idInt = (int)$booking_id;
        // Try new columns
        try {
            $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, price, status, updated_at FROM bookings WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $idInt);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if ($row) {
                $status = normalize_status($row['status'] ?? 'pending');
                json_response([
                    'success'    => true,
                    'status'     => $status,
                    'booking_id' => (int)$row['id'],
                    'service'    => $row['service_name'] ?? null,
                    'type'       => $row['event_type'] ?? '',
                    'category'   => $row['booking_category'] ?? null,
                    'date'       => $row['date'] ?? null,
                    'time'       => $row['time'] ?? null,
                    'price'      => isset($row['price']) ? (float)$row['price'] : null,
                    'updated_at' => $row['updated_at'] ?? null,
                ]);
            }
        } catch (Throwable $e) {
            // Fall back to legacy columns
        }

        // Legacy fallback
        $stmt = $conn->prepare('SELECT id, service AS service_name, type AS event_type, date, time, price, status FROM bookings WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $idInt);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if ($row) {
            $status = normalize_status($row['status'] ?? 'pending');
            json_response([
                'success'    => true,
                'status'     => $status,
                'booking_id' => (int)$row['id'],
                'service'    => $row['service_name'] ?? null,
                'type'       => $row['event_type'] ?? '',
                'date'       => $row['date'] ?? null,
                'time'       => $row['time'] ?? null,
                'price'      => isset($row['price']) ? (float)$row['price'] : null,
            ]);
        }

        json_response(['success' => false, 'message' => 'Booking not found'], 404);
    }

    // 2) Composite keys: require service, date, time (type optional)
    if ($service === '' || $date === '' || $time === '') {
        json_response(['success' => false, 'message' => 'Missing parameters: provide booking_id OR service, date, time'], 400);
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        json_response(['success' => false, 'message' => 'Invalid date format, expected YYYY-MM-DD'], 422);
    }

    if ($type !== '') {
        // Try new columns with event_type
        try {
            if ($category !== '') {
                $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, price, status, updated_at FROM bookings WHERE service_name = ? AND event_type = ? AND booking_category = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
                $stmt->bind_param('sssss', $service, $type, $category, $date, $time);
            } else {
                $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, price, status, updated_at FROM bookings WHERE service_name = ? AND event_type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
                $stmt->bind_param('ssss', $service, $type, $date, $time);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if ($row) {
                $status = normalize_status($row['status'] ?? 'pending');
                json_response([
                    'success'    => true,
                    'status'     => $status,
                    'booking_id' => (int)$row['id'],
                    'service'    => $row['service_name'] ?? null,
                    'type'       => $row['event_type'] ?? '',
                    'category'   => $row['booking_category'] ?? null,
                    'date'       => $row['date'] ?? null,
                    'time'       => $row['time'] ?? null,
                    'price'      => isset($row['price']) ? (float)$row['price'] : null,
                    'updated_at' => $row['updated_at'] ?? null,
                ]);
            }
        } catch (Throwable $e) {
            // Fall through to legacy columns
        }

        // Legacy fallback with type
        $stmt = $conn->prepare('SELECT id, service AS service_name, type AS event_type, date, time, price, status FROM bookings WHERE service = ? AND type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
        $stmt->bind_param('ssss', $service, $type, $date, $time);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if ($row) {
            $status = normalize_status($row['status'] ?? 'pending');
            json_response([
                'success'    => true,
                'status'     => $status,
                'booking_id' => (int)$row['id'],
                'service'    => $row['service_name'] ?? null,
                'type'       => $row['event_type'] ?? '',
                'date'       => $row['date'] ?? null,
                'time'       => $row['time'] ?? null,
                'price'      => isset($row['price']) ? (float)$row['price'] : null,
            ]);
        }
    } else {
        // No type provided: try new columns without event_type constraint
        try {
            if ($category !== '') {
                $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, price, status, updated_at FROM bookings WHERE service_name = ? AND booking_category = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
                $stmt->bind_param('ssss', $service, $category, $date, $time);
            } else {
                $stmt = $conn->prepare('SELECT id, service_name, event_type, booking_category, date, time, price, status, updated_at FROM bookings WHERE service_name = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
                $stmt->bind_param('sss', $service, $date, $time);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if ($row) {
                $status = normalize_status($row['status'] ?? 'pending');
                json_response([
                    'success'    => true,
                    'status'     => $status,
                    'booking_id' => (int)$row['id'],
                    'service'    => $row['service_name'] ?? null,
                    'type'       => $row['event_type'] ?? '',
                    'category'   => $row['booking_category'] ?? null,
                    'date'       => $row['date'] ?? null,
                    'time'       => $row['time'] ?? null,
                    'price'      => isset($row['price']) ? (float)$row['price'] : null,
                    'updated_at' => $row['updated_at'] ?? null,
                ]);
            }
        } catch (Throwable $e) {
            // Fall through to legacy columns
        }

        // Legacy fallback without type
        $stmt = $conn->prepare('SELECT id, service AS service_name, type AS event_type, date, time, price, status FROM bookings WHERE service = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1');
        $stmt->bind_param('sss', $service, $date, $time);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if ($row) {
            $status = normalize_status($row['status'] ?? 'pending');
            json_response([
                'success'    => true,
                'status'     => $status,
                'booking_id' => (int)$row['id'],
                'service'    => $row['service_name'] ?? null,
                'type'       => $row['event_type'] ?? '',
                'date'       => $row['date'] ?? null,
                'time'       => $row['time'] ?? null,
                'price'      => isset($row['price']) ? (float)$row['price'] : null,
            ]);
        }
    }

    // Not found
    json_response(['success' => false, 'message' => 'Booking not found'], 404);
} catch (Throwable $e) {
    json_response(['success' => false, 'message' => 'Server error', 'error' => $e->getMessage()], 500);
}
?>