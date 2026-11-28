<?php
/*
 * BƯỚC 7 — GET (ai cũng gọi được) -> danh sách gói status = active
 *   JSON: id, tier, description, durationMonths, price, canBookClasses
 *   Mẹo: đổi tên ngay trong SQL bằng AS, ví dụ duration_months AS durationMonths
 */

require __DIR__ . "/../includes/helpers.php";
require_method("GET");

try {
    $statement = $pdo->prepare(
        "SELECT plan_id AS id, tier, description, duration_months AS durationMonths,
                price, can_book_classes AS canBookClasses
         FROM membership_plans WHERE status = 'active'
         ORDER BY FIELD(tier, 'Gold', 'Diamond', 'VIP'), duration_months"
    );
    $statement->execute();
    $plans = $statement->fetchAll();

    foreach ($plans as &$plan) {
        $plan["id"] = (int) $plan["id"];
        $plan["durationMonths"] = (int) $plan["durationMonths"];
        $plan["price"] = (int) $plan["price"];
        $plan["canBookClasses"] = (bool) $plan["canBookClasses"];
    }
    unset($plan);

    json_response($plans);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load membership plans."], 500);
}
