<?php
/*
 * BƯỚC 15 — require_admin(). POST {userId, planId, startDate}
 *   - end_date = DATE_ADD(start_date, INTERVAL duration_months MONTH)
 *   - Từ chối (409) nếu trùng khoảng ngày với một gói active đang có
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();
require_method("POST");

$data = read_json();
$userId = positive_id($data["userId"] ?? null, "userId");
$planId = positive_id($data["planId"] ?? null, "planId");
$startDate = valid_date($data["startDate"] ?? null, "startDate")->format("Y-m-d");

try {
    $pdo->beginTransaction();

    $statement = $pdo->prepare("SELECT user_id, role FROM users WHERE user_id = ? FOR UPDATE");
    $statement->execute([$userId]);
    $user = $statement->fetch();

    if (!$user || $user["role"] !== "member") {
        transaction_error($pdo, "Member not found.", 404);
    }

    $statement = $pdo->prepare(
        "SELECT duration_months, status FROM membership_plans WHERE plan_id = ? FOR UPDATE"
    );
    $statement->execute([$planId]);
    $plan = $statement->fetch();

    if (!$plan || $plan["status"] !== "active") {
        transaction_error($pdo, "An active membership plan is required.", 400);
    }

    $durationMonths = (int) $plan["duration_months"];

    if (!in_array($durationMonths, [3, 12], true)) {
        transaction_error($pdo, "Only quarterly and yearly plans can be assigned.", 400);
    }

    $statement = $pdo->prepare("SELECT DATE_ADD(?, INTERVAL ? MONTH)");
    $statement->execute([$startDate, $durationMonths]);
    $endDate = $statement->fetchColumn();

    if ($endDate === null || $endDate === false) {
        transaction_error($pdo, "Start date is out of range.", 400);
    }

    $statement = $pdo->prepare(
        "SELECT membership_id FROM memberships
         WHERE user_id = ? AND status = 'active' AND start_date <= ? AND end_date >= ?
         FOR UPDATE"
    );
    $statement->execute([$userId, $endDate, $startDate]);

    if ($statement->fetch()) {
        transaction_error($pdo, "This member already has an active membership covering those dates.", 409);
    }

    $statement = $pdo->prepare(
        "INSERT INTO memberships (user_id, plan_id, start_date, end_date, status)
         VALUES (?, ?, ?, ?, 'active')"
    );
    $statement->execute([$userId, $planId, $startDate, $endDate]);
    $membershipId = (int) $pdo->lastInsertId();

    $pdo->commit();
    json_response([
        "message" => "Membership assigned successfully.",
        "id" => $membershipId,
        "startDate" => $startDate,
        "endDate" => $endDate
    ], 201);
} catch (PDOException $exception) {
    transaction_error($pdo, "Unable to assign this membership. Please try again later.", 500);
}
