<?php
/*
 * BƯỚC 7 — GET -> danh sách HLV
 *   JSON: id, name, specialty, biography, image, classes: [tên lớp]  (đề yêu cầu "classes taught")
 */

require __DIR__ . "/../includes/helpers.php";
require_method("GET");

try {
    $statement = $pdo->prepare(
        "SELECT trainer_id AS id, full_name AS name, specialization AS specialty,
                bio AS biography, photo_url AS image
         FROM trainers ORDER BY full_name"
    );
    $statement->execute();
    $trainers = $statement->fetchAll();

    $statement = $pdo->prepare(
        "SELECT DISTINCT s.trainer_id, c.name
         FROM class_sessions s
         JOIN fitness_classes c ON c.class_id = s.class_id
         ORDER BY c.name"
    );
    $statement->execute();
    $assignments = $statement->fetchAll();

    foreach ($trainers as &$trainer) {
        $trainer["id"] = (int) $trainer["id"];
        $trainer["classes"] = [];

        foreach ($assignments as $assignment) {
            if ((int) $assignment["trainer_id"] === $trainer["id"]) {
                $trainer["classes"][] = $assignment["name"];
            }
        }
    }
    unset($trainer);

    json_response($trainers);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load trainers."], 500);
}
