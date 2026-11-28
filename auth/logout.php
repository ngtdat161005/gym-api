<?php
/*
 * BƯỚC 4 — POST -> {message}
 *   $_SESSION = []; session_destroy();
 * Docs: https://www.php.net/manual/en/function.session-destroy.php
 */

require __DIR__ . "/../includes/helpers.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    json_response(["message" => "Method not allowed."], 405);
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $cookieParams = session_get_cookie_params();

    setcookie(session_name(), "", [
        "expires" => time() - 3600,
        "path" => $cookieParams["path"],
        "domain" => $cookieParams["domain"],
        "secure" => $cookieParams["secure"],
        "httponly" => $cookieParams["httponly"],
        "samesite" => $cookieParams["samesite"]
    ]);
}

session_destroy();

json_response(["message" => "Logged out successfully."]);
