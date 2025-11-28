<?php
// Marks the user's cart statuses as seen by updating last_status_seen_at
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

    $stmt = $conn->prepare('UPDATE users SET last_status_seen_at = NOW() WHERE id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->close();

    json_response(['success' => true, 'user_id' => $userId, 'last_status_seen_at' => date('Y-m-d H:i:s')]);
} catch (Throwable $e) {
    json_response(['success' => false, 'error' => 'Server error', 'message' => $e->getMessage()], 500);
}