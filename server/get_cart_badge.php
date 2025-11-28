<?php
// Returns the count of bookings with status changes since the user's last seen
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $user = require_user($conn);
    $userId = (int)$user['id'];
    $lastSeen = $user['last_status_seen_at'];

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

    json_response(['success' => true, 'badge_count' => (int)$row['cnt']]);
} catch (Throwable $e) {
    json_response(['success' => false, 'error' => 'Server error', 'message' => $e->getMessage()], 500);
}