<?php
// Admin-only status updater (MySQLi)
// Supports: pending, accepted, rejected, pending_payment, over_the_counter_payment, partially_paid, fully_paid

session_start();
require_once __DIR__ . '/db.php'; // use $conn (MySQLi) consistent with the app

// Only allow logged-in admins
if (!isset($_SESSION['admin_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Helper: send JSON or set session message then redirect
function respond_and_exit(bool $ok, string $msg, bool $jsonMode): void {
    if ($jsonMode) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $ok, 'message' => $msg]);
        exit;
    }
    $_SESSION['message'] = $msg;
    header('Location: bookings_overview.php');
    exit;
}

// Ensure REJECTED is allowed in ENUM(status)
function ensure_rejected_in_enum(mysqli $conn): void {
    $res = $conn->query("SHOW COLUMNS FROM bookings LIKE 'status'");
    if ($res) {
        $row = $res->fetch_assoc();
        if ($row && isset($row['Type'])) {
            $type = (string)$row['Type']; // e.g., enum('PENDING','ACCEPTED',...)
            if (stripos($type, "'REJECTED'") === false) {
                // Attempt to add REJECTED to the enum definition
                $alter = "ALTER TABLE bookings MODIFY status ENUM('PENDING','ACCEPTED','OVER THE COUNTER PAYMENT','PENDING PAYMENT','PARTIALLY PAID','FULLY PAID','REJECTED') NOT NULL DEFAULT 'PENDING'";
                @$conn->query($alter);
            }
        }
    }
}

// Accept id+status via GET or POST
$idRaw = isset($_GET['id']) ? $_GET['id'] : (isset($_POST['id']) ? $_POST['id'] : null);
$statusRaw = isset($_GET['status']) ? $_GET['status'] : (isset($_POST['status']) ? $_POST['status'] : null);
$jsonMode = isset($_POST['ajax']) || (isset($_SERVER['HTTP_ACCEPT']) && stripos((string)$_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if ($idRaw === null || $statusRaw === null) {
    respond_and_exit(false, '❌ Missing parameters.', $jsonMode);
}

if (!ctype_digit((string)$idRaw)) {
    respond_and_exit(false, '❌ Invalid booking ID.', $jsonMode);
}
$id = (int)$idRaw;

// Allowed status keywords (lowercase incoming)
$allowed = [
    'pending',
    'accepted',
    'rejected',
    'pending_payment',
    'over_the_counter_payment',
    'partially_paid',
    'fully_paid',
];
$key = strtolower(trim((string)$statusRaw));
if (!in_array($key, $allowed, true)) {
    respond_and_exit(false, '❌ Invalid status value.', $jsonMode);
}

// Map to canonical DB values
$map = [
    'pending' => 'PENDING',
    'accepted' => 'ACCEPTED',
    'rejected' => 'REJECTED',
    'pending_payment' => 'PENDING PAYMENT',
    'over_the_counter_payment' => 'OVER THE COUNTER PAYMENT',
    'partially_paid' => 'PARTIALLY PAID',
    'fully_paid' => 'FULLY PAID',
];
$status = $map[$key];

// Attempt to ensure REJECTED is allowed in enum before update
ensure_rejected_in_enum($conn);

// Build update with appropriate timestamp columns
$set = "status = ?, updated_at = NOW()";
if ($status === 'FULLY PAID') {
    $set .= ", paid_at = NOW()";
} elseif ($status === 'PARTIALLY PAID') {
    $set .= ", payment_confirmed_at = NOW()";
}

$stmt = $conn->prepare("UPDATE bookings SET $set WHERE id = ?");
if (!$stmt) {
    respond_and_exit(false, '❌ Server error: prepare failed.', $jsonMode);
}
$stmt->bind_param('si', $status, $id);
$ok = $stmt->execute();
$stmt->close();

if ($ok) {
    respond_and_exit(true, 'Booking status updated successfully.', $jsonMode);
} else {
    // Surface DB error (e.g., ENUM constraint) in JSON mode; otherwise generic
    $msg = isset($conn) && $conn->error ? ('❌ Failed: ' . $conn->error) : '❌ Failed to update booking status.';
    respond_and_exit(false, $msg, $jsonMode);
}