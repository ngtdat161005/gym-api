<?php
/*
 * GHI CHÚ HỌC TẬP
 * Mục đích: xác thực email/mật khẩu và tạo trạng thái đăng nhập trong session.
 * Được gọi bởi: login() của src/context/AuthProvider.jsx khi form Login gửi POST JSON.
 * Kết quả: HTTP 200 với {user: {id, name, email, role}}; lỗi trả {message} và status tương ứng.
 * Phụ thuộc: includes/helpers.php, $pdo và bảng users; password_verify, session_regenerate_id của PHP.
 */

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

// Dùng cùng thông báo 401 cho email không tồn tại và mật khẩu sai để không tiết lộ trực tiếp tài khoản nào có
// trong DB.
// password_verify so mật khẩu nhập với hash đã lưu; không giải mã hoặc so hai chuỗi mật khẩu thuần.
if (!$user || !password_verify($password, $user["password_hash"])) {
    json_response(["message" => "Incorrect email or password."], 401);
}

// Đổi ID sau khi xác thực để giảm nguy cơ session fixation: ID biết trước lúc chưa đăng nhập không giữ quyền
// mới.
// Tham số true xóa dữ liệu phiên gắn với ID cũ; sau đó file xóa trạng thái cũ và lưu user_id/role vừa đọc từ
// DB.
session_regenerate_id(true);
$_SESSION = [];
$_SESSION["user_id"] = (int) $user["user_id"];
$_SESSION["role"] = $user["role"];

// Chỉ trả các trường cần cho giao diện; password_hash đã dùng để xác thực nhưng không được đưa vào JSON.
json_response([
    "user" => [
        "id" => (int) $user["user_id"],
        "name" => $user["full_name"],
        "email" => $user["email"],
        "role" => $user["role"]
    ]
]);
