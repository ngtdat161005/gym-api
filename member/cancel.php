<?php
/*
 * BƯỚC 13 — POST {sessionId}
 *   - Chỉ booking của chính mình: WHERE user_id = $_SESSION["user_id"]
 *   - Còn ít nhất CANCEL_HOURS tiếng trước starts_at, nếu không -> 409
 *   - UPDATE status = cancelled, cancelled_at = NOW()
 */

require __DIR__ . "/../includes/helpers.php";
require_member();
require_method("POST");

$data = read_json();
$sessionId = positive_id($data["sessionId"] ?? null, "sessionId");

try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        "SELECT session_id, status, TIMESTAMPDIFF(SECOND, NOW(), starts_at) AS secondsUntilStart
         FROM class_sessions WHERE session_id = ? FOR UPDATE"
    );
    $statement->execute([$sessionId]);
    $session = $statement->fetch();

    if (!$session) {
        transaction_error($pdo, "Session not found.", 404);
    }

    $statement = $pdo->prepare(
        "SELECT booking_id, status FROM bookings
         WHERE user_id = ? AND session_id = ? FOR UPDATE"
    );
    $statement->execute([$_SESSION["user_id"], $sessionId]);
    $booking = $statement->fetch();

    if (!$booking) {
        transaction_error($pdo, "Booking not found.", 404);
    }

    if ($booking["status"] !== "booked") {
        transaction_error($pdo, "This booking is already cancelled.", 409);
    }

    if ($session["status"] === "cancelled") {
        transaction_error($pdo, "This session has been cancelled by the gym.", 409);
    }

    if ((int) $session["secondsUntilStart"] < CANCEL_HOURS * 3600) {
        transaction_error($pdo, "Cancel at least " . CANCEL_HOURS . " hours before the session starts.", 409);
    }

    $statement = $pdo->prepare(
        "UPDATE bookings SET status = 'cancelled', cancelled_at = NOW()
         WHERE booking_id = ? AND user_id = ?"
    );
    $statement->execute([$booking["booking_id"], $_SESSION["user_id"]]);

    $pdo->commit();
    json_response(["message" => "Booking cancelled successfully."]);
} catch (PDOException $exception) {
    transaction_error($pdo, "Unable to cancel this booking. Please try again later.", 500);
}
