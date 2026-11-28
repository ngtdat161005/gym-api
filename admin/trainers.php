<?php
/*
 * BƯỚC 15 — require_admin(). GET danh sách | POST {id?, name, specialty, biography, image} thêm/sửa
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
            "SELECT trainer_id AS id, full_name AS name, specialization AS specialty,
                    bio AS biography, photo_url AS image FROM trainers ORDER BY full_name"
        );
        $statement->execute();
        $trainers = $statement->fetchAll();

        foreach ($trainers as &$trainer) {
            $trainer["id"] = (int) $trainer["id"];
        }
        unset($trainer);

        json_response($trainers);
    }

    $data = read_json();
    $id = null;

    if (isset($data["id"]) && $data["id"] !== "") {
        $id = positive_id($data["id"], "id");
    }

    $name = text_field($data, "name", 100);
    $specialty = text_field($data, "specialty", 120);
    $biography = text_field($data, "biography", 0);
    $image = text_field($data, "image", 255, false);

    if (strlen($biography) > 65535) {
        json_response(["message" => "biography is too long."], 400);
    }

    if ($id !== null) {
        $statement = $pdo->prepare("SELECT trainer_id FROM trainers WHERE trainer_id = ?");
        $statement->execute([$id]);

        if (!$statement->fetch()) {
            json_response(["message" => "Trainer not found."], 404);
        }

        $statement = $pdo->prepare(
            "UPDATE trainers SET full_name = ?, specialization = ?, bio = ?, photo_url = ?
             WHERE trainer_id = ?"
        );
        $statement->execute([$name, $specialty, $biography, $image, $id]);
        json_response(["message" => "Trainer updated successfully.", "id" => $id]);
    }

    $statement = $pdo->prepare(
        "INSERT INTO trainers (full_name, specialization, bio, photo_url) VALUES (?, ?, ?, ?)"
    );
    $statement->execute([$name, $specialty, $biography, $image]);
    json_response(["message" => "Trainer created successfully.", "id" => (int) $pdo->lastInsertId()], 201);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to process trainers."], 500);
}
