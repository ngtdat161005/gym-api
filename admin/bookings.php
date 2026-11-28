<?php
/*
 * BƯỚC 15 — require_admin(). GET ?sessionId=&status= -> danh sách booking
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();
require_method("GET");

$sessionId = null;
$status = text_field($_GET, "status", 20, false);

if (isset($_GET["sessionId"]) && $_GET["sessionId"] !== "") {
    $sessionId = positive_id($_GET["sessionId"], "sessionId");
}

if ($status !== null && !in_array($status, ["booked", "cancelled"], true)) {
    json_response(["message" => "status must be booked or cancelled."], 400);
}

try {
    $sql = "SELECT b.booking_id AS id, b.user_id AS userId, u.full_name AS memberName,
                   u.email, b.session_id AS sessionId, b.status,
                   b.booked_at AS bookedAt, b.cancelled_at AS cancelledAt, s.facility,
                   c.name AS className, t.full_name AS trainerName,
                   DATE_FORMAT(s.starts_at, '%Y-%m-%d') AS date,
                   DATE_FORMAT(s.starts_at, '%H:%i') AS startTime,
                   DATE_FORMAT(s.ends_at, '%H:%i') AS endTime, s.status AS sessionStatus
            FROM bookings b
            JOIN users u ON u.user_id = b.user_id
            JOIN class_sessions s ON s.session_id = b.session_id
            JOIN fitness_classes c ON c.class_id = s.class_id
            JOIN trainers t ON t.trainer_id = s.trainer_id
            WHERE 1 = 1";
    $parameters = [];

    if ($sessionId !== null) {
        $sql .= " AND b.session_id = ?";
        $parameters[] = $sessionId;
    }

    if ($status !== null) {
        $sql .= " AND b.status = ?";
        $parameters[] = $status;
    }

    $sql .= " ORDER BY s.starts_at DESC, b.booked_at DESC";
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $bookings = $statement->fetchAll();

    foreach ($bookings as &$booking) {
        $booking["id"] = (int) $booking["id"];
        $booking["userId"] = (int) $booking["userId"];
        $booking["sessionId"] = (int) $booking["sessionId"];
        $booking["sessionCancelled"] = $booking["sessionStatus"] === "cancelled";
    }
    unset($booking);

    json_response($bookings);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load bookings."], 500);
}
