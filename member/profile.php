<?php
/*
 * BƯỚC 14 — require_login()
 *   GET  -> {fullName, email, phone}
 *   POST {fullName, phone} -> validate rồi UPDATE users WHERE user_id = $_SESSION["user_id"]
 */

require __DIR__ . "/../includes/helpers.php";
require_login();

$method = $_SERVER["REQUEST_METHOD"];

if ($method !== "GET" && $method !== "POST") {
    header("Allow: GET, POST");
    json_response(["message" => "Method not allowed."], 405);
}

try {
    $statement = $pdo->prepare("SELECT full_name AS fullName, email, phone FROM users WHERE user_id = ?");
    $statement->execute([$_SESSION["user_id"]]);
    $user = $statement->fetch();

    if (!$user) {
        $_SESSION = [];
        json_response(["message" => "Please log in again."], 401);
    }

    if ($method === "GET") {
        json_response($user);
    }

    $data = read_json();
    $fullName = text_field($data, "fullName", 100);
    $phone = text_field($data, "phone", 20, false);

    $statement = $pdo->prepare("UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?");
    $statement->execute([$fullName, $phone, $_SESSION["user_id"]]);

    json_response(["message" => "Profile updated successfully."]);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to process your profile."], 500);
}
