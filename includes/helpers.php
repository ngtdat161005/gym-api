<?php
/*
 * GHI CHÚ HỌC TẬP
 * Mục đích: khởi tạo session, nạp kết nối và cung cấp các hàm kiểm tra/đáp ứng dùng chung.
 * Được gọi bởi: các endpoint PHP qua require ở đầu file.
 * Kết quả: tạo $pdo; các hàm trả dữ liệu đã kiểm tra hoặc kết thúc request bằng JSON và HTTP status.
 * Phụ thuộc: config/db.php, config/rules.php và các hàm session/PDO của PHP.
 */

/*
 * BƯỚC 2 — File chung, dòng đầu mọi API: require __DIR__ . "/../includes/helpers.php";
 * Việc cần làm:
 *   1. session_start();  require db.php và rules.php
 *   2. header("Content-Type: application/json; charset=utf-8");
 *   3. function json_response($data, $status = 200)  -> http_response_code + echo json_encode + exit
 *   4. function read_json()   -> json_decode(file_get_contents("php://input"), true) ?? []
 *   5. function require_login() -> chưa có $_SESSION["user_id"] thì 401
 *   6. function require_admin() -> require_login + role khác "admin" thì 403
 * Mã lỗi: 400 dữ liệu sai | 401 chưa đăng nhập | 403 không đủ quyền | 404 | 409 trùng/hết chỗ
 * Docs: https://www.php.net/manual/en/function.session-start.php
 *       https://www.php.net/manual/en/function.json-encode.php
 */




// Cấu hình cookie phải đặt trước session_start; HttpOnly hạn chế JavaScript đọc cookie phiên.
// Secure chỉ bật khi PHP nhận biết HTTPS; cùng cookie này giúp PHP mở đúng session ở request sau.
ini_set("session.use_strict_mode", "1");
$cookieParams = session_get_cookie_params();
$cookieParams["httponly"] = true;
$cookieParams["samesite"] = "Lax";
$cookieParams["secure"] = !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";
session_set_cookie_params($cookieParams);
session_start();

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/../config/rules.php";

try {
    require_once __DIR__ . "/../config/db.php";
} catch (PDOException $exception) {
    json_response(["message" => "Unable to connect to the database."], 500);
}

function json_response($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    // Dừng toàn bộ request sau khi trả JSON; nếu thiếu exit, endpoint có thể chạy tiếp câu lệnh ghi DB dù vừa
    // từ chối quyền.
    exit;
}

function read_json() {
    $body = file_get_contents("php://input");

    if (trim($body) === "") {
        return [];
    }

    $contentType = $_SERVER["CONTENT_TYPE"] ?? "";
    $contentType = strtolower(trim(explode(";", $contentType)[0]));

    // Body rỗng đã trả [] phía trên. Với body có nội dung, 415 từ chối kiểu dữ liệu không phải JSON;
    // JSON hỏng hoặc không giải mã thành mảng sẽ bị nhánh bên dưới trả 400, là lỗi khác với sai Content-Type.
    if ($contentType !== "application/json") {
        json_response(["message" => "Use Content-Type: application/json."], 415);
    }

    $data = json_decode($body, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        json_response(["message" => "Invalid JSON request body."], 400);
    }

    return $data;
}

function require_login() {
    if (!isset($_SESSION["user_id"])) {
        json_response(["message" => "Please log in to continue."], 401);
    }
}

function require_admin() {
    require_login();

    if (!isset($_SESSION["role"]) || $_SESSION["role"] !== "admin") {
        json_response(["message" => "You do not have permission to perform this action."], 403);
    }
}


function require_method($method) {
    if ($_SERVER["REQUEST_METHOD"] !== $method) {
        header("Allow: " . $method);
        json_response(["message" => "Method not allowed."], 405);
    }
}

function require_member() {
    require_login();

    if (!isset($_SESSION["role"]) || $_SESSION["role"] !== "member") {
        json_response(["message" => "This action is only available to members."], 403);
    }
}

// Kiểm tra kiểu trước khi ép số để không vô tình chấp nhận mảng, boolean hoặc số vượt miền INT của DB.
function positive_id($value, $field) {
    if (!is_int($value) && !is_string($value)) {
        json_response(["message" => $field . " must be a positive whole number."], 400);
    }

    $number = filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 2147483647]]);

    if ($number === false) {
        json_response(["message" => $field . " must be a positive whole number."], 400);
    }

    return $number;
}

function text_field($data, $field, $maxLength, $required = true) {
    $value = $data[$field] ?? null;

    if ($value === null && !$required) {
        return null;
    }

    if (!is_string($value)) {
        json_response(["message" => $field . " must be text."], 400);
    }

    // mb_strlen bên dưới đếm ký tự UTF-8 cho trường văn bản, giúp tên tiếng Việt không bị tính theo số byte.
    $value = trim($value);

    if ($required && $value === "") {
        json_response(["message" => $field . " is required."], 400);
    }

    if ($maxLength > 0 && mb_strlen($value, "UTF-8") > $maxLength) {
        json_response(["message" => $field . " is too long."], 400);
    }

    if ($value === "" && !$required) {
        return null;
    }

    return $value;
}

function valid_date($value, $field) {
    if (!is_string($value) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
        json_response(["message" => $field . " must use YYYY-MM-DD."], 400);
    }

    $date = DateTimeImmutable::createFromFormat("!Y-m-d", $value);

    if (!$date || $date->format("Y-m-d") !== $value || (int) $date->format("Y") < 1000) {
        json_response(["message" => $field . " must be a valid date in YYYY-MM-DD format."], 400);
    }

    return $date;
}

// Đường thoát lỗi dùng chung: rollback nếu đang có transaction, rồi trả JSON và kết thúc qua json_response.
// Nhờ vậy các nhánh từ chối không để lại phần dữ liệu đã ghi dở; hàm cũng dùng được trước khi mở transaction.
function transaction_error($pdo, $message, $status) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    json_response(["message" => $message], $status);
}
