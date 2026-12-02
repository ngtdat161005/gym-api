<?php
/*
 * GHI CHÚ HỌC TẬP
 * Mục đích: hủy booking của chính hội viên khi còn đủ thời gian trước buổi tập.
 * Được gọi bởi: trang MyBookings/index.jsx qua POST {sessionId} sau khi xác nhận hủy.
 * Kết quả: HTTP 200 {message: "Booking cancelled successfully."}; lỗi trả {message} và rollback nếu cần.
 * Phụ thuộc: helpers.php, CANCEL_HOURS trong rules.php, $pdo; class_sessions và bookings.
 */

/*
 * BƯỚC 13 — POST {sessionId}
 *   - Chỉ booking của chính mình: WHERE user_id = $_SESSION["user_id"]
 *   - Còn ít nhất CANCEL_HOURS tiếng trước starts_at, nếu không -> 409
 *   - UPDATE status = cancelled, cancelled_at = NOW()
 */

require __DIR__ . "/../includes/helpers.php";
require_member();
require_method("POST");

$data = read_json();
$sessionId = positive_id($data["sessionId"] ?? null, "sessionId");

try {
    $pdo->beginTransaction();

    // Dùng TIMESTAMPDIFF(SECOND, NOW(), starts_at) để lấy số giây theo đồng hồ DB, không tin giờ do trình
    // duyệt gửi.
    // Khóa session trước rồi booking như luồng đặt lớp để các thao tác trên cùng buổi được đồng bộ.
    $statement = $pdo->prepare(
        "SELECT session_id, status, TIMESTAMPDIFF(SECOND, NOW(), starts_at) AS secondsUntilStart
         FROM class_sessions WHERE session_id = ? FOR UPDATE"
    );
    $statement->execute([$sessionId]);
    $session = $statement->fetch();

    if (!$session) {
        transaction_error($pdo, "Session not found.", 404);
    }

    // Lọc user_id từ session: biết sessionId của người khác không cho phép hủy booking của họ.
    $statement = $pdo->prepare(
        "SELECT booking_id, status FROM bookings
         WHERE user_id = ? AND session_id = ? FOR UPDATE"
    );
    $statement->execute([$_SESSION["user_id"], $sessionId]);
    $booking = $statement->fetch();

    if (!$booking) {
        transaction_error($pdo, "Booking not found.", 404);
    }

    // Từ chối hủy lặp và buổi đã bị gym hủy để giữ nguyên lý do/trạng thái hiện tại.
    if ($booking["status"] !== "booked") {
        transaction_error($pdo, "This booking is already cancelled.", 409);
    }

    if ($session["status"] === "cancelled") {
        transaction_error($pdo, "This session has been cancelled by the gym.", 409);
    }

    // Đổi số giờ quy định sang giây; đúng bằng mốc giới hạn vẫn được hủy vì điều kiện từ chối chỉ là nhỏ hơn.
    if ((int) $session["secondsUntilStart"] < CANCEL_HOURS * 3600) {
        transaction_error($pdo, "Cancel at least " . CANCEL_HOURS . " hours before the session starts.", 409);
    }

    // UPDATE status thay vì DELETE để còn lịch sử và thời điểm hủy; book.php có thể kích hoạt lại cùng hàng
    // sau này.
    // Điều kiện user_id được lặp ở UPDATE để câu ghi cũng ràng buộc đúng chủ booking.
    $statement = $pdo->prepare(
        "UPDATE bookings SET status = 'cancelled', cancelled_at = NOW()
         WHERE booking_id = ? AND user_id = ?"
    );
    $statement->execute([$booking["booking_id"], $_SESSION["user_id"]]);

    $pdo->commit();
    json_response(["message" => "Booking cancelled successfully."]);
} catch (PDOException $exception) {
    transaction_error($pdo, "Unable to cancel this booking. Please try again later.", 500);
}
