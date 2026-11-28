<?php
/*
 * BƯỚC 13 — GET -> gói hiện tại + lịch sử
 *   state tính bằng SQL: CURDATE() BETWEEN start_date AND end_date -> active, ngược lại expired
 */

require __DIR__ . "/../includes/helpers.php";
require_member();
require_method("GET");

try {
    $statement = $pdo->prepare(
        "SELECT m.membership_id AS id, p.plan_id AS planId, p.tier, p.description,
                p.duration_months AS durationMonths, p.price,
                p.can_book_classes AS canBookClasses,
                m.start_date AS startDate, m.end_date AS endDate, m.status,
                GREATEST(0, DATEDIFF(m.end_date, CURDATE())) AS daysLeft,
                CASE
                    WHEN m.status = 'cancelled' THEN 'cancelled'
                    WHEN CURDATE() < m.start_date THEN 'upcoming'
                    WHEN CURDATE() > m.end_date THEN 'expired'
                    ELSE 'active'
                END AS state
         FROM memberships m
         JOIN membership_plans p ON p.plan_id = m.plan_id
         WHERE m.user_id = ? ORDER BY m.start_date DESC, m.membership_id DESC"
    );
    $statement->execute([$_SESSION["user_id"]]);
    $memberships = $statement->fetchAll();
    $current = null;
    $history = [];

    foreach ($memberships as $membership) {
        $membership["id"] = (int) $membership["id"];
        $membership["planId"] = (int) $membership["planId"];
        $membership["durationMonths"] = (int) $membership["durationMonths"];
        $membership["price"] = (int) $membership["price"];
        $membership["daysLeft"] = (int) $membership["daysLeft"];
        $membership["canBookClasses"] = (bool) $membership["canBookClasses"];

        if ($current === null && $membership["state"] === "active") {
            $current = $membership;
        } else {
            $history[] = $membership;
        }
    }

    json_response(["current" => $current, "history" => $history]);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load your membership."], 500);
}
