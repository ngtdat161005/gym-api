<?php
/*
 * POST {currentPassword, newPassword} -> {message}
 * Only change the password of the account in the current session.
 * Docs: https://www.php.net/manual/en/function.password-verify.php
 *       https://www.php.net/manual/en/function.password-hash.php
 */

require __DIR__ . "/../includes/helpers.php";
require_login();
require_method("POST");

$data = read_json();
$currentPassword = $data["currentPassword"] ?? "";
$newPassword = $data["newPassword"] ?? "";

if (!is_string($currentPassword) || !is_string($newPassword) || $currentPassword === "") {
    json_response(["message" => "Current password and new password are required."], 400);
}

if (strlen($newPassword) < PASSWORD_MIN) {
    json_response(["message" => "New password must contain at least " . PASSWORD_MIN . " characters."], 400);
}

if (strlen($newPassword) > 72) {
    json_response(["message" => "New password is too long. Use a shorter password."], 400);
}

try {
    $pdo->beginTransaction();
    $statement = $pdo->prepare("SELECT password_hash FROM users WHERE user_id = ? FOR UPDATE");
    $statement->execute([$_SESSION["user_id"]]);
    $user = $statement->fetch();

    if (!$user) {
        $_SESSION = [];
        transaction_error($pdo, "Please log in again.", 401);
    }

    if (!password_verify($currentPassword, $user["password_hash"])) {
        transaction_error($pdo, "Current password is incorrect.", 403);
    }

    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $statement = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
    $statement->execute([$passwordHash, $_SESSION["user_id"]]);
    $pdo->commit();

    session_regenerate_id(true);
    json_response(["message" => "Password changed successfully."]);
} catch (PDOException $exception) {
    transaction_error($pdo, "Unable to change your password. Please try again later.", 500);
}
