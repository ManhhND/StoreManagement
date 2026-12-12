# Kế hoạch refactor StoreManagement

**Giữ nguyên:** ứng dụng vẫn là SPA quản lý cửa hàng với các màn Đăng nhập, Dashboard, Bán hàng (POS), Sản phẩm, Loại sản phẩm, Nhà cung cấp, Khách hàng, Nhân viên, Hóa đơn và Hồ sơ. Giao diện vẫn dùng Bulma, tiền vẫn hiển thị theo VND.

**Thay đổi:** nền tảng kỹ thuật, cấu trúc mã, bảo mật, và luồng bán hàng cho đúng.

## Hướng đi

**Dựng khung Laravel mới rồi chuyển từng phần nghiệp vụ sang**, không nâng cấp lần lượt 5.6 → 6 → … → 12. Lý do: phần PHP nghiệp vụ (model và controller) chỉ khoảng 600 dòng và gần như phải viết lại hết, còn đi qua 6 bản nâng cấp thì tốn công mà không giữ được gì có giá trị. Môi trường dev cần PHP 8.3+, Composer 2 và Node 20+.

| | Hiện tại | Sau refactor |
|---|---|---|
| Backend | Laravel 5.6, PHP 7.1 | Laravel 12, PHP 8.3 |
| Đăng nhập | tymon/jwt-auth RC, token lưu trong `localStorage` | **Laravel Sanctum** cho SPA (cookie phiên + CSRF) |
| API | `web.php`, route kiểu `/addProduct` | `routes/api.php` theo REST (`apiResource`) |
| Frontend | Vue 2, Laravel Mix | **Vue 3 + Vite**, Vue Router 4, Pinia |
| CSDL | Không có khóa ngoại, khóa chính đặt tên riêng | Khóa chính `id`, khóa ngoại thật, tiền lưu số nguyên, soft delete cho danh mục |
| Test | Chỉ có test mẫu | Pest/PHPUnit trên SQLite in-memory, thêm job MySQL cho luồng hóa đơn; Playwright E2E cho màn Bán hàng; CI |

**Giả định:** chưa có dữ liệu thật cần giữ. Nếu có, phải viết thêm script chuyển dữ liệu từ schema cũ sang.

## Các giai đoạn

Mỗi giai đoạn là một hoặc vài commit, chạy và test được độc lập, làm trên branch riêng. Xong mỗi giai đoạn phải cập nhật `docs/PROGRESS.md` (xem mục "Ghi tiến độ và tiếp tục khi bị gián đoạn").

### Giai đoạn 0: Chuẩn bị

- Tạo branch `refactor/laravel-12` và ghi lại danh sách tính năng hiện có làm chuẩn để đối chiếu.
- Chốt quy ước: tiếng Anh cho mã, tiếng Việt hoặc Anh cho giao diện.
- **Các quyết định nghiệp vụ đã chốt** (phần sau của kế hoạch dựa vào đây; muốn đổi thì sửa ở đây trước):
  - **Phân quyền:** có, hai vai trò `admin` và `staff`.
  - **Khách lẻ:** hóa đơn được phép không có khách hàng (`customer_id` để trống).
  - **Xem hóa đơn:** admin xem mọi hóa đơn, nhân viên chỉ xem hóa đơn do mình lập.
  - **Xóa dữ liệu:** mọi bảng danh mục (products, product_types, vendors, customers, users) dùng soft delete, để hóa đơn cũ vẫn hiển thị đủ thông tin. Loại sản phẩm và nhà cung cấp còn sản phẩm đang hoạt động thì không xóa được (409). Admin không tự xóa mình (403) và không xóa hoặc hạ quyền admin cuối cùng (409).
  - **Bulma:** giữ dòng 0.x (hiện là 0.5.1 qua CDN), cài `bulma@0.9` qua npm và so giao diện từng màn. Không lên Bulma 1.x trong lần refactor này vì markup và biến đã thay đổi.
  - **Dashboard:** nằm trong phạm vi, endpoint khai báo từ đợt 0.
  - **Khách hàng ở màn Bán hàng:** nhân viên được thêm và sửa khách hàng (màn Bán hàng cũ có sẵn nút thêm/sửa khách), nhưng không được xóa. Các danh mục khác nhân viên chỉ xem.
  - **Ngôn ngữ giao diện:** tiếng Anh như ứng dụng cũ; thông báo lỗi API cũng tiếng Anh.

### Giai đoạn 1: Khung dự án

- Cài Laravel 12 mới. Giữ `.git`, xóa mã cũ (kể cả `ExampleComponent.vue` và hai hệ đăng nhập cũ).
- Cấu hình `.env.example`: MySQL cho production, SQLite cho dev và test.
- Thêm Laravel Pint (format code), Pest, Larastan (phân tích tĩnh), Playwright, cùng một workflow GitHub Actions chạy lint và test. Workflow có hai job test backend: SQLite (toàn bộ test) và MySQL (ít nhất các test Invoice).

### Giai đoạn 2: CSDL và Model

Bảng mới, tiền lưu kiểu integer vì VND không có phần thập phân:

```
users          id, name, email, password, role(admin|staff), deleted_at
product_types  id, name, description, deleted_at
vendors        id, name, address, phone, deleted_at
customers      id, name, address, phone, email, deleted_at
products       id, name, product_type_id→, vendor_id→, price, stock, deleted_at
invoices       id, user_id→, customer_id→ (nullable), subtotal, discount, total, note, created_at
invoice_items  id, invoice_id→, product_id→, quantity, unit_price, line_total
```

- Khai báo đầy đủ khóa ngoại và index cho các cột hay tìm kiếm (`name`, `phone`). `invoice_items → invoices` dùng `cascadeOnDelete`; các khóa ngoại còn lại dùng `restrictOnDelete`. Vì danh mục dùng soft delete nên xóa qua API không bao giờ chạm vào khóa ngoại; `restrict` chỉ là lớp bảo vệ cuối.
- Viết lại quan hệ Eloquent cho đúng. Quan hệ từ hóa đơn sang sản phẩm, khách hàng, nhân viên phải lấy được cả bản ghi đã soft delete (`withTrashed()`). Model dùng `$fillable` và `$hidden`, không dùng `$guarded = []`.
- Viết factory cho mọi model. Seeder lấy tài khoản admin từ `.env` thay vì hardcode.

### Giai đoạn 3: Backend API

- `Route::apiResource` cho products, product-types, vendors, customers và users.
- Mỗi resource có **FormRequest** với luật chặt (email hợp lệ, `price` và `stock` ≥ 0, `exists:` cho khóa ngoại và bỏ qua bản ghi đã xóa) và **API Resource** để định dạng JSON trả về.
- Phân trang đồng nhất, tìm kiếm qua `?search=` thay cho `/search` và `/searchCustomer`.
- **Xóa:** `DELETE` là soft delete, trả 204. Các trường hợp bị chặn theo Giai đoạn 0 trả 403 hoặc 409 kèm thông báo.
- **Policy:**
  - Chỉ admin quản lý nhân viên và sửa/xóa danh mục; nhân viên chỉ được bán hàng và xem danh mục, riêng khách hàng thì được thêm và sửa (không xóa).
  - Hóa đơn: admin xem tất cả, nhân viên chỉ xem hóa đơn có `user_id` của mình (404 hoặc 403 với hóa đơn của người khác, ghi rõ trong `docs/API.md`).
- **Luồng bán hàng:** gộp `addInvoice`, `addInvoiceDetail`, `updateQtyDetail` và `getCurrentInvoiceID` thành một endpoint:

  ```
  POST /api/invoices  { customer_id|null, discount, note, items: [{product_id, quantity}] }
  ```

  FormRequest kiểm tra: `items` không rỗng, `quantity` ≥ 1, mỗi `product_id` chỉ xuất hiện một lần (trùng thì 422), `discount` ≥ 0, `customer_id` có thể null. `user_id` lấy từ người đăng nhập, không nhận từ client.

  Action `CreateInvoice` chạy trong `DB::transaction` và làm các bước:
  1. Khóa dòng sản phẩm bằng `lockForUpdate`, **theo thứ tự `id` tăng dần** để tránh deadlock. Sản phẩm đã soft delete thì 422.
  2. Lấy giá từ CSDL, không tin giá client gửi lên.
  3. Kiểm tra tồn kho, nếu thiếu thì trả 422.
  4. Tính `subtotal`; nếu `discount` > `subtotal` thì trả 422.
  5. Lưu lại giá tại thời điểm bán vào `invoice_items`.
  6. **Trừ** tồn kho và tính tổng ở server.
- Thêm `GET /api/invoices/{id}` để xem chi tiết hóa đơn.
- **Dashboard:** `GET /api/dashboard` trả doanh thu hôm nay, số hóa đơn hôm nay và danh sách sản phẩm sắp hết hàng (ngưỡng đặt trong config). Admin và nhân viên đều xem được; chỉ trả số tổng hợp, không trả chi tiết hóa đơn.

### Giai đoạn 4: Xác thực

- Sanctum SPA: `POST /login`, `POST /logout` (hủy phiên thật), `GET /api/user`.
- Màn Hồ sơ cho phép đổi tên, email và mật khẩu, khi đổi mật khẩu phải nhập `current_password`.
- Giới hạn số lần thử đăng nhập bằng rate limit.

### Giai đoạn 5: Frontend Vue 3

- Chuyển sang Vite và dùng `<script setup>`. Giữ markup Bulma 0.x của từng màn để giao diện không đổi (xem quyết định ở Giai đoạn 0).
- **Router:** dùng `meta.requiresAuth` và một guard toàn cục, kèm `meta.role` cho màn Nhân viên.
- **Pinia:** store `auth` (người dùng hiện tại) và store `cart` (giỏ hàng POS chỉ nằm ở client, gửi lên một lần khi lưu hóa đơn).
- **Lớp `api/`:** một axios instance dùng chung với `withCredentials`, xử lý 401 (chuyển về trang đăng nhập), 409 (hiện thông báo) và 422 (hiện lỗi validation lên form).
- **Khử lặp:** 5 màn CRUD dùng chung composable `useResource()` và các component `DataTable`, `FormModal`, `ConfirmDelete`, `Pagination`, `SearchBox`.
- **Màn Bán hàng:** tìm sản phẩm và khách hàng có debounce, chọn "khách lẻ", giỏ hàng tăng/giảm/xóa, giảm giá, tổng tiền, nút "Lưu hóa đơn", báo lỗi khi hết hàng hoặc giảm giá vượt tổng.
- **Hóa đơn:** danh sách kèm trang chi tiết.
- **Dashboard:** doanh thu hôm nay, số hóa đơn hôm nay và sản phẩm sắp hết hàng, lấy từ `GET /api/dashboard`.

### Giai đoạn 6: Kiểm thử

- Feature test cho đăng nhập/đăng xuất, CRUD và validation từng resource, phân quyền admin/nhân viên.
- Test xóa: soft delete, 409 khi loại sản phẩm hoặc nhà cung cấp còn sản phẩm, không tự xóa mình, không xóa hoặc hạ quyền admin cuối cùng; hóa đơn cũ vẫn hiện tên sản phẩm và khách hàng đã xóa.
- Test luồng tạo hóa đơn: trừ tồn kho đúng, thiếu hàng thì trả 422 và không ghi gì vào CSDL, client gửi giá sai thì bị bỏ qua, `product_id` trùng thì 422, `discount` vượt `subtotal` thì 422, khách lẻ tạo được, nhân viên không xem được hóa đơn của người khác.
- Các test Invoice chạy thêm trên **MySQL** trong CI: SQLite bỏ qua `lockForUpdate`, nên test trên SQLite không chứng minh được việc khóa dòng.
- **Bắt buộc:** một test Playwright E2E cho màn Bán hàng: đăng nhập → tìm sản phẩm → thêm vào giỏ → lưu hóa đơn → tồn kho bị trừ; và trường hợp hết hàng hiện lỗi.
- Tùy chọn: Vitest cho store `cart`.

### Giai đoạn 7: Hoàn thiện

- Viết README: cài đặt, chạy dev, tài khoản seed, kiến trúc.
- Kiểm tra lại toàn bộ tính năng theo danh sách ở Giai đoạn 0, rồi gộp branch vào.

## Thứ tự và rủi ro

- Giai đoạn 1 → 2 → 3 → 4 phải làm tuần tự vì phần sau phụ thuộc phần trước. Giai đoạn 5 có thể bắt đầu khi API của Giai đoạn 3 đã chốt.
- **Rủi ro chính:** màn Bán hàng (620 dòng, hiện nhiều lỗi) phải viết lại logic gần như hoàn toàn, nên test kỹ nhất ở màn này (feature test backend + E2E).
- **Khác biệt SQLite và MySQL:** dev và test dùng SQLite, production dùng MySQL. Khóa dòng và một số hành vi kiểu dữ liệu chỉ kiểm được trên MySQL, nên job MySQL trong CI là bắt buộc.
- Đổi tên cột và khóa chính sẽ làm mất tương thích với CSDL cũ, chỉ ổn nếu giả định "chưa có dữ liệu thật" ở trên là đúng.

## Mô hình thực thi: luồng chính điều phối, agent thực thi, agent review

### Vai trò

| Vai trò | Làm gì | Không làm gì |
|---|---|---|
| **Luồng chính (nhạc trưởng)** | Ra quyết định kiến trúc, viết nền chung (đợt 0), soạn phiếu việc, giao việc, ghép code, chạy toàn bộ test, nghiệm thu từng đợt | Không tự viết lại phần đã giao cho agent; muốn sửa thì giao lại kèm phản hồi |
| **Agent thực thi** | Làm đúng một phiếu việc, chỉ sửa các file phiếu cho phép, tự chạy test, Pint, Larastan trước khi báo xong | Không đổi hợp đồng API, quy ước hay file dùng chung; gặp vướng thì báo lại cho luồng chính |
| **Agent review** | Review diff theo checklist, báo lỗi kèm mức độ và vị trí | Không tự sửa code, không nhận lập luận của người viết |

Lợi ích chính của mô hình này với repo cỡ này là **chất lượng** (review độc lập, ngữ cảnh sạch), không phải tốc độ. Repo nhỏ (khoảng 600 dòng PHP và 2.900 dòng Vue) nên giữ quy trình gọn: **tối đa 2 agent thực thi cùng lúc**, và chỉ các phiếu rủi ro cao mới được review nhiều vòng.

### Tài liệu nền (luồng chính viết ở đợt 0, mọi agent phải đọc)

1. **`CLAUDE.md`**: quy ước chung, gồm
   - Đặt tên: tiếng Anh cho mã, snake_case cho cột, khóa ngoại `<model>_id`.
   - Cấu trúc thư mục backend: `app/Http/Controllers/Api`, `app/Http/Requests`, `app/Http/Resources`, `app/Actions`, `app/Policies`.
   - Mẫu chuẩn: chỉ ra resource mẫu ở đợt 0 và yêu cầu làm theo y hệt.
   - Frontend: `<script setup>`, gọi API chỉ qua `resources/js/api/`, không gọi axios trực tiếp trong component.
   - Lệnh kiểm tra bắt buộc: `php artisan test`, `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `npm run build`; từ đợt 3 thêm `npm run test:e2e`.
   - Ghi tiến độ: đầu mỗi phiên đọc `docs/PROGRESS.md`; agent thực thi ghi `docs/progress/<mã phiếu>.md` theo mục "Ghi tiến độ và tiếp tục khi bị gián đoạn".
2. **`docs/API.md`**: hợp đồng API, nguồn sự thật duy nhất cho cả backend và frontend.
   - Mỗi endpoint: method, path, quyền (admin/staff), request body, response JSON mẫu, mã lỗi (401, 403, 404, 409, 422).
   - Quy ước chung: định dạng phân trang (`data`, `meta`, `links`), định dạng lỗi validation và lỗi 409, tham số `?search=` và `?page=`.
   - Chỉ luồng chính được sửa file này. Agent thấy hợp đồng sai thì báo lại, không tự đổi.
3. **`docs/REFACTOR_PLAN.md`** (file này): bối cảnh và lý do.
4. **`docs/PROGRESS.md`**: tiến độ hiện tại, điểm tiếp tục, quyết định phát sinh và nhật ký. Chỉ luồng chính sửa file này.

### Mẫu phiếu việc

Mỗi lần giao việc, luồng chính gửi cho agent một phiếu theo mẫu:

```
Mã phiếu:        W1-B
Mục tiêu:        <một câu>
Đọc trước:       CLAUDE.md, docs/API.md (mục ...), resource mẫu ...
Được sửa:        <danh sách file/thư mục; ngoài danh sách này là cấm>
Không được sửa:  routes/api.php, routes/web.php, bootstrap/app.php, composer.json, package.json, docs/API.md, docs/PROGRESS.md, CLAUDE.md
Đầu ra:          <file/endpoint/màn hình cụ thể>
Ghi tiến độ:     docs/progress/<mã phiếu>.md, cập nhật và commit sau mỗi bước xong
Xong khi:        - test mới viết cho phần này pass
                 - toàn bộ test cũ vẫn pass
                 - Pint, Larastan (và npm run build nếu là frontend) sạch
                 - đúng hợp đồng trong docs/API.md
Báo cáo:         danh sách file đã đổi, test đã thêm, điểm còn nghi ngờ
```

### Các đợt thực thi

| Đợt | Người làm | Phiếu việc | Được sửa (tóm tắt) |
|---|---|---|---|
| **0** | Luồng chính | Giai đoạn 0–2; `CLAUDE.md`; `docs/API.md`; khai báo trước mọi route trong `routes/api.php` và `routes/web.php`, kèm **controller stub** (class có đủ method, chưa có logic) để Larastan sạch; mọi package trong `composer.json`/`package.json` (gồm Playwright); bật Sanctum SPA (`statefulApi()` trong `bootstrap/app.php`) và khai báo rate limiter đăng nhập trong `AppServiceProvider`; `UserResource`; Policy mẫu dùng cột `role`; làm mẫu trọn vẹn resource **ProductType** (migration, model, factory, FormRequest, Resource, Controller, Policy, test, gồm soft delete và 409) | Toàn bộ repo |
| **1** | 2 agent song song | **W1-A** Auth và danh mục: Sanctum login/logout, `/api/user`, Hồ sơ (đổi thông tin, đổi mật khẩu), rate limit; CRUD Product, Vendor, Customer, User + Policy theo mẫu ProductType (soft delete, 403/409, luật admin cuối cùng) | Controller (điền stub), Request, Resource (trừ `UserResource`), Policy, test của auth, profile và 4 resource đó; `config/sanctum.php` |
| | | **W1-B** Luồng hóa đơn và Dashboard: `CreateInvoice`, `InvoiceController` (index, show, store), `DashboardController`, test tồn kho, transaction, giá, validation, phân quyền xem hóa đơn | `app/Actions/CreateInvoice.php`, các file Invoice* và Dashboard*, `tests/Feature/Invoice*`, `tests/Feature/Dashboard*` |
| — | Agent review | Review W1-A, W1-B (mỗi phiếu một lượt review riêng) | Không sửa |
| **2** | 1 agent | **W2** Khung frontend: Vite, Vue 3, router + guard (`requiresAuth`, `role`), `resources/js/api/`, store `auth`, layout (Navbar, Header, Footer), component dùng chung `DataTable`, `FormModal`, `ConfirmDelete`, `Pagination`, `SearchBox`, composable `useResource()`, màn Đăng nhập | `resources/js/` trừ `pages/` của đợt 3 |
| **3** | 2 agent song song | **W3-A** Các màn Dashboard, Sản phẩm, Loại sản phẩm, Nhà cung cấp, Khách hàng, Nhân viên, Hóa đơn (danh sách + chi tiết), Hồ sơ | `resources/js/pages/` của các màn đó |
| | | **W3-B** Màn Bán hàng + store `cart` + test Playwright E2E cho luồng bán hàng (+ Vitest cho `cart` nếu làm) | `resources/js/pages/Sale*`, `resources/js/stores/cart.js`, `tests/e2e/sale*` |
| — | Agent review | Review W2, W3-A, W3-B | Không sửa |
| **4** | Luồng chính | Giai đoạn 7: chạy thử toàn bộ ứng dụng trên trình duyệt, đối chiếu danh sách tính năng ở Giai đoạn 0, README | Toàn bộ repo |

- Mỗi controller stub của đợt 0 thuộc về phiếu điền logic cho nó. `UserResource` do luồng chính giữ; phiếu nào cần đổi thì báo lại.
- W2 có thể bắt đầu khi một trong hai phiếu đợt 1 đã xong (để không vượt quá 2 agent cùng lúc), với điều kiện `docs/API.md` đã chốt chắc ở đợt 0.

### Quy trình review

- **Đầu vào cho agent review:** chỉ gồm phiếu việc, `CLAUDE.md`, `docs/API.md`, file kế hoạch này và diff của phiếu. Không gửi báo cáo hay lập luận của agent thực thi.
- **Checklist:**
  1. Bảo mật: mọi route ghi dữ liệu đều cần đăng nhập và có Policy; không lộ trường nhạy cảm; không tin dữ liệu client (giá, tổng tiền, `user_id`).
  2. Đúng hợp đồng: path, method, request, response, mã lỗi khớp `docs/API.md`.
  3. Đúng nghiệp vụ: đặc biệt luồng hóa đơn (validation `items` và `discount`, transaction, khóa dòng theo thứ tự `id`, trừ tồn kho, thiếu hàng thì không ghi gì) và luật xóa (soft delete, 403/409).
  4. Test: có test cho đường thành công, lỗi validation, lỗi phân quyền; test kiểm tra hành vi chứ không chỉ mã trạng thái.
  5. Quy ước: đúng `CLAUDE.md`, làm theo mẫu ProductType, không sửa file ngoài phạm vi phiếu.
- **Kết quả:** danh sách lỗi, mỗi lỗi có mức độ (chặn / nên sửa / góp ý), file và dòng, tình huống gây lỗi cụ thể.
- **Vòng lặp:** lỗi "chặn" thì luồng chính giao sửa cho agent (mới hoặc cũ) kèm danh sách lỗi, sau đó review lại chỉ phần đã sửa. Tối đa 2 vòng cho W1-B và W3-B (luồng hóa đơn và màn Bán hàng), 1 vòng cho các phiếu còn lại; quá số vòng thì luồng chính tự xem xét và quyết định.

### Quy trình ghép code

- Mỗi agent thực thi làm trên **worktree/branch riêng** tách từ `refactor/laravel-12` sau đợt trước.
- Phạm vi file của các phiếu trong cùng một đợt không chồng lấn. File dùng chung (`routes/api.php`, `routes/web.php`, `bootstrap/app.php`, `composer.json`, `package.json`, `docs/API.md`, `docs/PROGRESS.md`, `CLAUDE.md`, `UserResource`) chỉ luồng chính sửa. Mỗi phiếu có file tiến độ riêng `docs/progress/<mã phiếu>.md` nên không chồng lấn.
- Chỉ ghép phiếu đã qua review không còn lỗi "chặn".
- Thứ tự ghép trong đợt 1: W1-A → W1-B. Phụ thuộc thật của cả hai chỉ là nền của đợt 0 (test dùng helper `actingAsAdmin()`/`actingAsStaff()` và factory), nhưng ghép W1-A trước để chạy thử luồng bán hàng với đăng nhập và danh mục hoàn chỉnh. Đợt 3: W3-A → W3-B.
- Sau **mỗi** lần ghép, luồng chính chạy lại toàn bộ lệnh kiểm tra trong `CLAUDE.md`. Hỏng thì gỡ phiếu vừa ghép và giao sửa.

### Ghi tiến độ và tiếp tục khi bị gián đoạn

Phiên làm việc có thể dừng giữa chừng (hết token, mất kết nối, đổi máy). Mọi thông tin cần để làm tiếp phải nằm trong repo, không chỉ trong hội thoại.

**Luồng chính** cập nhật `docs/PROGRESS.md` và commit cùng lúc tại mỗi mốc sau:
- Xong một giai đoạn (0–7) hoặc một phần đáng kể của giai đoạn đang làm.
- Giao một phiếu việc (ghi mã phiếu, branch/worktree, trạng thái `đang làm`).
- Nhận báo cáo của agent thực thi, nhận kết quả review, giao sửa sau review.
- Ghép một phiếu, và kết quả chạy lệnh kiểm tra sau khi ghép.
- Nghiệm thu một đợt.
- Đưa ra một quyết định mà kế hoạch chưa có (ghi vào mục "Quyết định phát sinh").

Mỗi lần cập nhật phải sửa mục "Tiếp tục từ đâu" (đợt hiện tại, branch, commit cuối, bước tiếp theo, việc đang dở) và thêm một mục nhật ký. Nên cập nhật **trước** bước tốn nhiều token (giao phiếu, ghép code, chạy toàn bộ test), để nếu dừng giữa chừng vẫn biết mình đang làm gì.

**Agent thực thi** ghi `docs/progress/<mã phiếu>.md` trên branch của phiếu: việc đã xong, việc đang làm, test đã thêm, lệnh kiểm tra gần nhất và kết quả. Cập nhật và commit (commit WIP được phép trên branch phiếu) sau mỗi bước xong, ví dụ xong một resource hoặc một nhóm test. Agent mới nhận lại phiếu bị dừng giữa chừng thì đọc file này trước khi làm tiếp.

**Khi tiếp tục:** làm theo mục "Cách tiếp tục" trong `docs/PROGRESS.md`. Luôn đối chiếu với trạng thái thật (`git status`, `git log`, `git worktree list`, chạy lại lệnh kiểm tra); nếu khác thì sửa `docs/PROGRESS.md` cho đúng trước khi làm tiếp.

### Tiêu chí nghiệm thu từng đợt

Ở mọi đợt, điều kiện chung để sang đợt sau là `docs/PROGRESS.md` đã ghi đợt đó là `nghiệm thu xong` và chỉ rõ bước tiếp theo.

| Đợt | Sang đợt sau khi |
|---|---|
| 0 | `php artisan migrate --seed` chạy được trên SQLite; resource mẫu ProductType có test pass; mọi route đã khai báo và Larastan sạch với controller stub; `CLAUDE.md` và `docs/API.md` đã viết đầy đủ mọi endpoint (gồm `/api/dashboard` và các mã 409); CI chạy xanh |
| 1 | Mọi endpoint trong `docs/API.md` đã có và có test; không còn lỗi "chặn" từ review; CI xanh, gồm job MySQL cho test Invoice |
| 2 | Đăng nhập/đăng xuất chạy trên trình duyệt; vào route cần đăng nhập khi chưa đăng nhập thì bị chuyển về trang đăng nhập; component dùng chung có ít nhất một màn dùng thử |
| 3 | Mọi màn trong danh sách tính năng ở Giai đoạn 0 chạy được trên trình duyệt; tạo được hóa đơn và tồn kho bị trừ đúng; test E2E màn Bán hàng pass; không còn lỗi "chặn" |
| 4 | Đối chiếu xong danh sách tính năng; README đủ để người mới cài và chạy; gộp `refactor/laravel-12` vào `master` |

## Phụ lục: lỗi hiện tại mà refactor sẽ xử lý

- Route ghi dữ liệu (`add*`, `edit*`, `delete*`, `addInvoice`, `search`…) không yêu cầu đăng nhập.
- `User::$hidden` bị comment nên API lộ hash mật khẩu.
- Middleware JWT trỏ tới lớp của jwt-auth 0.5.x (`GetUserFromToken`), không tồn tại ở bản 1.0.
- Có hai hệ đăng nhập song song: `AuthController` trong `routes/api.php` và `SignInController` trong `routes/web.php`.
- Quan hệ Eloquent dùng sai khóa ngoại (`Invoice::user`, `Customer::invoice`, `User::createInvoice`, `ProductType::product`, `Vendor::product`).
- Xóa cứng bản ghi, không có khóa ngoại: xóa sản phẩm hay khách hàng làm hóa đơn cũ mất dữ liệu liên quan.
- Luồng bán hàng: thiếu `date`/`discount` bắt buộc, lấy `iid` bất đồng bộ và theo "hóa đơn mới nhất", ghi đè tồn kho thay vì trừ, gọi route `deleteInvoiceDetail` không tồn tại, thiếu transaction.
- Interceptor axios nuốt lỗi, không có route guard thật sự, `logout` không hủy token.
