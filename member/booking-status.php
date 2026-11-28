<?php
require __DIR__ . "/../includes/helpers.php";
require_member();
require_method("GET");

$sessionId = positive_id($_GET["sessionId"] ?? null, "sessionId");

try {
    $statement = $pdo->prepare(
        "SELECT status, DATE(starts_at) AS sessionDate, starts_at > NOW() AS isFuture
         FROM class_sessions WHERE session_id = ?"
    );
    $statement->execute([$sessionId]);
    $session = $statement->fetch();

    if (!$session) {
        json_response(["message" => "Session not found."], 404);
    }

    if ($session["status"] !== "scheduled" || !(bool) $session["isFuture"]) {
        json_response(["booked" => false, "canBook" => false, "message" => "This session cannot be booked."]);
    }

    $statement = $pdo->prepare(
        "SELECT booking_id FROM bookings WHERE user_id = ? AND session_id = ? AND status = 'booked'"
    );
    $statement->execute([$_SESSION["user_id"], $sessionId]);

    if ($statement->fetch()) {
        json_response(["booked" => true, "canBook" => false, "message" => "You have already booked this session."]);
    }

    $statement = $pdo->prepare(
        "SELECT p.can_book_classes
         FROM memberships m
         JOIN membership_plans p ON p.plan_id = m.plan_id
         WHERE m.user_id = ? AND m.status = 'active'
           AND m.start_date <= ? AND m.end_date >= ?
         ORDER BY p.can_book_classes DESC, m.end_date DESC LIMIT 1"
    );
    $statement->execute([$_SESSION["user_id"], $session["sessionDate"], $session["sessionDate"]]);
    $membership = $statement->fetch();

    if (!$membership) {
        json_response(["booked" => false, "canBook" => false, "membershipRequired" => true, "message" => "An active membership valid on the session date is required."]);
    }

    if (!(bool) $membership["can_book_classes"]) {
        json_response(["booked" => false, "canBook" => false, "membershipRequired" => true, "message" => "Your membership does not include group classes."]);
    }

    json_response(["booked" => false, "canBook" => true, "message" => ""]);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to check your booking status."], 500);
}
