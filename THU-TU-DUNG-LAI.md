# Thứ tự dựng lại backend

Mục tiêu: tự viết lại phần lõi và giải thích được mỗi lần React gửi request, PHP kiểm tra gì trước khi ghi DB.
Đây là tài liệu học trên nhánh `study-notes`; không thay thế hoặc ghi đè bài đang chạy trên `main`.
Các comment `BƯỚC ...` cũ được giữ nguyên; phần `GHI CHÚ HỌC TẬP` mô tả code hiện tại đã hoàn thành.

## Chuẩn bị nơi thực hành

- Thực hành trong bản sao riêng, dùng database mẫu riêng. Import lại SQL có DROP TABLE, nên phải sao lưu dữ liệu cần giữ.
- Bật Apache và MySQL của XAMPP. API local bên dưới dùng gốc `http://localhost/gym-api`.
- Đọc `database/gym_fitness.sql` trong repo frontend để biết 8 bảng, FK và UNIQUE trước khi viết truy vấn.
- Với request POST, chọn raw JSON và `Content-Type: application/json` trong Postman hoặc công cụ tương đương.
- Giữ cookie của lần login cho các request bảo vệ. Không đưa mật khẩu thật vào ảnh chụp hoặc commit.
- Các ID, ngày và dữ liệu bên dưới là mẫu cấu trúc; thay bằng dữ liệu hợp lệ trong database thực hành.

## 1. config/db.php: chỉ kết nối

Đọc `config/db.example.php`, rồi tạo `db.php` riêng với host/cổng/database/user/mật khẩu của máy mình.
File này tạo `$pdo`; không echo thông tin kết nối và không đưa file chứa mật khẩu lên GitHub.
Đọc `config/rules.php` để biết PASSWORD_MIN, CANCEL_HOURS, SESSION_HOURS, SESSION_PERIODS và FACILITIES.

**Tự kiểm tra:** tại thư mục backend, chạy phép đọc không sửa dữ liệu:

```powershell
& 'D:\New folder\php\php.exe' -r 'require "config/db.php"; echo $pdo->query("SELECT 1")->fetchColumn();'
```

Kết quả là `1`, không phải JSON vì đây là file kết nối nội bộ, chưa phải endpoint HTTP.

## 2. includes/helpers.php: cách mọi endpoint trả lời

Viết lần lượt phần session/cookie, nạp rules/db, json_response, read_json, kiểm tra quyền/phương thức,
kiểm tra trường đầu vào, rồi transaction_error. Phải hiểu vì sao json_response có exit.
Không dùng `$_POST` để đọc raw JSON; body không rỗng nhưng sai Content-Type sẽ bị trả 415.

**Tự kiểm tra:** chạy tại thư mục backend:

```powershell
& 'D:\New folder\php\php.exe' -r 'require "includes/helpers.php"; json_response(["message" => "helpers ready"]);'
```

Kỳ vọng `{"message":"helpers ready"}`. Sau bước 3, kiểm tra thêm POST login với body JSON nhưng
Content-Type `text/plain`: HTTP 415, `{"message":"Use Content-Type: application/json."}`.
Với Content-Type đúng nhưng JSON hỏng: HTTP 400, `{"message":"Invalid JSON request body."}`.

## 3. auth/register.php → login.php → me.php → logout.php

Viết đăng ký trước để có tài khoản, sau đó xác thực mật khẩu, đọc session và đăng xuất.
Đăng ký chỉ tạo role member, không tự đăng nhập hoặc tự cấp membership.

| Request cần gửi | Kết quả mong đợi |
| --- | --- |
| POST `/auth/register.php` với fullName, email mới, password hợp lệ, phone tùy chọn | 201 `{"message":"Account created successfully."}` |
| Đăng ký lại cùng email | 409 `{"message":"This email is already registered."}` |
| POST `/auth/login.php` với email/mật khẩu đúng | 200 `{"user":{"id":2,"name":"...","email":"...","role":"member"}}`; có cookie session |
| Email sai hoặc mật khẩu sai | 401 `{"message":"Incorrect email or password."}` cho cả hai trường hợp |
| GET `/auth/me.php` với cookie sau login | 200 `{ "user": { ... } }`, role được đọc lại từ DB và đồng bộ vào session |
| POST `/auth/logout.php` với body `{}` | 200 `{"message":"Logged out successfully."}` |
| GET `/auth/me.php` sau logout | 200 `{"user":null}` |

Body đăng ký để tự thay thông tin thực hành:

```json
{
  "fullName": "Nguoi Hoc",
  "email": "practice@example.test",
  "password": "<mật khẩu thực hành hợp lệ>",
  "phone": "0901234567"
}
```

ID 2 ở bảng trên minh họa cấu trúc; tài khoản vừa tạo sẽ có ID do DB cấp.
Tự giải thích được session fixation, session_regenerate_id(true), và vì sao JSON không chứa password_hash.

## 4. Các public endpoint: đọc dữ liệu trước khi ghi

Viết plans, categories, classes, trainers rồi sessions. Dùng AS để tên trường SQL khớp tên React cần;
đổi kiểu số/boolean trước khi trả JSON. Các endpoint này không yêu cầu đăng nhập.

| URL mở trực tiếp bằng GET | JSON mong đợi |
| --- | --- |
| `/public/plans.php` | Mảng gói: id, tier, description, durationMonths, price, canBookClasses; SQL mẫu có 6 gói |
| `/public/categories.php` | Mảng danh mục, mỗi phần tử có id/name |
| `/public/classes.php` | Mảng lớp với id/name/description và danh sách trainers |
| `/public/trainers.php` | Mảng thông tin HLV để trang Classes hiển thị |
| `/public/sessions.php?month=2026-12` | Mảng buổi trong tháng; mỗi buổi có id/classId/trainerId/date/startTime/endTime/status/facility |

Public sessions không trả capacity hoặc số chỗ còn lại. Đổi month sai thành `2026-99` phải trả 400
với message `month must use YYYY-MM.`. Mảng rỗng vẫn là kết quả hợp lệ khi bộ lọc không có dữ liệu.

## 5. member/book.php → cancel.php: transaction và quyền sở hữu

Trước khi viết, chọn một session còn trong tương lai và tài khoản Member có Diamond/VIP bao phủ ngày đó.
Đọc cấu trúc My Membership và booking-status để phân biệt trạng thái hiển thị với quyết định ghi cuối cùng.

```json
{ "sessionId": 8 }
```

Số 8 chỉ là ví dụ; chọn ID đúng với database và thời điểm thực hành.

| Request / điều kiện | Kết quả mong đợi |
| --- | --- |
| POST `/member/book.php` chưa login | 401 `{"message":"Please log in to continue."}` |
| Login bằng Admin rồi gọi book | 403 `{"message":"This action is only available to members."}` |
| Member không có gói bao phủ ngày session | 403, message về active membership valid on the session date |
| Member có Gold hợp lệ | 403 `{"message":"Your membership does not include group classes."}` |
| Đủ mọi điều kiện và còn chỗ | 201 `{"message":"Class booked successfully.","bookingId":123}`; ID là minh họa |
| Gọi lại khi booking còn booked | 409 `{"message":"You have already booked this session."}` |
| POST `/member/cancel.php` với booking của mình, còn ít nhất 2 giờ | 200 `{"message":"Booking cancelled successfully."}` |
| Hủy lại booking vừa hủy | 409 `{"message":"This booking is already cancelled."}` |

Tự giải thích thứ tự khóa session → membership/booking, vì sao chỉ đếm status booked và vì sao đặt lại
UPDATE hàng cancelled. Nếu làm thử tranh chỗ cuối, dùng hai phiên đăng nhập độc lập và database thực hành;
kiểm tra cả HTTP response lẫn số hàng booked trong DB. Không kết luận chống vượt chỗ chỉ từ một response 201.

## 6. admin/sessions.php: khuôn xử lý API quản trị

Đọc theo hai đường GET và POST. Các bước lặp lại giữa endpoint quản trị là quyền → phương thức → validation
→ kiểm tra dữ liệu liên quan → transaction/SQL → JSON. sessions.php không có DELETE hàng;
đổi status sang cancelled là hủy buổi, không phải xóa vật lý.

- Guest GET `/admin/sessions.php`: 401; Member GET cùng URL: 403.
- Admin GET `/admin/sessions.php?from=2026-12-01&to=2026-12-31`: 200, mảng buổi có thêm capacity/bookedCount.
- Admin POST body dưới đây sau khi thay ngày bằng ngày tương lai, ID lớp/HLV bằng ID thực tế:

```json
{
  "classId": 1,
  "trainerId": 1,
  "date": "<YYYY-MM-DD trong tương lai>",
  "startTime": "07:00",
  "capacity": 20,
  "status": "scheduled",
  "facility": "district-1",
  "repeatMonth": false
}
```

Tạo mới thành công trả 201 với `message: "Session creation completed."`, id, endTime, createdCount,
skippedCount, createdDates và skippedDates. Sửa bằng id trả 200 với `message: "Session saved successfully."`.
Đổi startTime thành `07:30` phải trả 400 về giờ tròn. Dù sửa request bằng tay, server vẫn tính buổi dài 2 giờ.

Với repeatMonth=true, dùng một lớp/HLV/giờ thử riêng: lần đầu tạo các ngày cùng thứ còn trong tương lai;
gửi lại cùng bộ dữ liệu phải bỏ qua ngày trùng. Nếu không tạo thêm được ngày nào vì đều trùng, trả 200,
createdCount=0, skippedCount là số ngày trùng. Đây là trùng theo class/trainer/start/end, không phải mọi kiểu chồng giờ.

**Kiểm tra cuối:** php -l cho file vừa viết; sau đó gửi request thật và xem cả status, JSON, cookie và dữ liệu DB.
php -l chỉ chứng minh cú pháp, không chứng minh nghiệp vụ chạy đúng. Dọn các dữ liệu thực hành có thể nhận diện.

## Bài tập cuối: tự viết lại member/cancel.php từ file rỗng

Làm trong bản sao thực hành, không xóa file đang nộp. Dùng member/book.php làm mẫu cấu trúc,
nhưng tự viết lại cancel.php mà không nhìn lời giải của file cancel cũ:

1. Require helpers, bắt buộc Member và POST, đọc/kiểm tra sessionId.
2. Mở transaction; khóa session rồi booking thuộc chính user trong session.
3. Phân biệt session không có, booking không có, đã hủy và buổi bị gym hủy.
4. Lấy thời gian còn lại bằng TIMESTAMPDIFF với NOW() của DB và áp dụng CANCEL_HOURS.
5. UPDATE status/cancelled_at, commit rồi trả JSON; mọi lỗi trong transaction phải rollback.
6. Tự gửi các request để chứng minh 401, 403, 404, 409 và 200; xác nhận hàng vẫn còn trong DB sau khi hủy.
