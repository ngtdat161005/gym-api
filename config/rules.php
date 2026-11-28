<?php
/*
 * BƯỚC 2 — Quy tắc nghiệp vụ gom một chỗ (demo đổi số ở đây là xong)
 *   define("CANCEL_HOURS", 2);   // hủy trước giờ bắt đầu ít nhất 2 tiếng
 *   define("SESSION_HOURS", 2);  // mỗi buổi dài 2 tiếng
 *   define("PASSWORD_MIN", 8);   // độ dài mật khẩu tối thiểu
 * Docs: https://www.php.net/manual/en/function.define.php
 */

define("CANCEL_HOURS", 2);
define("SESSION_HOURS", 2); 
define("PASSWORD_MIN", 8);
define("SESSION_PERIODS", [ // Phải khớp src/utils/schedulePeriods.js
    "morning" => [
        "start" => "07:00",
        "end" => "12:00"
    ],
    "afternoon" => [
        "start" => "12:00",
        "end" => "18:00"
    ],
    "evening" => [
        "start" => "18:00",
        "end" => "22:00"
    ]
]);
define("FACILITIES", ["district-1", "district-7", "thu-duc"]);
