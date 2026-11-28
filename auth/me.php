<?php
/*
 * BƯỚC 4 — GET -> {user: {...}} hoặc {user: null} nếu chưa đăng nhập
 *   React gọi file này 1 lần khi mở app để biết ai đang đăng nhập
 */

require __DIR__ . "/../includes/helpers.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    json_response(["message" => "Method not allowed."], 405);
}

if (!isset($_SESSION["user_id"])) {
    json_response(["user" => null]);
}

try {
    $statement = $pdo->prepare(
        "SELECT user_id, full_name, email, role FROM users WHERE user_id = ?"
    );
    $statement->execute([$_SESSION["user_id"]]);
    $user = $statement->fetch();
} catch (PDOException $exception) {
    json_response(["message" => "Unable to load your account. Please try again later."], 500);
}

if (!$user) {
    $_SESSION = [];
    json_response(["user" => null]);
}

$_SESSION["role"] = $user["role"];

json_response([
    "user" => [
        "id" => (int) $user["user_id"],
        "name" => $user["full_name"],
        "email" => $user["email"],
        "role" => $user["role"]
    ]
]);
