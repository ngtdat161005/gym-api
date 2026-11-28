<?php
/*
 * BƯỚC 15 — require_admin(). POST {id} -> DELETE
 *   HLV còn lịch dạy: MySQL chặn bằng khóa ngoại -> bắt PDOException mã "23000"
 *   -> 409 "HLV đang có lịch dạy, không thể xóa"
 * Docs: https://www.php.net/manual/en/class.pdoexception.php
 */

require __DIR__ . "/../includes/helpers.php";
require_admin();
require_method("POST");

$data = read_json();
$id = positive_id($data["id"] ?? null, "id");

try {
    $statement = $pdo->prepare("DELETE FROM trainers WHERE trainer_id = ?");
    $statement->execute([$id]);

    if ($statement->rowCount() === 0) {
        json_response(["message" => "Trainer not found."], 404);
    }

    json_response(["message" => "Trainer deleted successfully."]);
} catch (PDOException $exception) {
    if ($exception->getCode() === "23000") {
        json_response(["message" => "This trainer has scheduled sessions and cannot be deleted."], 409);
    }

    json_response(["message" => "Unable to delete this trainer."], 500);
}
