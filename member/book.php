<?php
/*
 * BƯỚC 12 — AJAX 2. POST {sessionId}. Kiểm tra ĐÚNG THỨ TỰ, sai thì trả ngay:
 *   1. require_login() + role member                         -> 401/403
 *   2. buổi tồn tại, scheduled, starts_at > NOW()            -> 404/409
 *   3. có membership active, start_date <= ngày buổi <= end_date -> 403
 *   4. plan.can_book_classes = TRUE                          -> 403 "Gói không gồm lớp nhóm"
 *   5. chưa có booking status booked cho buổi này            -> 409
 *   6. COUNT(booking booked) < capacity                      -> 409 "Lớp đã đủ chỗ"
 *   7. từng hủy -> UPDATE về booked; chưa có -> INSERT      -> 201
 * Nâng cao (nếu còn giờ): beginTransaction + SELECT ... FOR UPDATE cho bước 6-7
 * Test bằng: an (được), chi (hết hạn), em (Gold), dung (không gói), buổi 32 (đã đủ chỗ)
 */

require __DIR__ . "/../includes/helpers.php";
require_member();
require_method("POST");

$data = read_json();
$sessionId = positive_id($data["sessionId"] ?? null, "sessionId");
$userId = $_SESSION["user_id"];

try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        "SELECT session_id, status, capacity, DATE(starts_at) AS sessionDate,
                starts_at > NOW() AS isFuture
         FROM class_sessions WHERE session_id = ? FOR UPDATE"
    );
    $statement->execute([$sessionId]);
    $session = $statement->fetch();

    if (!$session) {
        transaction_error($pdo, "Session not found.", 404);
    }

    if ($session["status"] !== "scheduled" || !(bool) $session["isFuture"]) {
        transaction_error($pdo, "This session cannot be booked.", 409);
    }

    $statement = $pdo->prepare(
        "SELECT m.membership_id, p.can_book_classes
         FROM memberships m
         JOIN membership_plans p ON p.plan_id = m.plan_id
         WHERE m.user_id = ? AND m.status = 'active'
           AND m.start_date <= ? AND m.end_date >= ?
         ORDER BY p.can_book_classes DESC, m.end_date DESC
         LIMIT 1 FOR UPDATE"
    );
    $statement->execute([$userId, $session["sessionDate"], $session["sessionDate"]]);
    $membership = $statement->fetch();

    if (!$membership) {
        transaction_error($pdo, "An active membership valid on the session date is required.", 403);
    }

    if (!(bool) $membership["can_book_classes"]) {
        transaction_error($pdo, "Your membership does not include group classes.", 403);
    }

    $statement = $pdo->prepare(
        "SELECT booking_id, status FROM bookings
         WHERE user_id = ? AND session_id = ? FOR UPDATE"
    );
    $statement->execute([$userId, $sessionId]);
    $booking = $statement->fetch();

    if ($booking && $booking["status"] === "booked") {
        transaction_error($pdo, "You have already booked this session.", 409);
    }

    $statement = $pdo->prepare(
        "SELECT COUNT(*) FROM bookings WHERE session_id = ? AND status = 'booked'"
    );
    $statement->execute([$sessionId]);
    $bookedCount = (int) $statement->fetchColumn();

    if ($bookedCount >= (int) $session["capacity"]) {
        transaction_error($pdo, "This class is fully booked.", 409);
    }

    if ($booking) {
        $statement = $pdo->prepare(
            "UPDATE bookings SET status = 'booked', booked_at = NOW(), cancelled_at = NULL
             WHERE booking_id = ?"
        );
        $statement->execute([$booking["booking_id"]]);
        $bookingId = (int) $booking["booking_id"];
    } else {
        $statement = $pdo->prepare(
            "INSERT INTO bookings (user_id, session_id, status) VALUES (?, ?, 'booked')"
        );
        $statement->execute([$userId, $sessionId]);
        $bookingId = (int) $pdo->lastInsertId();
    }

    $pdo->commit();
    json_response(["message" => "Class booked successfully.", "bookingId" => $bookingId], 201);
} catch (PDOException $exception) {
    if (($exception->errorInfo[1] ?? 0) === 1062) {
        transaction_error($pdo, "You have already booked this session.", 409);
    }

    transaction_error($pdo, "Unable to book this session. Please try again later.", 500);
}
