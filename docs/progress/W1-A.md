# W1-A — Auth và danh mục: tiến độ

Branch: `worktree-agent-a6be2ad7dc6cd8087` (tách từ `refactor/laravel-12` @ `766306d`).

## Trạng thái: xong, chờ review

## Đã xong

- [x] Bước 1: `POST /login`, `POST /logout`, `GET /api/user`, `PUT /api/profile`, `PUT /api/profile/password`; `config/sanctum.php` luôn coi host của request hiện tại là stateful (SPA cùng origin).
- [x] Bước 2: CRUD Vendor (409 khi còn sản phẩm chưa xóa), Customer (staff tạo/sửa, chỉ admin xóa, không 409).
- [x] Bước 3: CRUD Product (eager load `productType`, `vendor`; khóa ngoại phải chưa xóa; không 409 khi xóa).
- [x] Bước 4: CRUD User (chỉ admin; tự xóa → 403; xóa/hạ quyền admin cuối cùng → 409, khóa dòng admin trong transaction; mật khẩu trống khi sửa thì giữ nguyên).

## Test đã thêm (160 test, tổng suite 179)

- `tests/Feature/AuthTest.php` (22): đăng nhập, cookie phiên thật qua Sanctum stateful, chống session fixation, remember, 422 sai mật khẩu / email lạ / tài khoản đã xóa, validation, 429 sau 5 lần, logout hủy phiên (id cũ không dùng lại được), đổi mật khẩu vẫn giữ phiên, `/api/user`.
- `tests/Feature/ProfileTest.php` (18)
- `tests/Feature/VendorTest.php` (21)
- `tests/Feature/CustomerTest.php` (24)
- `tests/Feature/ProductTest.php` (31)
- `tests/Feature/UserTest.php` (44)

## Lệnh kiểm tra gần nhất

- `php artisan test --testsuite=Feature`: 179 pass (848 assertions)
- `vendor/bin/pint --test`: sạch
- `vendor/bin/phpstan analyse --memory-limit=1G`: sạch
- Chưa chạy trên MySQL (container `sm-mysql` dùng chung với phiếu song song).

## Ghi chú cho luồng chính

- `php artisan test` không tham số chạy 0 test và trả exit 0, vì `phpunit.xml` khai báo suite `tests/Unit` mà thư mục này không có trong repo (git không giữ thư mục rỗng). Cần thêm `tests/Unit/.gitkeep` hoặc bỏ suite Unit khỏi `phpunit.xml`; kiểm tra cả lệnh test trong CI.
- `ProfileController` và `SessionController::store` ép mã 200: `UserResource` của một model vừa tạo trong cùng vòng đời (ví dụ user tạo bằng factory trong test rồi `actingAs`) sẽ tự trả 201.
- Xóa admin cuối cùng (409) chỉ xảy ra khi có request đồng thời (người xóa luôn là admin khác, hoặc chính mình → 403). Test mô phỏng bằng cách xóa mềm admin đang đăng nhập trước khi gọi API.
