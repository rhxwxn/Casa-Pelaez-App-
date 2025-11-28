<?php
// Returns the authenticated user's bookings (cart) and badge count of status changes
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$markSeen = isset($_REQUEST['mark_seen']) ? trim((string)$_REQUEST['mark_seen']) : '';

try {
    $user = require_user($conn);
    $userId = (int)$user['id'];
    $lastSeen = $user['last_status_seen_at'];

    // Fetch user's bookings
    $stmt = $conn->prepare(
        'SELECT id, service_name, event_type, booking_category, date, time, status, price, balance, created_at, updated_at
         FROM bookings
         WHERE user_id = ?
         ORDER BY created_at DESC'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $bookings = [];
    $badgeCount = 0;
    while ($row = $res->fetch_assoc()) {
        $changed = false;
        if (!empty($row['updated_at']) && !empty($lastSeen)) {
            $changed = (strtotime($row['updated_at']) > strtotime($lastSeen));
        }
        // Per-item flag remains for UI, but badgeCount will be computed via SQL below for consistency
        $bookings[] = [
            'booking_id' => (int)$row['id'],
            'booking_ref' => 'B-' . str_pad((string)$row['id'], 6, '0', STR_PAD_LEFT),
            'service'    => $row['service_name'],
            'type'       => $row['event_type'],
            'category'   => isset($row['booking_category']) ? $row['booking_category'] : null,
            'date'       => $row['date'],
            'time'       => $row['time'],
            'status'     => $row['status'],
            'price'      => isset($row['price']) ? (float)$row['price'] : null,
            'balance'    => isset($row['balance']) ? (float)$row['balance'] : null,
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'changed_since_last_seen' => $changed,
        ];
    }
    $stmt->close();

    // Compute badge count consistently with get_cart_badge.php
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS cnt
         FROM bookings
         WHERE user_id = ? AND updated_at IS NOT NULL AND updated_at > ?'
    );
    $stmt->bind_param('is', $userId, $lastSeen);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : ['cnt' => 0];
    $stmt->close();
    $badgeCount = (int)$row['cnt'];

    // Optionally mark seen
    if ($markSeen === '1') {
        $stmt = $conn->prepare('UPDATE users SET last_status_seen_at = NOW() WHERE id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
        $lastSeen = date('Y-m-d H:i:s');
        $badgeCount = 0; // Consider as seen now
    }

    json_response([
        'success' => true,
        'user_id' => $userId,
        'last_status_seen_at' => $lastSeen,
        'badge_count' => $badgeCount,
        'bookings' => $bookings,
    ]);
} catch (Throwable $e) {
    json_response(['success' => false, 'error' => 'Server error', 'message' => $e->getMessage()], 500);
}