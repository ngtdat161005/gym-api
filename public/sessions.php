<?php
/*
 * BƯỚC 8 — AJAX 1. GET ?month=2026-12&category=Yoga&classId=1 (đều không bắt buộc)
 *   JSON: id, classId, trainerId, date, startTime, endTime, status
 *   - Chỉ status = scheduled
 *   - KHÔNG select cột capacity (Guest/Member không được thấy)
 *   - DATE_FORMAT(starts_at, "%Y-%m-%d") AS date, DATE_FORMAT(starts_at, "%H:%i") AS startTime
 * Docs: https://dev.mysql.com/doc/refman/8.0/en/date-and-time-functions.html#function_date-format
 */

require __DIR__ . "/../includes/helpers.php";
require_method("GET");

$month = text_field($_GET, "month", 7, false);
$category = text_field($_GET, "category", 60, false);
$classId = null;

if (isset($_GET["classId"]) && $_GET["classId"] !== "") {
    $classId = positive_id($_GET["classId"], "classId");
}

$monthStart = null;
$monthEnd = null;

if ($month !== null) {
    if (!preg_match('/^[0-9]{4}-[0-9]{2}$/D', $month)) {
        json_response(["message" => "month must use YYYY-MM."], 400);
    }

    $date = DateTimeImmutable::createFromFormat("!Y-m", $month);

    if (!$date || $date->format("Y-m") !== $month || (int) $date->format("Y") < 1000) {
        json_response(["message" => "month must use YYYY-MM."], 400);
    }

    $monthStart = $date->format("Y-m-d");
    $monthEnd = $date->modify("+1 month")->format("Y-m-d");
}

try {
    $sql = "SELECT s.session_id AS id, s.class_id AS classId, s.trainer_id AS trainerId, s.facility,
                   DATE_FORMAT(s.starts_at, '%Y-%m-%d') AS date,
                   DATE_FORMAT(s.starts_at, '%H:%i') AS startTime,
                   DATE_FORMAT(s.ends_at, '%H:%i') AS endTime, s.status
            FROM class_sessions s
            JOIN fitness_classes c ON c.class_id = s.class_id
            JOIN class_categories cat ON cat.category_id = c.category_id
            WHERE s.status = 'scheduled'";
    $parameters = [];

    if ($monthStart !== null) {
        $sql .= " AND s.starts_at >= ? AND s.starts_at < ?";
        $parameters[] = $monthStart;
        $parameters[] = $monthEnd;
    }

    if ($category !== null) {
        $sql .= " AND cat.name = ?";
        $parameters[] = $category;
    }

    if ($classId !== null) {
        $sql .= " AND s.class_id = ?";
        $parameters[] = $classId;
    }

    $sql .= " ORDER BY s.starts_at, s.session_id";
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $sessions = $statement->fetchAll();

    foreach ($sessions as &$session) {
        $session["id"] = (int) $session["id"];
        $session["classId"] = (int) $session["classId"];
        $session["trainerId"] = (int) $session["trainerId"];
    }
    unset($session);

    json_response($sessions);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load the class schedule."], 500);
}
