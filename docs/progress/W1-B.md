# W1-B — Hóa đơn và Dashboard

Phiếu: luồng tạo hóa đơn (`App\Actions\CreateInvoice`), xem hóa đơn theo quyền, Dashboard.

## Trạng thái: xong, chờ review

- [x] Chuẩn bị worktree (đưa branch lên `766306d`, `composer install`, `.env`), test cũ 19 pass trên SQLite và MySQL
- [x] `InvoicePolicy`, `StoreInvoiceRequest`, `CreateInvoice`, `InvoiceResource` + `InvoiceItemResource`, `InvoiceController`
- [x] `DashboardController` + `DashboardResource`
- [x] Test: `InvoiceCreateTest` (35), `InvoiceViewTest` (19), `DashboardTest` (7) — 61 test mới
- [x] Kiểm tra cuối

## Lệnh kiểm tra gần nhất

- `php artisan test` (SQLite): 80 pass (19 cũ + 61 mới)
- MySQL 8 (`sm-mysql`, cổng 33061): 80 pass
- `vendor/bin/pint --test`: sạch
- `vendor/bin/phpstan analyse --memory-limit=1G`: sạch

## Quyết định trong phiếu

- Staff mở hóa đơn của người khác: ném `ModelNotFoundException` giống hệt hóa đơn không tồn tại (cùng định dạng 404), policy `view` vẫn là nguồn quyết định.
- `CreateInvoice` gom mọi lỗi theo từng dòng (thiếu hàng ở nhiều dòng trả về cùng lúc). Lỗi `discount` chỉ kiểm tra khi mọi sản phẩm còn tồn tại (subtotal mới có nghĩa); vẫn báo cùng lúc với lỗi thiếu hàng.
- Sản phẩm bị xóa sau validation: 422 ở `items.N.product_id`, thông điệp `The selected product is no longer available.`
- `discount > subtotal`: thông điệp `The discount may not be greater than the subtotal.`
- Tên trường trong thông điệp validation: `items.*.product_id` → "product", `items.*.quantity` → "quantity", `customer_id` → "customer".
- `?search=` toàn chữ số (≤ 18 ký tự) → so khớp đúng `id`; còn lại → "chứa" trên `name`/`phone` khách hàng (qua scope `Searchable` của Customer, kể cả khách đã xóa mềm).
- `items` trong chi tiết hóa đơn sắp theo `id` (thứ tự client gửi).

## Ghi chú / vấn đề ngoài phạm vi

- Worktree ban đầu trỏ `f277164` (master) thay vì `766306d`; đã `git merge --ff-only 766306d` trên branch của worktree.
- `php artisan test` lỗi "Test directory tests/Unit not found" vì git không giữ thư mục rỗng (CI cũng sẽ gặp). Tạo `tests/Unit/` cục bộ (không commit). Đề xuất luồng chính thêm `tests/Unit/.gitkeep` hoặc bỏ testsuite Unit khỏi `phpunit.xml`.
- Hợp đồng: tìm theo số điện thoại chỉ chạy khi chuỗi có ký tự không phải số (ví dụ `0901111111` bị hiểu là id). Xem báo cáo.
