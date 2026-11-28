<?php
/*
 * POST {id} -> delete an unused plan (Admin only).
 * A plan referenced by membership history must be deactivated instead.
 * Docs: https://www.php.net/manual/en/class.pdoexception.php
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();
require_method("POST");

$data = read_json();
$id = positive_id($data["id"] ?? null, "id");

try {
    $statement = $pdo->prepare("DELETE FROM membership_plans WHERE plan_id = ?");
    $statement->execute([$id]);

    if ($statement->rowCount() === 0) {
        json_response(["message" => "Plan not found."], 404);
    }

    json_response(["message" => "Unused membership plan deleted successfully."]);
} catch (PDOException $exception) {
    if ($exception->getCode() === "23000") {
        json_response(["message" => "This plan is part of membership history. Deactivate it instead."], 409);
    }

    json_response(["message" => "Unable to delete this membership plan."], 500);
}
