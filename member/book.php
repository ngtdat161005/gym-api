<?php
/*
 * GHI CHÚ HỌC TẬP
 * Mục đích: đặt một buổi tập bằng các kiểm tra nghiệp vụ trong cùng một transaction.
 * Được gọi bởi: MemberBookingAction.jsx khi người dùng xác nhận Book class; nhận POST {sessionId}.
 * Kết quả: HTTP 201 {message, bookingId} khi thành công; lỗi trả {message} và dừng request.
 * Phụ thuộc: helpers.php/rules.php, $pdo; class_sessions, memberships, membership_plans và bookings.
 */

/*
 * BƯỚC 12 — AJAX 2. POST {sessionId}. Kiểm tra ĐÚNG THỨ TỰ, sai thì trả ngay:
 *   1. require_login() + role member                         -> 401/403
 *   2. buổi tồn tại, scheduled, starts_at > NOW()            -> 404/409
 *   3. có membership active, start_date <= ngày buổi <= end_date -> 403
 *   4. plan.can_book_classes = TRUE                          -> 403 "Gói không gồm lớp nhóm"
 *   5. chưa có booking status booked cho buổi này            -> 409
 *   6. COUNT(booking booked) < capacity                      -> 409 "Lớp đã đủ chỗ"
 *   7. từng hủy -> UPDATE về booked; chưa có -> INSERT      -> 201
 * Nâng cao (nếu còn giờ): beginTransaction + SELECT ... FOR UPDATE cho bước 6-7
 * Test bằng: an (được), chi (hết hạn), em (Gold), dung (không gói), buổi 32 (đã đủ chỗ)
 */

require __DIR__ . "/../includes/helpers.php";
// Bước 1: xác nhận đã đăng nhập và đúng role member trước khi đọc dữ liệu hoặc đặt lớp thay cho user trong
// session.
require_member();
// Chỉ POST mới được ghi; read_json và positive_id phía dưới chặn body/ID sai trước khi mở transaction.
require_method("POST");

$data = read_json();
$sessionId = positive_id($data["sessionId"] ?? null, "sessionId");
$userId = $_SESSION["user_id"];

try {
    $pdo->beginTransaction();

    // Bước 2: khóa dòng session từ đầu đến commit/rollback, tạo điểm chờ chung cho các request đặt cùng buổi.
    // Hai người tranh chỗ cuối không cùng vượt qua lượt kiểm tra: request thứ hai đợi khóa rồi đếm lại
    // booking.
    // Khóa này có ý nghĩa vì SELECT FOR UPDATE nằm trong transaction đang mở.
    $statement = $pdo->prepare(
        "SELECT session_id, status, capacity, DATE(starts_at) AS sessionDate,
                starts_at > NOW() AS isFuture
         FROM class_sessions WHERE session_id = ? FOR UPDATE"
    );
    $statement->execute([$sessionId]);
    $session = $statement->fetch();

    // Bước 3: buổi phải tồn tại, sau đó phải còn scheduled và starts_at > NOW(); không nhận đặt buổi đã hủy
    // hoặc đã bắt đầu.
    if (!$session) {
        transaction_error($pdo, "Session not found.", 404);
    }

    if ($session["status"] !== "scheduled" || !(bool) $session["isFuture"]) {
        transaction_error($pdo, "This session cannot be booked.", 409);
    }

    // Bước 4: membership phải active và bao phủ ngày buổi tập, không chỉ còn hạn vào hôm nay.
    // ORDER BY ưu tiên gói có quyền đặt lớp nếu user có nhiều membership cùng hợp lệ.
    $statement = $pdo->prepare(
        "SELECT m.membership_id, p.can_book_classes
         FROM memberships m
         JOIN membership_plans p ON p.plan_id = m.plan_id
         WHERE m.user_id = ? AND m.status = 'active'
           AND m.start_date <= ? AND m.end_date >= ?
         ORDER BY p.can_book_classes DESC, m.end_date DESC
         LIMIT 1 FOR UPDATE"
    );
    $statement->execute([$userId, $session["sessionDate"], $session["sessionDate"]]);
    $membership = $statement->fetch();

    if (!$membership) {
        transaction_error($pdo, "An active membership valid on the session date is required.", 403);
    }

    // Bước 5: có gói chưa đủ; can_book_classes phải bật. Gold bị từ chối ở đây, không dựa vào tên tier trong
    // PHP.
    if (!(bool) $membership["can_book_classes"]) {
        transaction_error($pdo, "Your membership does not include group classes.", 403);
    }

    $statement = $pdo->prepare(
        "SELECT booking_id, status FROM bookings
         WHERE user_id = ? AND session_id = ? FOR UPDATE"
    );
    $statement->execute([$userId, $sessionId]);
    $booking = $statement->fetch();

    // Bước 6: từ chối booking còn hiệu lực của cùng user/buổi trước khi kiểm tra sức chứa; hàng đã hủy được
    // giữ để dùng lại.
    if ($booking && $booking["status"] === "booked") {
        transaction_error($pdo, "You have already booked this session.", 409);
    }

    // Bước 7: chỉ status = booked mới chiếm chỗ; đếm cả cancelled sẽ làm lớp báo đầy dù người khác đã hủy.
    // So với capacity trong khi vẫn giữ khóa session, rồi mới được ghi booking.
    $statement = $pdo->prepare(
        "SELECT COUNT(*) FROM bookings WHERE session_id = ? AND status = 'booked'"
    );
    $statement->execute([$sessionId]);
    $bookedCount = (int) $statement->fetchColumn();

    if ($bookedCount >= (int) $session["capacity"]) {
        transaction_error($pdo, "This class is fully booked.", 409);
    }

    // Bước 8: UPDATE hàng từng hủy thay vì INSERT vì UNIQUE(user_id, session_id) vẫn áp dụng cho hàng
    // cancelled.
    // Chỉ khi chưa có hàng nào mới INSERT; đặt lại sẽ cập nhật booked_at và xóa cancelled_at.
    if ($booking) {
        $statement = $pdo->prepare(
            "UPDATE bookings SET status = 'booked', booked_at = NOW(), cancelled_at = NULL
             WHERE booking_id = ?"
        );
        $statement->execute([$booking["booking_id"]]);
        $bookingId = (int) $booking["booking_id"];
    } else {
        $statement = $pdo->prepare(
            "INSERT INTO bookings (user_id, session_id, status) VALUES (?, ?, 'booked')"
        );
        $statement->execute([$userId, $sessionId]);
        $bookingId = (int) $pdo->lastInsertId();
    }

    // Chỉ commit sau khi mọi điều kiện đều đạt và booking đã ghi xong; sau đó mới báo thành công cho React.
    $pdo->commit();
    json_response(["message" => "Class booked successfully.", "bookingId" => $bookingId], 201);
} catch (PDOException $exception) {
    // 1062 là lỗi trùng khóa từ MySQL/MariaDB. Chuyển thành 409 để client hiểu xung đột đặt trùng,
    // còn lỗi DB khác đi nhánh 500; cả hai nhánh dùng transaction_error để rollback trước khi trả JSON.
    if (($exception->errorInfo[1] ?? 0) === 1062) {
        transaction_error($pdo, "You have already booked this session.", 409);
    }

    transaction_error($pdo, "Unable to book this session. Please try again later.", 500);
}
