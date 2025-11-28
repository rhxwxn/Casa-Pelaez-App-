<?php
// auth.php
// Helper functions to authenticate users via bearer token or user_token param

require_once __DIR__ . '/db.php';

if (!function_exists('json_response')) {
    function json_response(array $data, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

function get_auth_token(): ?string {
    // Prefer Authorization: Bearer <token>
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['Authorization'] ?? '';
    if (is_string($hdr) && stripos($hdr, 'Bearer ') === 0) {
        $tok = trim(substr($hdr, 7));
        if ($tok !== '') return $tok;
    }
    // Fallback to POST/GET param user_token
    $tok = isset($_POST['user_token']) ? trim((string)$_POST['user_token']) : '';
    if ($tok !== '') return $tok;
    $tok = isset($_GET['user_token']) ? trim((string)$_GET['user_token']) : '';
    if ($tok !== '') return $tok;
    return null;
}

function require_user(mysqli $conn): array {
    $token = get_auth_token();
    if (!$token) {
        json_response(['success' => false, 'error' => 'Unauthorized: missing token'], 401);
    }

    $stmt = $conn->prepare(
        'SELECT u.id, u.email, u.last_status_seen_at
         FROM user_tokens t
         JOIN users u ON u.id = t.user_id
         WHERE t.token = ? AND (t.expires_at IS NULL OR t.expires_at > NOW())
         LIMIT 1'
    );
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$row) {
        json_response(['success' => false, 'error' => 'Unauthorized: invalid token'], 401);
    }
    return $row; // [id, email, last_status_seen_at]
}