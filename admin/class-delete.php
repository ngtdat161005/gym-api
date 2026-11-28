<?php
/*
 * BƯỚC 15 — require_admin(). POST {id} -> DELETE, lớp còn buổi tập -> 409 (giống trainer-delete.php)
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();
require_method("POST");

$data = read_json();
$id = positive_id($data["id"] ?? null, "id");

try {
    $statement = $pdo->prepare("DELETE FROM fitness_classes WHERE class_id = ?");
    $statement->execute([$id]);

    if ($statement->rowCount() === 0) {
        json_response(["message" => "Class not found."], 404);
    }

    json_response(["message" => "Class deleted successfully."]);
} catch (PDOException $exception) {
    if ($exception->getCode() === "23000") {
        json_response(["message" => "This class has scheduled sessions and cannot be deleted."], 409);
    }

    json_response(["message" => "Unable to delete this class."], 500);
}
