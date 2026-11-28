<?php

require __DIR__ . "/../includes/helpers.php";
require_method("GET");

try {
    $statement = $pdo->prepare("SELECT category_id AS id, name FROM class_categories ORDER BY name");
    $statement->execute();
    $categories = $statement->fetchAll();

    foreach ($categories as &$category) {
        $category["id"] = (int) $category["id"];
    }
    unset($category);

    json_response($categories);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load class categories."], 500);
}
