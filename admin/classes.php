<?php
/*
 * BƯỚC 15 — require_admin(). GET danh sách | POST {id?, categoryId, name, description} thêm/sửa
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
            "SELECT c.class_id AS id, c.category_id AS categoryId,
                    c.name, cat.name AS category, c.description
             FROM fitness_classes c
             JOIN class_categories cat ON cat.category_id = c.category_id
             ORDER BY c.name"
        );
        $statement->execute();
        $classes = $statement->fetchAll();

        foreach ($classes as &$fitnessClass) {
            $fitnessClass["id"] = (int) $fitnessClass["id"];
            $fitnessClass["categoryId"] = (int) $fitnessClass["categoryId"];
        }
        unset($fitnessClass);

        json_response($classes);
    }

    $data = read_json();
    $id = null;

    if (isset($data["id"]) && $data["id"] !== "") {
        $id = positive_id($data["id"], "id");
    }

    $categoryId = positive_id($data["categoryId"] ?? null, "categoryId");
    $name = text_field($data, "name", 100);
    $description = text_field($data, "description", 0);

    if (strlen($description) > 65535) {
        json_response(["message" => "description is too long."], 400);
    }

    $statement = $pdo->prepare("SELECT category_id FROM class_categories WHERE category_id = ?");
    $statement->execute([$categoryId]);

    if (!$statement->fetch()) {
        json_response(["message" => "Category not found."], 404);
    }

    if ($id !== null) {
        $statement = $pdo->prepare("SELECT class_id FROM fitness_classes WHERE class_id = ?");
        $statement->execute([$id]);

        if (!$statement->fetch()) {
            json_response(["message" => "Class not found."], 404);
        }

        $statement = $pdo->prepare(
            "UPDATE fitness_classes SET category_id = ?, name = ?, description = ? WHERE class_id = ?"
        );
        $statement->execute([$categoryId, $name, $description, $id]);
        json_response(["message" => "Class updated successfully.", "id" => $id]);
    }

    $statement = $pdo->prepare(
        "INSERT INTO fitness_classes (category_id, name, description) VALUES (?, ?, ?)"
    );
    $statement->execute([$categoryId, $name, $description]);
    json_response(["message" => "Class created successfully.", "id" => (int) $pdo->lastInsertId()], 201);
} catch (PDOException $exception) {
    if (($exception->errorInfo[1] ?? 0) === 1062) {
        json_response(["message" => "A class with this name already exists."], 409);
    }

    if ($exception->getCode() === "23000") {
        json_response(["message" => "The selected category is no longer available."], 409);
    }

    json_response(["message" => "Unable to process classes."], 500);
}
