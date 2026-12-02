<?php
/*
 * GHI CHÚ HỌC TẬP
 * Mục đích: khôi phục thông tin người dùng hiện tại từ session khi React mở lại ứng dụng.
 * Được gọi bởi: Effect khởi tạo trong src/context/AuthProvider.jsx qua GET.
 * Kết quả: HTTP 200 {user: null} nếu chưa đăng nhập/tài khoản không còn; nếu có trả id, name, email, role.
 * Phụ thuộc: includes/helpers.php, cookie session và bảng users qua $pdo.
 */

/*
 * BƯỚC 4 — GET -> {user: {...}} hoặc {user: null} nếu chưa đăng nhập
 *   React gọi file này 1 lần khi mở app để biết ai đang đăng nhập
 */

require __DIR__ . "/../includes/helpers.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    header("Allow: GET");
    json_response(["message" => "Method not allowed."], 405);
}

// Chưa đăng nhập là một trạng thái bình thường khi mở app, nên trả user: null thay vì coi là lỗi 401 của
// trang bảo vệ.
if (!isset($_SESSION["user_id"])) {
    json_response(["user" => null]);
}

// Dùng user_id trong session để đọc lại người dùng và role từ DB, tránh trả role cũ hoặc tài khoản đã bị xóa.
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

// Đồng bộ quyền trong session ở lần gọi me.php này. Các hàm require_* ở request khác đọc quyền từ session,
// nên không được hiểu dòng này là mọi endpoint đều tự truy vấn lại role trong DB.
$_SESSION["role"] = $user["role"];

json_response([
    "user" => [
        "id" => (int) $user["user_id"],
        "name" => $user["full_name"],
        "email" => $user["email"],
        "role" => $user["role"]
    ]
]);
