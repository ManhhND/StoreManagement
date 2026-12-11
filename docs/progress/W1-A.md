# W1-A — Auth và danh mục: tiến độ

Branch: `worktree-agent-a6be2ad7dc6cd8087` (tách từ `refactor/laravel-12` @ `766306d`).

## Đã xong

- [x] Bước 1: `POST /login`, `POST /logout`, `GET /api/user`, `PUT /api/profile`, `PUT /api/profile/password`; `config/sanctum.php` luôn coi host của request hiện tại là stateful (SPA cùng origin).

## Đang làm / còn lại

- [ ] Bước 2: Vendor, Customer
- [ ] Bước 3: Product
- [ ] Bước 4: User

## Test đã thêm

- `tests/Feature/AuthTest.php`, `tests/Feature/ProfileTest.php`

## Lệnh kiểm tra gần nhất

- `php artisan test --testsuite=Feature`: pass
- `vendor/bin/pint --test`: sạch
- `vendor/bin/phpstan analyse --memory-limit=1G`: sạch

## Ghi chú

- `php artisan test` không tham số chạy 0 test và trả exit 0, vì `phpunit.xml` khai báo suite `tests/Unit` mà thư mục này không có trong repo. Dùng `php artisan test --testsuite=Feature` (báo luồng chính).
