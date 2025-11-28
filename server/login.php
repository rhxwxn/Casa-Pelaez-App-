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
            json_response(['success' => false, 'message' => "Missing parameter: $n", 'error' => "Missing parameter: $n"], 400);
            exit;
        }
        $out[$n] = trim((string)$_POST[$n]);
    }
    return $out;
}

$params = require_post_params(['email', 'password']);
$email = strtolower($params['email']);
$password = $params['password'];

try {
    $stmt = $conn->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $res = $stmt->get_result();
    $user = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    if (!$user) {
        json_response(['success' => false, 'message' => 'Invalid credentials', 'error' => 'Invalid credentials'], 401);
        exit;
    }

    if (!password_verify($password, $user['password_hash'])) {
        json_response(['success' => false, 'message' => 'Invalid credentials', 'error' => 'Invalid credentials'], 401);
        exit;
    }

    // Generate a random token and store
    $token = bin2hex(random_bytes(32));
    $userId = (int)$user['id'];
    $stmt = $conn->prepare('INSERT INTO user_tokens (user_id, token, created_at) VALUES (?, ?, NOW())');
    $stmt->bind_param('is', $userId, $token);
    $stmt->execute();
    $stmt->close();

    // Optionally fetch name/phone fields if the columns exist
    $schemaRes = $conn->query('SELECT DATABASE()');
    $schemaRow = $schemaRes ? $schemaRes->fetch_row() : null;
    $schema = $schemaRow ? $conn->real_escape_string($schemaRow[0]) : '';
    $cols = [];
    if ($schema !== '') {
        $resCols = $conn->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '$schema' AND TABLE_NAME = 'users'");
        if ($resCols) {
            while ($row = $resCols->fetch_assoc()) { $cols[$row['COLUMN_NAME']] = true; }
        }
    }

    $selectCols = ['id', 'email'];
    if (isset($cols['first_name'])) $selectCols[] = 'first_name';
    if (isset($cols['last_name'])) $selectCols[] = 'last_name';
    if (isset($cols['phone'])) $selectCols[] = 'phone';

    $firstName = '';
    $lastName = '';
    $phone = '';
    $emailOut = $email;
    // Fetch only if we can select safely
    if (!empty($selectCols)) {
        $sql = 'SELECT ' . implode(', ', $selectCols) . ' FROM users WHERE id = ? LIMIT 1';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res2 = $stmt->get_result();
        $row2 = $res2 ? $res2->fetch_assoc() : null;
        $stmt->close();
        if ($row2) {
            if (isset($row2['email'])) $emailOut = (string)$row2['email'];
            if (isset($row2['first_name'])) $firstName = (string)$row2['first_name'];
            if (isset($row2['last_name'])) $lastName = (string)$row2['last_name'];
            if (isset($row2['phone'])) $phone = (string)$row2['phone'];
        }
    }

    json_response([
        'success' => true,
        'message' => 'Login successful',
        'user_id' => $userId,
        'token' => $token,
        // Backward compatibility for clients expecting `user_token`
        'user_token' => $token,
        'user' => [
            'id' => $userId,
            'email' => $emailOut,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
        ],
    ]);
} catch (Throwable $e) {
    json_response(['success' => false, 'message' => 'Server error', 'error' => $e->getMessage()], 500);
}