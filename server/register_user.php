<?php
require_once __DIR__ . '/db.php';

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function require_post_params(array $names): array {
    $out = [];
    foreach ($names as $n) {
        if (!isset($_POST[$n]) || trim((string)$_POST[$n]) === '') {
            json_response(['success' => false, 'status' => 'error', 'message' => "Missing parameter: $n"], 400);
            exit;
        }
        $out[$n] = trim((string)$_POST[$n]);
    }
    return $out;
}

// Required
$params = require_post_params(['email', 'password']);
$email = strtolower($params['email']);
$password = $params['password'];

// Optional (Android client sends these)
$lastName = isset($_POST['last_name']) ? trim((string)$_POST['last_name']) : null;
$firstName = isset($_POST['first_name']) ? trim((string)$_POST['first_name']) : null;
$phone = isset($_POST['phone']) ? trim((string)$_POST['phone']) : null;

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['success' => false, 'status' => 'error', 'message' => 'Invalid email'], 422);
    exit;
}
if (strlen($password) < 6) {
    json_response(['success' => false, 'status' => 'error', 'message' => 'Password too short (min 6)'], 422);
    exit;
}

try {
    // Check duplicate
    $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if ($exists) {
        json_response(['success' => false, 'status' => 'error', 'message' => 'Email already registered'], 409);
        exit;
    }

    // Compute hash
    $hash = password_hash($password, PASSWORD_DEFAULT);

    // Discover optional columns to support legacy schema gracefully
    $schema = $conn->real_escape_string($conn->query('SELECT DATABASE()')->fetch_row()[0]);
    $cols = [];
    $resCols = $conn->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$schema' AND TABLE_NAME = 'users'");
    while ($row = $resCols->fetch_assoc()) { $cols[$row['COLUMN_NAME']] = true; }

    // Build dynamic insert
    $fields = ['email', 'password_hash', 'created_at', 'last_status_seen_at'];
    $placeholders = '?, ?, NOW(), NOW()';
    $types = 'ss';
    $values = [$email, $hash];

    if ($lastName !== null && isset($cols['last_name'])) {
        $fields[] = 'last_name'; $placeholders .= ', ?'; $types .= 's'; $values[] = $lastName;
    }
    if ($firstName !== null && isset($cols['first_name'])) {
        $fields[] = 'first_name'; $placeholders .= ', ?'; $types .= 's'; $values[] = $firstName;
    }
    if ($phone !== null && isset($cols['phone'])) {
        $fields[] = 'phone'; $placeholders .= ', ?'; $types .= 's'; $values[] = $phone;
    }
    // If a legacy `password` column exists and is NOT NULL, populate it with the hash too
    if (isset($cols['password'])) {
        $fields[] = 'password'; $placeholders .= ', ?'; $types .= 's'; $values[] = $hash;
    }

    $sql = 'INSERT INTO users (' . implode(', ', $fields) . ') VALUES (' . $placeholders . ')';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    // Issue a fresh auth token so the client can immediately act as this new user
    $token = bin2hex(random_bytes(32));
    $stmt = $conn->prepare('INSERT INTO user_tokens (user_id, token, created_at) VALUES (?, ?, NOW())');
    $stmt->bind_param('is', $userId, $token);
    $stmt->execute();
    $stmt->close();

    // Respond with user_id and token (backward compatible: keep status/message fields)
    json_response([
        'success' => true,
        'status' => 'success',
        'message' => 'Registered successfully',
        'user_id' => $userId,
        'token' => $token,
        // Backward compatibility for clients expecting `user_token`
        'user_token' => $token,
    ]);
} catch (Throwable $e) {
    json_response(['success' => false, 'status' => 'error', 'message' => 'Server error', 'error' => $e->getMessage()], 500);
}