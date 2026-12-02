<?php
/*
 * GHI CHÚ HỌC TẬP
 * Mục đích: đọc và lưu buổi tập cho Admin; có thể dùng cấu trúc kiểm tra này để học các endpoint quản trị
 * khác.
 * Được gọi bởi: ScheduleProvider.jsx qua GET để tải lịch và POST để thêm/sửa buổi.
 * Kết quả: GET trả mảng session; POST trả message/id/endTime, hoặc số lượng và các ngày đã tạo/bỏ qua khi
 * thêm.
 * Phụ thuộc: helpers.php/rules.php, $pdo; fitness_classes, trainers, class_sessions và bookings.
 */

/*
 * BƯỚC 15 — require_admin()
 *   GET ?from=&to= -> buổi tập + capacity + bookedCount
 *   POST {id?, classId, trainerId, date, startTime, capacity, status}: id rỗng = thêm, có id = sửa
 *   Validate lại MỌI luật của SessionDialog.jsx: đúng SESSION_HOURS, trong 1 khung giờ,
 *   capacity >= 1, lớp/HLV tồn tại, không tạo trong quá khứ, capacity >= bookedCount
 */

require __DIR__ . "/../includes/helpers.php";
// Kiểm tra quyền ở server trước khi xử lý phương thức; ẩn nút hoặc chặn route React không ngăn người khác gọi
// API trực tiếp.
require_admin();

$method = $_SERVER["REQUEST_METHOD"];

if ($method !== "GET" && $method !== "POST") {
    header("Allow: GET, POST");
    json_response(["message" => "Method not allowed."], 405);
}

if ($method === "GET") {
    $from = null;
    $to = null;

    if (isset($_GET["from"]) && $_GET["from"] !== "") {
        $from = valid_date($_GET["from"], "from");
    }

    if (isset($_GET["to"]) && $_GET["to"] !== "") {
        $to = valid_date($_GET["to"], "to");
    }

    if ($from !== null && $to !== null && $from > $to) {
        json_response(["message" => "from must not be later than to."], 400);
    }

    try {
        $sql = "SELECT s.session_id AS id, s.class_id AS classId, s.trainer_id AS trainerId, s.facility,
                       DATE_FORMAT(s.starts_at, '%Y-%m-%d') AS date,
                       DATE_FORMAT(s.starts_at, '%H:%i') AS startTime,
                       DATE_FORMAT(s.ends_at, '%H:%i') AS endTime, s.capacity, s.status,
                       c.name AS className, t.full_name AS trainerName,
                       (SELECT COUNT(*) FROM bookings b
                        WHERE b.session_id = s.session_id AND b.status = 'booked') AS bookedCount
                FROM class_sessions s
                JOIN fitness_classes c ON c.class_id = s.class_id
                JOIN trainers t ON t.trainer_id = s.trainer_id WHERE 1 = 1";
        $parameters = [];

        if ($from !== null) {
            $sql .= " AND s.starts_at >= ?";
            $parameters[] = $from->format("Y-m-d");
        }

        // Dùng mốc đầu ngày kế tiếp và dấu < để lấy trọn ngày to, kể cả các buổi diễn ra buổi tối.
        if ($to !== null) {
            $sql .= " AND s.starts_at < ?";
            $parameters[] = $to->modify("+1 day")->format("Y-m-d");
        }

        $sql .= " ORDER BY s.starts_at, s.session_id";
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        $sessions = $statement->fetchAll();

        foreach ($sessions as &$session) {
            $session["id"] = (int) $session["id"];
            $session["classId"] = (int) $session["classId"];
            $session["trainerId"] = (int) $session["trainerId"];
            $session["capacity"] = (int) $session["capacity"];
            $session["bookedCount"] = (int) $session["bookedCount"];
        }
        unset($session);

        json_response($sessions);
    } catch (PDOException $exception) {
        json_response(["message" => "Unable to load sessions."], 500);
    }
}

// Phải kiểm tra lại dữ liệu tại PHP dù SessionDialog đã giới hạn ô nhập: request có thể được tự tạo ngoài
// giao diện.
// Trình tự mẫu: quyền/phương thức -> đầu vào -> dữ liệu liên quan -> transaction -> ghi -> JSON.
$data = read_json();
$id = null;

if (isset($data["id"]) && $data["id"] !== "") {
    $id = positive_id($data["id"], "id");
}

$classId = positive_id($data["classId"] ?? null, "classId");
$trainerId = positive_id($data["trainerId"] ?? null, "trainerId");
$capacity = positive_id($data["capacity"] ?? null, "capacity");
$date = valid_date($data["date"] ?? null, "date")->format("Y-m-d");
$startTime = text_field($data, "startTime", 8);
$status = text_field($data, "status", 20);
$repeatMonth = $data["repeatMonth"] ?? false;
$facility = text_field($data, "facility", 20);

if (!in_array($facility, FACILITIES, true)) {
    json_response(["message" => "Choose a valid gym location."], 400);
}

if (!is_bool($repeatMonth)) {
    json_response(["message" => "repeatMonth must be true or false."], 400);
}

// Lặp tháng chỉ áp dụng khi tạo mới; cập nhật một buổi không tự trở thành thao tác sửa hàng loạt.
if ($id !== null && $repeatMonth) {
    json_response(["message" => "Monthly creation is only available for new sessions."], 400);
}

// Chỉ nhận giờ tròn; thời điểm kết thúc được server tính từ SESSION_HOURS, không lấy endTime do client tự
// gửi.
if (!preg_match('/^(?:[01][0-9]|2[0-3]):00(?::00)?$/', $startTime)) {
    json_response(["message" => "Start time must be a whole hour, such as 07:00 or 08:00."], 400);
}

if (!in_array($status, ["scheduled", "cancelled"], true)) {
    json_response(["message" => "status must be scheduled or cancelled."], 400);
}

$startTime = substr($startTime, 0, 5);
$startsAt = new DateTimeImmutable($date . " " . $startTime . ":00");
$endsAt = $startsAt->modify("+" . SESSION_HOURS . " hours");
$validPeriod = false;

// Cả buổi phải nằm trọn trong một khung sáng/trưa/tối và cùng ngày; kiểm tra đầu giờ riêng lẻ chưa đủ.
foreach (SESSION_PERIODS as $period) {
    if ($startsAt->format("Y-m-d") === $endsAt->format("Y-m-d") &&
        $startsAt->format("H:i") >= $period["start"] &&
        $endsAt->format("H:i") <= $period["end"]) {
        $validPeriod = true;
        break;
    }
}

if (!$validPeriod) {
    json_response(["message" => "The full " . SESSION_HOURS . "-hour session must stay within one time period."], 400);
}

try {
    $statement = $pdo->prepare("SELECT class_id FROM fitness_classes WHERE class_id = ?");
    $statement->execute([$classId]);

    if (!$statement->fetch()) {
        json_response(["message" => "Class not found."], 404);
    }

    $pdo->beginTransaction();
    // Khóa dòng HLV làm điểm đồng bộ cho các lần ghi cùng HLV, kể cả khi chưa tồn tại session để khóa.
    // Các lượt tạo cùng HLV sẽ lần lượt kiểm tra trùng rồi ghi; file này không kiểm tra mọi trường hợp chồng
    // giờ.
    $statement = $pdo->prepare("SELECT trainer_id FROM trainers WHERE trainer_id = ? FOR UPDATE");
    $statement->execute([$trainerId]);

    if (!$statement->fetch()) {
        transaction_error($pdo, "Trainer not found.", 404);
    }

    $existing = null;
    $bookedCount = 0;

    if ($id !== null) {
        $statement = $pdo->prepare("SELECT starts_at FROM class_sessions WHERE session_id = ? FOR UPDATE");
        $statement->execute([$id]);
        $existing = $statement->fetch();

        if (!$existing) {
            transaction_error($pdo, "Session not found.", 404);
        }

        $statement = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE session_id = ? AND status = 'booked'");
        $statement->execute([$id]);
        $bookedCount = (int) $statement->fetchColumn();
    }

    $now = new DateTimeImmutable();
    if (!$repeatMonth && $startsAt <= $now &&
        ($existing === null || $startsAt->format("Y-m-d H:i:s") !== $existing["starts_at"])) {
        transaction_error($pdo, "A session cannot be created or moved into the past.", 400);
    }

    // Khi sửa sức chứa, không được giảm xuống dưới số booking còn hiệu lực; booking đã hủy không được tính.
    if ($capacity < $bookedCount) {
        transaction_error($pdo, "Capacity cannot be lower than the number of booked members.", 409);
    }

    if ($id !== null) {
        $statement = $pdo->prepare(
            "UPDATE class_sessions SET class_id = ?, trainer_id = ?, starts_at = ?,
                    ends_at = ?, capacity = ?, status = ?, facility = ? WHERE session_id = ?"
        );
        $statement->execute([
            $classId, $trainerId, $startsAt->format("Y-m-d H:i:s"),
            $endsAt->format("Y-m-d H:i:s"), $capacity, $status, $facility, $id
        ]);
        $responseStatus = 200;
    } else {
        $dates = [$startsAt];
        // Quét cả tháng để lấy cùng thứ, giữ giờ ban đầu và chỉ chọn thời điểm > $now; ngày đã qua sẽ không
        // được tạo.
        if ($repeatMonth) {
            $dates = [];
            $day = $startsAt->modify("first day of this month");
            while ($day->format("Y-m") === $startsAt->format("Y-m")) {
                if ($day->format("N") === $startsAt->format("N") && $day > $now) {
                    $dates[] = $day;
                }
                $day = $day->modify("+1 day");
            }
        }

        if (count($dates) === 0) {
            transaction_error($pdo, "There are no future sessions for this weekday and time in the selected month.", 400);
        }

        $findDuplicate = $pdo->prepare(
            "SELECT session_id FROM class_sessions
             WHERE class_id = ? AND trainer_id = ? AND starts_at = ? AND ends_at = ? FOR UPDATE"
        );
        $insert = $pdo->prepare(
            "INSERT INTO class_sessions (class_id, trainer_id, starts_at, ends_at, capacity, status, facility)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $createdDates = [];
        $skippedDates = [];
        foreach ($dates as $day) {
            $end = $day->modify("+" . SESSION_HOURS . " hours");
            $findDuplicate->execute([
                $classId, $trainerId, $day->format("Y-m-d H:i:s"), $end->format("Y-m-d H:i:s")
            ]);
            // Trùng ở đây là cùng class_id, trainer_id, starts_at và ends_at theo câu SELECT phía trên.
            // Bỏ qua ngày trùng và lưu skippedDates thay vì làm hỏng cả lần tạo tháng; SQL không so
            // facility/status khi nhận diện trùng.
            if ($findDuplicate->fetch()) {
                $skippedDates[] = $day->format("Y-m-d");
                continue;
            }
            $insert->execute([
                $classId, $trainerId, $day->format("Y-m-d H:i:s"),
                $end->format("Y-m-d H:i:s"), $capacity, $status, $facility
            ]);
            // Giữ ID của buổi đầu tiên được tạo làm id trả về; các ngày còn lại được liệt kê trong
            // createdDates.
            if ($id === null) $id = (int) $pdo->lastInsertId();
            $createdDates[] = $day->format("Y-m-d");
        }
        // Commit cả nhóm trước khi trả kết quả; 201 nếu tạo được ít nhất một buổi, 200 nếu toàn bộ ngày đã
        // tồn tại.
        $pdo->commit();
        json_response([
            "message" => "Session creation completed.", "id" => $id,
            "endTime" => $endsAt->format("H:i"),
            "createdCount" => count($createdDates), "skippedCount" => count($skippedDates),
            "createdDates" => $createdDates, "skippedDates" => $skippedDates
        ], count($createdDates) > 0 ? 201 : 200);
    }

    $pdo->commit();
    json_response([
        "message" => "Session saved successfully.", "id" => $id,
        "endTime" => $endsAt->format("H:i")
    ], $responseStatus);
} catch (PDOException $exception) {
    if ($exception->getCode() === "23000") {
        transaction_error($pdo, "The selected class or trainer is no longer available.", 409);
    }

    transaction_error($pdo, "Unable to save this session. Please try again later.", 500);
}
