<?php
/*
 * GET -> all plans, including inactive plans (Admin only).
 * POST {id?, tier, description, durationMonths, price, status} -> create/update.
 * Group-class permission follows the agreed tier, not a client-supplied flag.
 * Plans already assigned keep their tier/duration; deactivate instead of deleting history.
 * Docs: https://www.php.net/manual/en/pdo.prepared-statements.php
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();

$method = $_SERVER["REQUEST_METHOD"];

if ($method !== "GET" && $method !== "POST") {
    header("Allow: GET, POST");
    json_response(["message" => "Method not allowed."], 405);
}

try {
    if ($method === "GET") {
        $statement = $pdo->prepare(
            "SELECT plan_id AS id, tier, description, duration_months AS durationMonths,
                    price, can_book_classes AS canBookClasses, status
             FROM membership_plans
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
    }

    $data = read_json();
    $id = null;

    if (isset($data["id"]) && $data["id"] !== "") {
        $id = positive_id($data["id"], "id");
    }

    $tier = text_field($data, "tier", 30);
    $description = text_field($data, "description", 255);
    $durationMonths = positive_id($data["durationMonths"] ?? null, "durationMonths");
    $status = text_field($data, "status", 20);
    $priceInput = $data["price"] ?? null;

    if (!is_int($priceInput) && !is_string($priceInput)) {
        json_response(["message" => "price must be a non-negative whole number in VND."], 400);
    }

    $price = filter_var($priceInput, FILTER_VALIDATE_INT, [
        "options" => ["min_range" => 0, "max_range" => 2147483647]
    ]);

    if ($price === false) {
        json_response(["message" => "price must be a non-negative whole number in VND."], 400);
    }

    if (!in_array($tier, ["Gold", "Diamond", "VIP"], true) ||
        !in_array($durationMonths, [3, 12], true) ||
        !in_array($status, ["active", "inactive"], true)) {
        json_response(["message" => "Choose a valid tier, duration and status."], 400);
    }

    $canBookClasses = $tier === "Gold" ? 0 : 1;
    $pdo->beginTransaction();

    if ($id !== null) {
        $statement = $pdo->prepare("SELECT tier, duration_months FROM membership_plans WHERE plan_id = ? FOR UPDATE");
        $statement->execute([$id]);
        $existing = $statement->fetch();

        if (!$existing) {
            transaction_error($pdo, "Plan not found.", 404);
        }

        $statement = $pdo->prepare("SELECT COUNT(*) FROM memberships WHERE plan_id = ?");
        $statement->execute([$id]);
        $hasMembers = (int) $statement->fetchColumn() > 0;

        if ($hasMembers && ($existing["tier"] !== $tier || (int) $existing["duration_months"] !== $durationMonths)) {
            transaction_error($pdo, "An assigned plan must keep its tier and duration. You can deactivate it instead.", 409);
        }

        $statement = $pdo->prepare(
            "UPDATE membership_plans SET tier = ?, description = ?, duration_months = ?,
                    price = ?, can_book_classes = ?, status = ? WHERE plan_id = ?"
        );
        $statement->execute([$tier, $description, $durationMonths, $price, $canBookClasses, $status, $id]);
        $responseStatus = 200;
    } else {
        $statement = $pdo->prepare(
            "INSERT INTO membership_plans (tier, description, duration_months, price, can_book_classes, status)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $statement->execute([$tier, $description, $durationMonths, $price, $canBookClasses, $status]);
        $id = (int) $pdo->lastInsertId();
        $responseStatus = 201;
    }

    $pdo->commit();
    json_response(["message" => "Membership plan saved successfully.", "id" => $id], $responseStatus);
} catch (PDOException $exception) {
    if (($exception->errorInfo[1] ?? 0) === 1062) {
        transaction_error($pdo, "This tier and duration already have a membership plan.", 409);
    }

    transaction_error($pdo, "Unable to save this membership plan.", 500);
}
