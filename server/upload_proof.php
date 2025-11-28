<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function json_response($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Accept either booking_id OR composite identifiers (service/date/time [+ optional type]).
// Accept proof via either image_base64 OR multipart file 'proof'.
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_response(['success' => false, 'error' => 'Method not allowed'], 405);
    }

    // Authenticate and enforce ownership
    $user = require_user($conn);
    $userId = (int)$user['id'];

    // Identify booking
    $bookingIdRaw = isset($_POST['booking_id']) ? trim((string)$_POST['booking_id']) : '';
    $service = isset($_POST['service']) ? trim((string)$_POST['service']) : '';
    $type    = isset($_POST['type']) ? trim((string)$_POST['type']) : '';
    $date    = isset($_POST['date']) ? trim((string)$_POST['date']) : '';
    $time    = isset($_POST['time']) ? trim((string)$_POST['time']) : '';

    $booking = null;
    if ($bookingIdRaw !== '') {
        if (!ctype_digit($bookingIdRaw)) {
            json_response(['success' => false, 'error' => 'Invalid booking_id'], 400);
        }
        $bookingId = (int)$bookingIdRaw;
        $stmt = $conn->prepare('SELECT id, user_id, status FROM bookings WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $res = $stmt->get_result();
        $booking = $res ? $res->fetch_assoc() : null;
        $stmt->close();
    } else {
        // Require at least service/date/time when booking_id not provided
        if ($service === '' || $date === '' || $time === '') {
            json_response(['success' => false, 'error' => 'Missing booking identifier'], 400);
        }

        if ($type !== '') {
            $stmt = $conn->prepare(
                'SELECT id, user_id, status FROM bookings WHERE service_name = ? AND event_type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1'
            );
            $stmt->bind_param('ssss', $service, $type, $date, $time);
        } else {
            $stmt = $conn->prepare(
                'SELECT id, user_id, status FROM bookings WHERE service_name = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1'
            );
            $stmt->bind_param('sss', $service, $date, $time);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $booking = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        // Legacy fallback
        if (!$booking) {
            if ($type !== '') {
                $stmt = $conn->prepare(
                    'SELECT id, user_id, status FROM bookings WHERE service = ? AND type = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1'
                );
                $stmt->bind_param('ssss', $service, $type, $date, $time);
            } else {
                $stmt = $conn->prepare(
                    'SELECT id, user_id, status FROM bookings WHERE service = ? AND date = ? AND time = ? ORDER BY id DESC LIMIT 1'
                );
                $stmt->bind_param('sss', $service, $date, $time);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            $booking = $res ? $res->fetch_assoc() : null;
            $stmt->close();
        }
    }

    if (!$booking) {
        json_response(['success' => false, 'error' => 'Booking not found'], 404);
    }

    $bookingId = (int)$booking['id'];
    if ((int)$booking['user_id'] !== $userId) {
        json_response(['success' => false, 'error' => 'Forbidden: not your booking'], 403);
    }

    // Allow uploads when booking is ACCEPTED (initial payment) or PARTIALLY PAID (balance payment)
    $statusU = strtoupper(trim((string)$booking['status']));
    if (!in_array($statusU, ['ACCEPTED','PARTIALLY PAID'], true)) {
        json_response(['success' => false, 'error' => 'Invalid status for uploading proof'], 422);
    }

    // Handle proof input: prefer multipart file if provided; otherwise base64
    $filename = null;
    $dir = __DIR__ . '/uploads/proofs';
    if (!is_dir($dir)) {
        if (!mkdir($dir, 0775, true) && !is_dir($dir)) {
            json_response(['success' => false, 'error' => 'Failed to create upload directory'], 500);
        }
    }

    if (isset($_FILES['proof']) && is_array($_FILES['proof']) && $_FILES['proof']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['proof'];
        $origName = (string)$file['name'];
        $tmpPath = (string)$file['tmp_name'];
        $size = (int)$file['size'];
        if ($size <= 0) {
            json_response(['success' => false, 'error' => 'Empty file'], 400);
        }
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','pdf'];
        if (!in_array($ext, $allowed, true)) {
            json_response(['success' => false, 'error' => 'Invalid file type'], 415);
        }
        $filename = 'proof_' . $bookingId . '_' . time() . '.' . $ext;
        $destPath = $dir . '/' . $filename;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            json_response(['success' => false, 'error' => 'Failed to store file'], 500);
        }
    } else {
        $raw = isset($_POST['image_base64']) ? (string)$_POST['image_base64'] : '';
        if ($raw === '') {
            json_response(['success' => false, 'error' => 'No file or image_base64 provided'], 400);
        }
        if (strpos($raw, ',') !== false) {
            $raw = substr($raw, strpos($raw, ',') + 1);
        }
        $data = base64_decode($raw, true);
        if ($data === false) {
            json_response(['success' => false, 'error' => 'Invalid base64 data'], 400);
        }
        $filename = 'proof_' . $bookingId . '_' . time() . '.jpg';
        $path = $dir . '/' . $filename;
        if (file_put_contents($path, $data) === false) {
            json_response(['success' => false, 'error' => 'Failed to write file'], 500);
        }
    }

    // Record in payment_proofs if table exists
    try {
        $stmt = $conn->prepare('INSERT INTO payment_proofs (booking_id, file_name, created_at) VALUES (?, ?, NOW())');
        $stmt->bind_param('is', $bookingId, $filename);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $ignoreInsert) {
        // non-blocking
    }

    // Update booking: set proof_file and move to PENDING PAYMENT
    $updated = false;
    try {
        $conn->begin_transaction();
        $stmt = $conn->prepare('UPDATE bookings SET proof_file = ?, status = "PENDING PAYMENT", updated_at = NOW() WHERE id = ?');
        $stmt->bind_param('si', $filename, $bookingId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        $conn->commit();
        $updated = $affected > 0;
    } catch (Throwable $txe) {
        try { $conn->rollback(); } catch (Throwable $ignore) {}
    }
    if (!$updated) {
        $stmt = $conn->prepare('UPDATE bookings SET status = "PENDING PAYMENT", updated_at = NOW() WHERE id = ?');
        $stmt->bind_param('i', $bookingId);
        $stmt->execute();
        $stmt->close();
    }

    json_response([
        'success' => true,
        'booking_id' => $bookingId,
        'file' => $filename,
        'url' => '/uploads/proofs/' . $filename,
        'status' => 'PENDING PAYMENT',
    ]);
} catch (Throwable $e) {
    json_response([
        'success' => false,
        'error' => 'Server error',
        'message' => $e->getMessage(),
    ], 500);
}