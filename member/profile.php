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
    $statement = $pdo->prepare(
        "SELECT u.full_name AS fullName, u.email, u.phone, u.role,
                DATE_FORMAT(u.created_at, '%Y-%m-%d') AS joinedDate,
                (SELECT p.tier FROM memberships m
                 JOIN membership_plans p ON p.plan_id = m.plan_id
                 WHERE m.user_id = u.user_id AND m.status = 'active'
                   AND CURDATE() BETWEEN m.start_date AND m.end_date
                 ORDER BY m.start_date DESC, m.membership_id DESC LIMIT 1) AS membershipTier
         FROM users u WHERE u.user_id = ?"
    );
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
    $phone = text_field($data, "phone", 10, false);

    if ($phone !== null && !preg_match('/^0[0-9]{9}$/D', $phone)) {
        json_response(["message" => "Phone must contain 10 digits and start with 0."], 400);
    }

    $statement = $pdo->prepare("UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?");
    $statement->execute([$fullName, $phone, $_SESSION["user_id"]]);

    json_response(["message" => "Profile updated successfully.", "fullName" => $fullName, "phone" => $phone]);
} catch (PDOException $exception) {
    json_response(["message" => "Unable to process your profile."], 500);
}
