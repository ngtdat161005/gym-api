<?php
/*
 * BƯỚC 13 — GET -> các booking của mình + tên lớp, HLV, ngày giờ
 *   Có cờ sessionCancelled khi phòng tập hủy buổi; tách sắp tới / đã qua
 */

require __DIR__ . "/../includes/helpers.php";
require_member();
require_method("GET");

try {
    $statement = $pdo->prepare(
        "SELECT b.booking_id AS id, b.session_id AS sessionId, b.status,
                b.booked_at AS bookedAt, b.cancelled_at AS cancelledAt, s.facility,
                c.class_id AS classId, c.name AS className, category.name AS category,
                t.trainer_id AS trainerId, t.full_name AS trainerName,
                DATE_FORMAT(s.starts_at, '%Y-%m-%d') AS date,
                DATE_FORMAT(s.starts_at, '%H:%i') AS startTime,
                DATE_FORMAT(s.ends_at, '%H:%i') AS endTime,
                s.status AS sessionStatus, s.starts_at > NOW() AS isFuture,
                TIMESTAMPDIFF(SECOND, NOW(), s.starts_at) AS secondsUntilStart,
                DATEDIFF(DATE(s.starts_at), CURDATE()) AS daysUntil
         FROM bookings b
         JOIN class_sessions s ON s.session_id = b.session_id
         JOIN fitness_classes c ON c.class_id = s.class_id
         JOIN class_categories category ON category.category_id = c.category_id
         JOIN trainers t ON t.trainer_id = s.trainer_id
         WHERE b.user_id = ? ORDER BY s.starts_at, b.booking_id"
    );
    $statement->execute([$_SESSION["user_id"]]);
    $bookings = $statement->fetchAll();
    $upcoming = [];
    $history = [];

    foreach ($bookings as $booking) {
        $booking["id"] = (int) $booking["id"];
        $booking["sessionId"] = (int) $booking["sessionId"];
        $booking["classId"] = (int) $booking["classId"];
        $booking["trainerId"] = (int) $booking["trainerId"];
        $booking["sessionCancelled"] = $booking["sessionStatus"] === "cancelled";
        $isUpcoming = (bool) $booking["isFuture"] && $booking["status"] === "booked" && !$booking["sessionCancelled"];
        $booking["canCancel"] = $isUpcoming && (int) $booking["secondsUntilStart"] >= CANCEL_HOURS * 3600;
        $booking["daysUntil"] = (int) $booking["daysUntil"];
        unset($booking["isFuture"], $booking["secondsUntilStart"]);

        if ($isUpcoming) {
            $upcoming[] = $booking;
        } else {
            $history[] = $booking;
        }
    }

    json_response(["upcoming" => $upcoming, "history" => array_reverse($history), "cancelHours" => CANCEL_HOURS]);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load your bookings."], 500);
}
