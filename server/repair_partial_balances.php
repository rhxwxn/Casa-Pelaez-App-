<?php
// Repairs bookings where status is PARTIALLY PAID but balance is 0/null by setting balance = 50% of price.
// Scope: authenticated user's bookings (via Authorization: Bearer <token> or user_token).
// Optional GET/POST param: booking_id to repair a specific booking only.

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
    $bookingIdRaw = isset($_REQUEST['booking_id']) ? trim((string)$_REQUEST['booking_id']) : '';
    $bookingId = (ctype_digit($bookingIdRaw) ? (int)$bookingIdRaw : null);

    if ($bookingId !== null) {
        // Repair a single booking if owned by the user and eligible
        $stmt = $conn->prepare('SELECT id, price, balance FROM bookings WHERE id = ? AND user_id = ? AND status = "PARTIALLY PAID" LIMIT 1');
        $stmt->bind_param('ii', $bookingId, $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$row) {
            json_response(['success' => false, 'error' => 'Booking not found or not eligible'], 404);
        }
        $rawPrice = isset($row['price']) ? (string)$row['price'] : '';
        $normalizedPrice = preg_replace('/[^0-9.]/', '', $rawPrice);
        $priceNum = ($normalizedPrice !== '' && is_numeric($normalizedPrice)) ? (float)$normalizedPrice : 0.0;
        if ($priceNum <= 0.0) {
            json_response(['success' => false, 'error' => 'Price missing or invalid; cannot compute balance'], 422);
        }
        $newBal = round($priceNum * 0.5, 2);
        $stmt = $conn->prepare('UPDATE bookings SET balance = ?, payment_confirmed_at = IFNULL(payment_confirmed_at, NOW()), updated_at = NOW() WHERE id = ?');
        $stmt->bind_param('di', $newBal, $bookingId);
        $stmt->execute();
        $stmt->close();
        json_response(['success' => true, 'updated_count' => 1, 'booking_id' => $bookingId, 'balance' => $newBal]);
    }

    // Bulk repair for the authenticated user's eligible bookings
    $stmt = $conn->prepare('SELECT id, price, balance FROM bookings WHERE user_id = ? AND status = "PARTIALLY PAID"');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();
    $updated = 0;
    $repairs = [];
    while ($row = $res->fetch_assoc()) {
        $bal = isset($row['balance']) && is_numeric($row['balance']) ? (float)$row['balance'] : 0.0;
        if ($bal > 0.0) { continue; } // already set
        $rawPrice = isset($row['price']) ? (string)$row['price'] : '';
        $normalizedPrice = preg_replace('/[^0-9.]/', '', $rawPrice);
        $priceNum = ($normalizedPrice !== '' && is_numeric($normalizedPrice)) ? (float)$normalizedPrice : 0.0;
        if ($priceNum <= 0.0) { continue; }
        $newBal = round($priceNum * 0.5, 2);
        $id = (int)$row['id'];
        $upd = $conn->prepare('UPDATE bookings SET balance = ?, payment_confirmed_at = IFNULL(payment_confirmed_at, NOW()), updated_at = NOW() WHERE id = ?');
        $upd->bind_param('di', $newBal, $id);
        $upd->execute();
        $upd->close();
        $updated++;
        $repairs[] = ['booking_id' => $id, 'balance' => $newBal];
    }
    $stmt->close();

    json_response(['success' => true, 'updated_count' => $updated, 'repairs' => $repairs]);
} catch (Throwable $e) {
    json_response(['success' => false, 'error' => 'Server error', 'message' => $e->getMessage()], 500);
}