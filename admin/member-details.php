<?php
/*
 * GET ?id= -> one member and membership history (Admin only).
 * Docs: https://www.php.net/manual/en/pdo.prepared-statements.php
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();
require_method("GET");

$id = positive_id($_GET["id"] ?? null, "id");

try {
    $statement = $pdo->prepare(
        "SELECT user_id AS id, full_name AS name, email, phone
         FROM users WHERE user_id = ? AND role = 'member'"
    );
    $statement->execute([$id]);
    $member = $statement->fetch();

    if (!$member) {
        json_response(["message" => "Member not found."], 404);
    }

    $member["id"] = (int) $member["id"];
    $statement = $pdo->prepare(
        "SELECT m.membership_id AS id, m.plan_id AS planId, p.tier,
                p.duration_months AS durationMonths, p.can_book_classes AS canBookClasses,
                m.start_date AS startDate, m.end_date AS endDate, m.status,
                CASE WHEN m.status = 'cancelled' THEN 'cancelled'
                     WHEN CURDATE() < m.start_date THEN 'upcoming'
                     WHEN CURDATE() > m.end_date THEN 'expired'
                     ELSE 'active' END AS state
         FROM memberships m JOIN membership_plans p ON p.plan_id = m.plan_id
         WHERE m.user_id = ? ORDER BY m.start_date DESC, m.membership_id DESC"
    );
    $statement->execute([$id]);
    $memberships = $statement->fetchAll();

    foreach ($memberships as &$membership) {
        $membership["id"] = (int) $membership["id"];
        $membership["planId"] = (int) $membership["planId"];
        $membership["durationMonths"] = (int) $membership["durationMonths"];
        $membership["canBookClasses"] = (bool) $membership["canBookClasses"];
    }
    unset($membership);

    json_response(["member" => $member, "memberships" => $memberships]);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load this member."], 500);
}
