<?php
/*
 * BƯỚC 4 — POST {email, password} -> {user: {id, name, email, role}}
 *   1. SELECT user theo email (prepare + execute)
 *   2. Không có user HOẶC password_verify sai -> 401 cùng MỘT câu "Email hoặc mật khẩu không đúng"
 *   3. session_regenerate_id(true); lưu $_SESSION["user_id"], $_SESSION["role"]
 * Docs: https://www.php.net/manual/en/function.password-verify.php
 *       https://www.php.net/manual/en/function.session-regenerate-id.php
 */

require __DIR__ . "/../includes/helpers.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    json_response(["message" => "Method not allowed."], 405);
}

$data = read_json();
$email = $data["email"] ?? "";
$password = $data["password"] ?? "";

if (!is_string($email) || !is_string($password)) {
    json_response(["message" => "Email and password must be text."], 400);
}

$email = trim($email);

if ($email === "" || $password === "") {
    json_response(["message" => "Email and password are required."], 400);
}

try {
    $statement = $pdo->prepare(
        "SELECT user_id, full_name, email, password_hash, role FROM users WHERE email = ?"
    );
    $statement->execute([$email]);
    $user = $statement->fetch();
} catch (PDOException $exception) {
    json_response(["message" => "Unable to log in. Please try again later."], 500);
}

if (!$user || !password_verify($password, $user["password_hash"])) {
    json_response(["message" => "Incorrect email or password."], 401);
}

session_regenerate_id(true);
$_SESSION = [];
$_SESSION["user_id"] = (int) $user["user_id"];
$_SESSION["role"] = $user["role"];

json_response([
    "user" => [
        "id" => (int) $user["user_id"],
        "name" => $user["full_name"],
        "email" => $user["email"],
        "role" => $user["role"]
    ]
]);
