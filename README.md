# StoreManagement

SPA quản lý cửa hàng bán lẻ: bán hàng tại quầy, sản phẩm, loại sản phẩm, nhà cung cấp, khách hàng, nhân viên, hóa đơn, dashboard doanh thu. Tiền là VND (số nguyên).

- **Backend:** Laravel 12 (PHP 8.3), Sanctum SPA (cookie phiên, không dùng token), Pest, Larastan, Pint.
- **Frontend:** Vue 3 (`<script setup>`), Vite 6, Vue Router 4, Pinia, Bulma 0.9, Font Awesome.
- **Test:** Pest (SQLite in-memory; luồng hóa đơn chạy lại trên MySQL ở CI), Vitest, Playwright.

Tài liệu khác: [CLAUDE.md](CLAUDE.md) (quy ước mã), [docs/API.md](docs/API.md) (hợp đồng API), [docs/FEATURES.md](docs/FEATURES.md) (danh sách tính năng), [docs/REFACTOR_PLAN.md](docs/REFACTOR_PLAN.md) và [docs/PROGRESS.md](docs/PROGRESS.md) (lịch sử refactor từ Laravel 5.6 / Vue 2).

## Yêu cầu

- PHP 8.3 với `pdo_sqlite` (và `pdo_mysql` nếu dùng MySQL), Composer 2
- Node 20.12+ và npm

## Cài đặt

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
```

Mặc định dùng SQLite (`database/database.sqlite`). Dùng MySQL: sửa các biến `DB_*` trong `.env` (có mẫu bị comment sẵn) rồi chạy lại `php artisan migrate --seed`.

### Tài khoản seed

Seeder đọc tài khoản từ `.env` (`SEED_ADMIN_*`, `SEED_STAFF_*`) và báo lỗi nếu thiếu email/mật khẩu admin. Với `.env.example`:

| Vai trò | Email | Mật khẩu |
|---|---|---|
| admin | `admin@example.com` | `password` |
| staff | `staff@example.com` | `password` |

Ngoài production, seeder thêm tài khoản staff và dữ liệu demo (3 loại sản phẩm, 2 nhà cung cấp, 6 sản phẩm, 2 khách hàng). Ở production chỉ tạo admin: **đổi `SEED_ADMIN_PASSWORD` trước khi seed**.

## Chạy khi phát triển

Hai terminal:

```bash
php artisan serve
```

```bash
npm run dev
```

Mở http://localhost:8000. Nếu đổi host/cổng, thêm nó vào `SANCTUM_STATEFUL_DOMAINS` và đặt `APP_URL` tương ứng, nếu không API sẽ trả 401.

Build cho production: `npm run build` (sinh `public/build`; xóa `public/hot` nếu còn sót từ `npm run dev`).

### Cấu hình riêng của ứng dụng (`.env`)

| Biến | Mặc định | Ý nghĩa |
|---|---|---|
| `APP_TIMEZONE` | `Asia/Ho_Chi_Minh` | Múi giờ tính "hôm nay" cho dashboard và ngày hóa đơn |
| `STORE_LOW_STOCK_THRESHOLD` | `5` | Tồn kho ≤ ngưỡng này là "sắp hết hàng" |
| `STORE_LOGIN_ATTEMPTS_PER_MINUTE` | `5` | Số lần đăng nhập mỗi phút cho mỗi email + IP |

## Phân quyền

- **admin:** toàn quyền, gồm quản lý nhân viên và xem mọi hóa đơn.
- **staff:** bán hàng; xem danh mục; thêm/sửa khách hàng (không xóa); chỉ thấy hóa đơn của mình.
- Không xóa được chính mình, không xóa/hạ quyền admin cuối cùng. Không xóa được loại sản phẩm / nhà cung cấp còn sản phẩm (409). Xóa là xóa mềm; hóa đơn cũ vẫn hiện tên sản phẩm/khách đã xóa.

## Kiến trúc

```
app/Http/Controllers/Api/     controller cho /api/* (Auth/SessionController cho /login, /logout)
app/Http/Requests/            validation + phân quyền khi ghi
app/Http/Resources/           định dạng JSON trả về
app/Actions/CreateInvoice.php tạo hóa đơn: transaction, khóa dòng sản phẩm, tính tiền ở server, trừ tồn kho
app/Policies/                 phân quyền đọc/xóa
app/Models/                   model; Concerns/Searchable cho ?search=
routes/api.php, routes/web.php
resources/js/api/             mọi lời gọi API (một axios instance; CSRF, 401/419/403/409 xử lý tập trung)
resources/js/router/          route + guard (requiresAuth, role)
resources/js/stores/          Pinia: auth, cart (giỏ hàng màn Bán hàng, lưu theo người dùng)
resources/js/pages/           một file mỗi màn; components/ dùng chung (DataTable, FormModal, ...)
tests/Feature/                Pest, một file mỗi resource/luồng
tests/e2e/                    Playwright
```

Danh sách có phân trang (`data` / `links` / `meta`, `?per_page=` 1–100) và tìm kiếm `?search=`. Hóa đơn chỉ gửi `customer_id`, `discount`, `note` và `items[{product_id, quantity}]`; giá và tổng do server tính. Chi tiết từng endpoint: [docs/API.md](docs/API.md).

## Kiểm tra

```bash
php artisan test
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
npm run build
npm run test:unit
npm run test:e2e
```

`npm run test:e2e` tự dựng một server riêng (CSDL `database/e2e.sqlite`, seed lại mỗi lần) trên cổng `E2E_PORT` (mặc định 8001). Lần đầu cần `npx playwright install chromium`.

Chạy test trên MySQL: đặt `DB_CONNECTION=mysql` và các biến `DB_*` trỏ tới một CSDL test rỗng khi gọi `php artisan test`. CI ([.github/workflows/ci.yml](.github/workflows/ci.yml)) chạy lint, test SQLite, test MySQL, build + Vitest và E2E.
