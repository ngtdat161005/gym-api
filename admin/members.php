<?php
/*
 * BƯỚC 15 — require_admin(). GET ?q= -> hội viên + gói hiện tại (LEFT JOIN)
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();
require_method("GET");

$query = text_field($_GET, "q", 150, false);

try {
    $sql = "SELECT u.user_id AS id, u.full_name AS name, u.email, u.phone,
                   m.membership_id AS membershipId, p.plan_id AS planId, p.tier,
                   p.duration_months AS durationMonths, p.can_book_classes AS canBookClasses,
                   m.start_date AS startDate, m.end_date AS endDate
            FROM users u
            LEFT JOIN memberships m ON m.membership_id = (
                SELECT current_m.membership_id FROM memberships current_m
                WHERE current_m.user_id = u.user_id AND current_m.status = 'active'
                  AND CURDATE() BETWEEN current_m.start_date AND current_m.end_date
                ORDER BY current_m.start_date DESC, current_m.membership_id DESC LIMIT 1
            )
            LEFT JOIN membership_plans p ON p.plan_id = m.plan_id
            WHERE u.role = 'member'";
    $parameters = [];

    if ($query !== null) {
        $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
        $parameters[] = "%" . $query . "%";
        $parameters[] = "%" . $query . "%";
    }

    $sql .= " ORDER BY u.full_name, u.user_id";
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $rows = $statement->fetchAll();
    $members = [];

    foreach ($rows as $row) {
        $membership = null;

        if ($row["membershipId"] !== null) {
            $membership = [
                "id" => (int) $row["membershipId"],
                "planId" => (int) $row["planId"],
                "tier" => $row["tier"],
                "durationMonths" => (int) $row["durationMonths"],
                "canBookClasses" => (bool) $row["canBookClasses"],
                "startDate" => $row["startDate"],
                "endDate" => $row["endDate"],
                "state" => "active"
            ];
        }

        $members[] = [
            "id" => (int) $row["id"],
            "name" => $row["name"],
            "email" => $row["email"],
            "phone" => $row["phone"],
            "membership" => $membership
        ];
    }

    json_response($members);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load members."], 500);
}
