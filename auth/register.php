<?php
/*
 * BƯỚC 3 — POST {fullName, email, password, phone?}  -> 201 {message}
 *   1. Thiếu field -> 400
 *   2. filter_var($email, FILTER_VALIDATE_EMAIL) sai -> 400
 *   3. strlen($password) < PASSWORD_MIN -> 400
 *   4. Kiểm tra SĐT tùy chọn: 10 chữ số, bắt đầu bằng 0
 *   5. SELECT email đã có -> 409
 *   6. INSERT với password_hash($password, PASSWORD_DEFAULT), role mặc định member
 * Docs: https://www.php.net/manual/en/function.password-hash.php
 *       https://www.php.net/manual/en/filter.filters.validate.php
 */


require __DIR__ . "/../includes/helpers.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    json_response(["message" => "Method not allowed."], 405);
}

$data = read_json();

$fullName = $data["fullName"] ?? "";
$email = $data["email"] ?? "";
$password = $data["password"] ?? "";
$phone = $data["phone"] ?? null;

if (!is_string($fullName) || !is_string($email) || !is_string($password)) {
    json_response(["message" => "Full name, email and password must be text."], 400);
}

if ($phone !== null && !is_string($phone)) {
    json_response(["message" => "Phone number must be text."], 400);
}

$fullName = trim($fullName);
$email = trim($email);

if ($fullName === "" || $email === "" || $password === "") {
    json_response(["message" => "Full name, email and password are required."], 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(["message" => "Please enter a valid email address."], 400);
}

if (strlen($password) < PASSWORD_MIN) {
    json_response(["message" => "Password must contain at least " . PASSWORD_MIN . " characters."], 400);
}

if (strlen($password) > 72) {
    json_response(["message" => "Password is too long. Use a shorter password."], 400);
}

if ($phone !== null) {
    $phone = trim($phone);

    if ($phone === "") {
        $phone = null;
    }
}

if ($phone !== null && !preg_match('/^0[0-9]{9}$/D', $phone)) {
    json_response(["message" => "Phone must contain 10 digits and start with 0."], 400);
}

if (mb_strlen($fullName, "UTF-8") > 100 || mb_strlen($email, "UTF-8") > 150) {
    json_response(["message" => "Full name or email exceeds the allowed length."], 400);
}

try {
    $statement = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $statement->execute([$email]);

    if ($statement->fetch()) {
        json_response(["message" => "This email is already registered."], 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $statement = $pdo->prepare(
        "INSERT INTO users (full_name, email, password_hash, phone) VALUES (?, ?, ?, ?)"
    );
    $statement->execute([$fullName, $email, $passwordHash, $phone]);
} catch (PDOException $exception) {
    if (($exception->errorInfo[1] ?? 0) === 1062) {
        json_response(["message" => "This email is already registered."], 409);
    }

    json_response(["message" => "Unable to create account. Please try again later."], 500);
}

json_response(["message" => "Account created successfully."], 201);
