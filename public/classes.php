<?php
/*
 * BƯỚC 7 — GET ?q=tu-khoa (không bắt buộc) -> danh sách lớp
 *   JSON: id, name, category, description, trainers: [{id, name}]
 *   - JOIN class_categories lấy tên danh mục
 *   - HLV của lớp: SELECT DISTINCT từ class_sessions JOIN trainers
 *   - Có q: WHERE name LIKE ? với giá trị "%" . $q . "%" (vẫn dùng ?)
 */

require __DIR__ . "/../includes/helpers.php";
require_method("GET");

$query = text_field($_GET, "q", 150, false);

try {
    $sql = "SELECT c.class_id AS id, c.name, cat.name AS category, c.description
            FROM fitness_classes c
            JOIN class_categories cat ON cat.category_id = c.category_id";
    $parameters = [];

    if ($query !== null) {
        $sql .= " WHERE c.name LIKE ?";
        $parameters[] = "%" . $query . "%";
    }

    $sql .= " ORDER BY c.name";
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $classes = $statement->fetchAll();

    $statement = $pdo->prepare(
        "SELECT DISTINCT s.class_id, t.trainer_id AS id, t.full_name AS name
         FROM class_sessions s
         JOIN trainers t ON t.trainer_id = s.trainer_id
         ORDER BY t.full_name"
    );
    $statement->execute();
    $assignments = $statement->fetchAll();

    foreach ($classes as &$fitnessClass) {
        $fitnessClass["id"] = (int) $fitnessClass["id"];
        $fitnessClass["trainers"] = [];

        foreach ($assignments as $assignment) {
            if ((int) $assignment["class_id"] === $fitnessClass["id"]) {
                $fitnessClass["trainers"][] = [
                    "id" => (int) $assignment["id"],
                    "name" => $assignment["name"]
                ];
            }
        }
    }
    unset($fitnessClass);

    json_response($classes);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load classes."], 500);
}
