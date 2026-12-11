# StoreManagement — quy ước cho mọi phiên và mọi agent

SPA quản lý cửa hàng: Laravel 12 (PHP 8.3) + Sanctum SPA, Vue 3 + Vite + Vue Router 4 + Pinia, giao diện Bulma 0.9. Đang refactor theo [docs/REFACTOR_PLAN.md](docs/REFACTOR_PLAN.md).

## Đọc trước khi làm

1. `docs/PROGRESS.md`: đang ở đợt nào, bước tiếp theo. Đọc đầu mỗi phiên.
2. `docs/API.md`: hợp đồng API, nguồn sự thật duy nhất. Không tự đổi; thấy sai thì báo luồng chính.
3. Phiếu việc của bạn (nếu là agent thực thi): chỉ sửa file phiếu cho phép.
4. `docs/FEATURES.md`: danh sách tính năng cần giữ. Xem giao diện cũ của một màn: `git show f277164:resources/js/components/<Tên>.vue`.

## File chỉ luồng chính được sửa

`routes/api.php`, `routes/web.php`, `bootstrap/app.php`, `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `docs/API.md`, `docs/PROGRESS.md`, `CLAUDE.md`, `app/Http/Resources/UserResource.php`, `app/Http/Controllers/Controller.php`, `app/Models/**`, `database/migrations/**`, `tests/Pest.php`, `phpstan.neon`, `playwright.config.js`, `vite.config.js`, `.github/**`. Cần đổi thì ghi vào báo cáo, luồng chính quyết định.

## Đặt tên

- Mã, tên biến, commit: tiếng Anh. Giao diện: tiếng Anh như ứng dụng cũ. Tài liệu trong `docs/`: tiếng Việt.
- Cột `snake_case`, khóa chính `id`, khóa ngoại `<model>_id`. Tiền là số nguyên VND.
- Route resource dạng kebab-case số nhiều (`/api/product-types`), tham số route là snake_case số ít (`{product_type}`).

## Backend

```
app/Http/Controllers/Api/   controller cho /api/*      (Auth/SessionController cho /login, /logout)
app/Http/Requests/          Store<Model>Request, Update<Model>Request, ...
app/Http/Resources/         <Model>Resource
app/Actions/                nghiệp vụ nhiều bước (CreateInvoice)
app/Policies/               <Model>Policy (tự được Laravel tìm thấy)
app/Models/                 model; Concerns/Searchable cho ?search=
tests/Feature/              test Pest, một file mỗi resource/luồng
```

**Mẫu chuẩn: resource ProductType.** Làm theo y hệt:
`app/Http/Controllers/Api/ProductTypeController.php`, `app/Http/Requests/{Store,Update}ProductTypeRequest.php`, `app/Http/Resources/ProductTypeResource.php`, `app/Policies/ProductTypePolicy.php`, `tests/Feature/ProductTypeTest.php`.

- **Phân quyền:** đọc/xóa dùng `Gate::authorize(...)` trong controller; ghi (store/update) dùng `FormRequest::authorize()` để 403 luôn đến trước 422. Vai trò lấy từ `$user->isAdmin()` / `App\Enums\Role`.
- **Danh sách:** `->search($request->string('search')->toString(), [cột...])->orderByDesc('id')->paginate($this->perPage($request))->withQueryString()`, trả `XResource::collection(...)`.
- **Tạo:** trả `new XResource($model)` (Laravel tự trả 201 cho model vừa tạo).
- **Xóa:** soft delete, `response()->noContent()`. Bị chặn: `abort(409, '...')` hoặc `abort(403, '...')`.
- **Validation:** khóa ngoại dùng `Rule::exists('table', 'id')->withoutTrashed()`. Không dùng `$request->all()`; chỉ dùng `$request->validated()`.
- **Model:** dùng `$fillable`, không dùng `$guarded = []`. `Model::shouldBeStrict()` đang bật ngoài production: eager load quan hệ (`with()`/`load()`) trước khi Resource đọc, nếu không test sẽ ném `LazyLoadingViolationException`.
- **Quan hệ tới bản ghi có thể đã xóa** (sản phẩm, khách hàng, nhân viên của hóa đơn) đã có `withTrashed()` trong model.
- Không tin dữ liệu client cho giá, tổng tiền, `user_id`, `role` của chính mình.

## Frontend

- `<script setup>` cho mọi component. Composition API, không Options API.
- Gọi API **chỉ qua** `resources/js/api/` (một axios instance dùng chung). Component không import axios.
- Router: `meta.requiresAuth`, `meta.role` (`'admin'`), guard toàn cục. Store Pinia: `auth`, `cart`.
- Giữ markup Bulma 0.x của màn cũ (class `columns`, `menu`, `modal-card`, `table is-bordered`, ...). Icon: Font Awesome (`fas fa-...`).
- Tiền hiển thị qua hàm format VND dùng chung, không tự format trong từng màn.

## Test

- Pest, SQLite in-memory, `RefreshDatabase` bật sẵn cho `tests/Feature`.
- Đăng nhập trong test: `actingAsAdmin()` / `actingAsStaff()` (trong `tests/Pest.php`, trả về user).
- Mỗi endpoint có test cho: thành công, lỗi validation, lỗi phân quyền (401 khách, 403 staff khi cần). Test kiểm tra **hành vi** (dữ liệu trong CSDL, JSON trả về), không chỉ mã trạng thái.
- Test luồng hóa đơn đặt trong `tests/Feature/Invoice*Test.php`: CI chạy lại chúng trên MySQL.
- E2E: Playwright trong `tests/e2e/`, chạy với server riêng trên cổng `E2E_PORT` (mặc định 8001; worktree chạy song song thì đặt cổng khác, ví dụ `E2E_PORT=8012 npm run test:e2e`) và CSDL `database/e2e.sqlite` (xem `playwright.config.js`). Tài khoản seed: `admin@example.com` / `password`, `staff@example.com` / `password`.
  - Mọi spec chạy tuần tự trên **cùng một CSDL seed**: không sửa/xóa dữ liệu seed, tự tạo dữ liệu riêng với tên duy nhất, không assert số tuyệt đối có thể bị spec khác làm đổi.
  - Gọi API trong E2E bằng `page.request` sau khi đăng nhập trên `page`: gửi `Accept: application/json`, `X-XSRF-TOKEN` (= `decodeURIComponent` của cookie `XSRF-TOKEN`) **và `Referer` cùng origin** (`http://127.0.0.1:<E2E_PORT>/`) — thiếu `Referer` thì Sanctum không coi request là stateful và trả 401.

## Lệnh kiểm tra (bắt buộc trước khi báo xong)

```bash
php artisan test
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G
npm run build
npm run test:e2e   # từ đợt 3
```

Pint sửa format: `vendor/bin/pint`. Chạy dev: `php artisan serve` và `npm run dev`.

## Ghi tiến độ

- Luồng chính: cập nhật `docs/PROGRESS.md` ở mọi mốc (xem kế hoạch, mục "Ghi tiến độ và tiếp tục khi bị gián đoạn").
- Agent thực thi: ghi `docs/progress/<mã phiếu>.md` trên branch của phiếu (việc đã xong, đang làm, test đã thêm, lệnh kiểm tra gần nhất và kết quả); commit sau mỗi bước xong (commit WIP được phép trên branch phiếu). Nhận lại phiếu bị dừng giữa chừng thì đọc file này trước.
