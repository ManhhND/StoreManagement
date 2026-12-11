# Hợp đồng API

Nguồn sự thật duy nhất cho backend và frontend. **Chỉ luồng chính sửa file này.** Agent thấy hợp đồng sai hoặc thiếu thì báo lại, không tự đổi.

## Quy ước chung

### Xác thực (Sanctum SPA)

- SPA và API cùng origin. Đăng nhập bằng cookie phiên, không dùng token.
- Trước `POST /login`, client gọi `GET /sanctum/csrf-cookie` để nhận cookie `XSRF-TOKEN`; axios tự gửi lại qua header `X-XSRF-TOKEN`. Mọi request gửi kèm `Accept: application/json` và `withCredentials: true`.
- Mọi route `/api/*` yêu cầu đăng nhập; chưa đăng nhập trả **401**.
- Vai trò: `admin` hoặc `staff` (cột `users.role`). Cột "Quyền" bên dưới: **mọi người** = admin và staff; **admin** = chỉ admin (staff nhận **403**).

### Định dạng

- JSON, tên trường `snake_case`. Khóa chính là `id` (số nguyên).
- **Tiền** (`price`, `subtotal`, `discount`, `total`, `unit_price`, `line_total`) là số nguyên VND, không có phần thập phân.
- **Thời gian** dạng ISO 8601 có múi giờ, theo `APP_TIMEZONE` (mặc định `Asia/Ho_Chi_Minh`), ví dụ `"2026-12-12T09:30:00+07:00"`.
- Một bản ghi trả về bọc trong `data`: `{ "data": { ... } }`.
- Trường tùy chọn để trống trả `null`, không bỏ khỏi JSON.

### Danh sách: phân trang và tìm kiếm

Mọi endpoint danh sách nhận:

| Tham số | Ý nghĩa |
|---|---|
| `?search=` | Tìm "chứa", không phân biệt hoa thường, trên các cột ghi ở từng endpoint. `%` và `_` được hiểu là ký tự thường. Rỗng thì bỏ qua. |
| `?page=` | Trang, bắt đầu từ 1. |
| `?per_page=` | Số dòng mỗi trang, 1–100, mặc định 15. Giá trị ngoài khoảng bị kẹp về khoảng này. Màn cần cả danh sách cho ô chọn (ví dụ loại sản phẩm trong form Sản phẩm) dùng `per_page=100`. |

Thứ tự mặc định: `id` giảm dần (mới nhất trước). Bản ghi đã xóa mềm không bao giờ xuất hiện.

Định dạng (phân trang chuẩn của Laravel API Resource):

```json
{
  "data": [ { "id": 2, "...": "..." } ],
  "links": { "first": "…?page=1", "last": "…?page=3", "prev": null, "next": "…?page=2" },
  "meta": {
    "current_page": 1, "from": 1, "last_page": 3, "path": "…", "per_page": 15, "to": 15, "total": 40,
    "links": [ { "url": null, "label": "&laquo; Previous", "active": false } ]
  }
}
```

### Mã lỗi

Mọi lỗi có trường `message`.

| Mã | Khi nào | Body |
|---|---|---|
| 401 | Chưa đăng nhập / phiên hết hạn | `{ "message": "Unauthenticated." }` |
| 403 | Đã đăng nhập nhưng không đủ quyền, hoặc luật nghiệp vụ cấm (ví dụ tự xóa mình) | `{ "message": "..." }` |
| 404 | Không có bản ghi, bản ghi đã xóa mềm, hoặc hóa đơn của người khác với staff | `{ "message": "..." }` |
| 409 | Xung đột dữ liệu: xóa danh mục còn được dùng, xóa/hạ quyền admin cuối cùng | `{ "message": "..." }` |
| 419 | Thiếu hoặc sai CSRF token | `{ "message": "CSRF token mismatch." }` |
| 422 | Lỗi validation hoặc luật nghiệp vụ gắn với một trường (thiếu hàng, giảm giá vượt tổng) | xem dưới |
| 429 | Quá giới hạn thử đăng nhập | `{ "message": "Too Many Attempts." }` |

Lỗi 422 (định dạng validation chuẩn của Laravel). Lỗi của phần tử trong mảng dùng khóa có chỉ số:

```json
{
  "message": "The name field is required. (and 1 more error)",
  "errors": {
    "name": ["The name field is required."],
    "items.1.quantity": ["Only 3 left in stock for \"Green Tea 350ml\"."]
  }
}
```

Kiểm tra quyền chạy **trước** validation: staff gửi dữ liệu sai lên endpoint chỉ dành cho admin nhận 403, không phải 422.

### Xóa

`DELETE` là xóa mềm (soft delete), trả **204** không có body. Sau khi xóa, `GET/PUT/DELETE` bản ghi đó trả 404. Hóa đơn cũ vẫn hiển thị đúng tên sản phẩm, khách hàng, nhân viên đã bị xóa.

---

## Xác thực và hồ sơ

### `GET /sanctum/csrf-cookie`

Quyền: không cần đăng nhập. Trả 204 và đặt cookie `XSRF-TOKEN`.

### `POST /login`

Quyền: không cần đăng nhập. Giới hạn **5 lần/phút** cho mỗi cặp email + IP, quá thì 429.

Request:

```json
{ "email": "admin@example.com", "password": "password", "remember": false }
```

| Trường | Luật |
|---|---|
| `email` | bắt buộc, email |
| `password` | bắt buộc, chuỗi |
| `remember` | tùy chọn, boolean |

Thành công **200**, tạo lại session id (chống session fixation):

```json
{ "data": { "id": 1, "name": "Administrator", "email": "admin@example.com", "role": "admin",
            "created_at": "…", "updated_at": "…" } }
```

Sai email/mật khẩu hoặc tài khoản đã bị xóa: **422** với `errors.email = ["These credentials do not match our records."]`.

### `POST /logout`

Quyền: mọi người (chưa đăng nhập thì 401). Hủy phiên thật (`invalidate` + tạo lại CSRF token). Trả **204**.

### `GET /api/user`

Quyền: mọi người. Trả người đang đăng nhập: **200** `{ "data": User }`.

### `PUT /api/profile`

Quyền: mọi người (chỉ sửa chính mình). Không đổi được `role`.

| Trường | Luật |
|---|---|
| `name` | bắt buộc, chuỗi, ≤ 255 |
| `email` | bắt buộc, email, ≤ 255, duy nhất trong `users` (trừ chính mình; tính cả tài khoản đã xóa) |

Trả **200** `{ "data": User }`.

### `PUT /api/profile/password`

Quyền: mọi người.

| Trường | Luật |
|---|---|
| `current_password` | bắt buộc, phải đúng mật khẩu hiện tại (sai → 422 ở `current_password`) |
| `password` | bắt buộc, ≥ 8 ký tự, `confirmed` |
| `password_confirmation` | bắt buộc, trùng `password` |

Trả **204**. Phiên hiện tại vẫn đăng nhập.

---

## Dashboard

### `GET /api/dashboard`

Quyền: mọi người. Chỉ trả số tổng hợp của **cả cửa hàng** (staff cũng thấy tổng của cả cửa hàng), không trả chi tiết hóa đơn.

```json
{
  "data": {
    "today_revenue": 1250000,
    "today_invoice_count": 7,
    "low_stock_threshold": 5,
    "low_stock_products": [
      { "id": 5, "name": "Chocolate Biscuits", "stock": 2 },
      { "id": 3, "name": "Orange Juice 1L", "stock": 4 }
    ]
  }
}
```

- "Hôm nay" là từ 00:00 đến hết ngày theo `APP_TIMEZONE`.
- `today_revenue` = tổng `total` của hóa đơn tạo hôm nay; `today_invoice_count` = số hóa đơn đó.
- `low_stock_threshold` lấy từ `config('store.low_stock_threshold')` (env `STORE_LOW_STOCK_THRESHOLD`, mặc định 5).
- `low_stock_products`: sản phẩm chưa xóa có `stock <= low_stock_threshold`, sắp theo `stock` tăng dần rồi `id` tăng dần, tối đa 10.

---

## Loại sản phẩm — `/api/product-types` (resource mẫu)

| Method | Path | Quyền | Trả về |
|---|---|---|---|
| GET | `/api/product-types` | mọi người | 200 danh sách. `?search=` trên `name` |
| POST | `/api/product-types` | admin | 201 `{ data: ProductType }` |
| GET | `/api/product-types/{id}` | mọi người | 200 |
| PUT/PATCH | `/api/product-types/{id}` | admin | 200 |
| DELETE | `/api/product-types/{id}` | admin | 204; **409** nếu còn sản phẩm chưa xóa thuộc loại này |

```json
{ "id": 1, "name": "Drinks", "description": "Bottled and canned drinks",
  "created_at": "…", "updated_at": "…" }
```

| Trường | Luật |
|---|---|
| `name` | bắt buộc, chuỗi, ≤ 255 |
| `description` | tùy chọn (nullable), chuỗi, ≤ 2000 |

`PUT` và `PATCH` giống nhau: client gửi đủ các trường của form.

## Nhà cung cấp — `/api/vendors`

| Method | Path | Quyền | Trả về |
|---|---|---|---|
| GET | `/api/vendors` | mọi người | 200 danh sách. `?search=` trên `name`, `phone` |
| POST | `/api/vendors` | admin | 201 |
| GET | `/api/vendors/{id}` | mọi người | 200 |
| PUT/PATCH | `/api/vendors/{id}` | admin | 200 |
| DELETE | `/api/vendors/{id}` | admin | 204; **409** nếu còn sản phẩm chưa xóa của nhà cung cấp này |

```json
{ "id": 1, "name": "ABC Distribution", "address": "12 Le Loi, District 1, HCMC", "phone": "0281234567",
  "created_at": "…", "updated_at": "…" }
```

| Trường | Luật |
|---|---|
| `name` | bắt buộc, chuỗi, ≤ 255 |
| `address` | tùy chọn, chuỗi, ≤ 1000 |
| `phone` | tùy chọn, chuỗi, ≤ 30 |

## Khách hàng — `/api/customers`

| Method | Path | Quyền | Trả về |
|---|---|---|---|
| GET | `/api/customers` | mọi người | 200 danh sách. `?search=` trên `name`, `phone`, `email` |
| POST | `/api/customers` | **mọi người** (staff thêm khách ngay ở màn Bán hàng) | 201 |
| GET | `/api/customers/{id}` | mọi người | 200 |
| PUT/PATCH | `/api/customers/{id}` | **mọi người** (staff sửa khách ở màn Bán hàng) | 200 |
| DELETE | `/api/customers/{id}` | admin | 204 (không có 409: hóa đơn cũ vẫn giữ khách đã xóa) |

```json
{ "id": 1, "name": "Nguyen Van An", "address": "1 Nguyen Hue, HCMC", "phone": "0901111111",
  "email": "an@example.com", "created_at": "…", "updated_at": "…" }
```

| Trường | Luật |
|---|---|
| `name` | bắt buộc, chuỗi, ≤ 255 |
| `phone` | bắt buộc, chuỗi, ≤ 30 |
| `address` | tùy chọn, chuỗi, ≤ 1000 |
| `email` | tùy chọn, email, ≤ 255 |

## Sản phẩm — `/api/products`

| Method | Path | Quyền | Trả về |
|---|---|---|---|
| GET | `/api/products` | mọi người | 200 danh sách. `?search=` trên `name` |
| POST | `/api/products` | admin | 201 |
| GET | `/api/products/{id}` | mọi người | 200 |
| PUT/PATCH | `/api/products/{id}` | admin | 200 |
| DELETE | `/api/products/{id}` | admin | 204 (không có 409: hóa đơn cũ vẫn giữ sản phẩm đã xóa) |

```json
{ "id": 1, "name": "Mineral Water 500ml", "price": 5000, "stock": 120,
  "product_type_id": 1, "vendor_id": 1,
  "product_type": { "id": 1, "name": "Drinks" },
  "vendor": { "id": 1, "name": "ABC Distribution" },
  "created_at": "…", "updated_at": "…" }
```

| Trường | Luật |
|---|---|
| `name` | bắt buộc, chuỗi, ≤ 255 |
| `product_type_id` | bắt buộc, số nguyên, tồn tại trong `product_types` và **chưa xóa** |
| `vendor_id` | bắt buộc, số nguyên, tồn tại trong `vendors` và **chưa xóa** |
| `price` | bắt buộc, số nguyên, 0 ≤ `price` ≤ 1 000 000 000 |
| `stock` | bắt buộc, số nguyên, 0 ≤ `stock` ≤ 1 000 000 |

`stock` sửa trực tiếp qua `PUT` (nhập kho thủ công). Bán hàng chỉ trừ kho qua `POST /api/invoices`.

## Nhân viên — `/api/users`

Toàn bộ chỉ dành cho **admin**.

| Method | Path | Trả về |
|---|---|---|
| GET | `/api/users` | 200 danh sách. `?search=` trên `name`, `email` |
| POST | `/api/users` | 201 |
| GET | `/api/users/{id}` | 200 |
| PUT/PATCH | `/api/users/{id}` | 200; **409** nếu hạ quyền admin cuối cùng (đổi `role` sang `staff`) |
| DELETE | `/api/users/{id}` | 204; **403** nếu tự xóa mình; **409** nếu xóa admin cuối cùng |

User (không bao giờ có `password`, `remember_token`):

```json
{ "id": 2, "name": "Staff Member", "email": "staff@example.com", "role": "staff",
  "created_at": "…", "updated_at": "…" }
```

| Trường | POST | PUT/PATCH |
|---|---|---|
| `name` | bắt buộc, chuỗi, ≤ 255 | như POST |
| `email` | bắt buộc, email, ≤ 255, duy nhất trong `users` (tính cả tài khoản đã xóa) | như POST, trừ chính bản ghi đó |
| `role` | bắt buộc, `admin` hoặc `staff` | như POST |
| `password` | bắt buộc, ≥ 8 ký tự | tùy chọn (nullable): bỏ trống thì giữ mật khẩu cũ |

"Admin cuối cùng" = admin duy nhất chưa bị xóa. Admin được tự hạ quyền mình nếu còn admin khác.

## Hóa đơn — `/api/invoices`

Hóa đơn chỉ tạo và xem; không có sửa, không có xóa.

| Method | Path | Quyền | Trả về |
|---|---|---|---|
| GET | `/api/invoices` | mọi người | 200 danh sách. Admin thấy mọi hóa đơn, staff chỉ thấy hóa đơn mình lập |
| POST | `/api/invoices` | mọi người | 201 `{ data: Invoice }` có `items` |
| GET | `/api/invoices/{id}` | mọi người | 200 có `items`. Staff xem hóa đơn của người khác → **404** |

`?search=` trên danh sách: tìm "chứa" (không phân biệt hoa thường) trên tên và số điện thoại khách hàng (kể cả khách đã xóa). Ngoài ra, nếu chuỗi tìm chỉ gồm chữ số thì cũng khớp hóa đơn có `id` **bằng đúng** số đó (tức `12` trả hóa đơn #12 **và** hóa đơn của khách có điện thoại chứa `12`). Hóa đơn khách lẻ chỉ khớp theo `id`.

Invoice trong danh sách (không có `items`):

```json
{ "id": 12, "created_at": "2026-12-12T09:30:00+07:00",
  "subtotal": 55000, "discount": 5000, "total": 50000, "note": null,
  "items_count": 2,
  "customer": { "id": 1, "name": "Nguyen Van An", "phone": "0901111111" },
  "user": { "id": 2, "name": "Staff Member" } }
```

- `customer` là `null` với khách lẻ.
- `customer`, `user` vẫn trả đủ khi khách hàng / nhân viên đã bị xóa mềm.

Invoice chi tiết (`GET /api/invoices/{id}` và kết quả `POST`) = như trên, thêm:

```json
"items": [
  { "id": 30, "product_id": 1, "product": { "id": 1, "name": "Mineral Water 500ml" },
    "quantity": 3, "unit_price": 5000, "line_total": 15000 },
  { "id": 31, "product_id": 2, "product": { "id": 2, "name": "Green Tea 350ml" },
    "quantity": 4, "unit_price": 10000, "line_total": 40000 }
]
```

`product` vẫn trả đủ khi sản phẩm đã bị xóa mềm. `unit_price` là giá tại thời điểm bán.

### `POST /api/invoices`

```json
{ "customer_id": 1, "discount": 5000, "note": "Giao trước 5h",
  "items": [ { "product_id": 1, "quantity": 3 }, { "product_id": 2, "quantity": 4 } ] }
```

| Trường | Luật |
|---|---|
| `customer_id` | tùy chọn (nullable = khách lẻ); nếu có thì tồn tại trong `customers` và chưa xóa |
| `discount` | tùy chọn, số nguyên ≥ 0, mặc định 0 |
| `note` | tùy chọn, chuỗi, ≤ 1000 |
| `items` | bắt buộc, mảng, 1–100 phần tử |
| `items.*.product_id` | bắt buộc, số nguyên, tồn tại trong `products` và chưa xóa, **không trùng** trong cùng request (trùng → 422 ở `items.N.product_id`) |
| `items.*.quantity` | bắt buộc, số nguyên, 1 ≤ `quantity` ≤ 100 000 |

Server bỏ qua mọi trường khác client gửi lên (`price`, `unit_price`, `total`, `user_id`, …). `user_id` của hóa đơn là người đang đăng nhập.

Xử lý (trong một transaction):

1. Khóa các dòng sản phẩm (`lockForUpdate`) theo `id` tăng dần. Sản phẩm đã bị xóa mềm (kể cả bị xóa ngay sau bước validation) → 422 ở `items.N.product_id`.
2. Lấy giá từ CSDL.
3. Thiếu hàng (`quantity > stock`) → **422** ở `items.N.quantity`, ví dụ `Only 3 left in stock for "Green Tea 350ml".`
4. `subtotal` = Σ `quantity × price`. `discount > subtotal` → **422** ở `discount`.
5. Lưu `invoice_items` với `unit_price` = giá hiện tại và `line_total` = `quantity × unit_price`.
6. Trừ `stock` từng sản phẩm; `total = subtotal − discount`.

Lỗi ở bất kỳ bước nào: không ghi gì vào CSDL (không hóa đơn, không trừ kho).

`N` trong khóa lỗi là chỉ số của phần tử trong mảng `items` client gửi lên (không phải thứ tự sau khi sắp theo `id`).
