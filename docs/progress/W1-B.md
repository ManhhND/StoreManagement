# W1-B — Hóa đơn và Dashboard

Phiếu: luồng tạo hóa đơn (`App\Actions\CreateInvoice`), xem hóa đơn theo quyền, Dashboard.

## Trạng thái: đã sửa sau review vòng 1, chờ review lại

- [x] Chuẩn bị worktree (đưa branch lên `766306d`, `composer install`, `.env`), test cũ 19 pass trên SQLite và MySQL
- [x] `InvoicePolicy`, `StoreInvoiceRequest`, `CreateInvoice`, `InvoiceResource` + `InvoiceItemResource`, `InvoiceController`
- [x] `DashboardController` + `DashboardResource`
- [x] Test: `InvoiceCreateTest` (35), `InvoiceViewTest` (22), `DashboardTest` (7) — 64 test mới
- [x] Kiểm tra cuối
- [x] Review vòng 1: merge `refactor/laravel-12` (`a9e2d07`); sửa `?search=` theo hợp đồng mới; viết lại test tìm kiếm với phone cố định; đổi tên helper test

## Lệnh kiểm tra gần nhất

- `php artisan test` (SQLite): 83 pass (19 cũ + 64 mới)
- MySQL 8 (`sm-mysql`, cổng 33061): 83 pass (chạy 2 lần)
- `vendor/bin/pint --test`: sạch
- `vendor/bin/phpstan analyse --memory-limit=1G`: sạch

## Quyết định trong phiếu

- Staff mở hóa đơn của người khác: ném `ModelNotFoundException` giống hệt hóa đơn không tồn tại (cùng định dạng 404), policy `view` vẫn là nguồn quyết định.
- `CreateInvoice` gom mọi lỗi theo từng dòng (thiếu hàng ở nhiều dòng trả về cùng lúc). Lỗi `discount` chỉ kiểm tra khi mọi sản phẩm còn tồn tại (subtotal mới có nghĩa); vẫn báo cùng lúc với lỗi thiếu hàng.
- Sản phẩm bị xóa sau validation: 422 ở `items.N.product_id`, thông điệp `The selected product is no longer available.`
- `discount > subtotal`: thông điệp `The discount may not be greater than the subtotal.`
- Tên trường trong thông điệp validation: `items.*.product_id` → "product", `items.*.quantity` → "quantity", `customer_id` → "customer".
- `?search=` (theo hợp đồng sửa ở `63591e2`): "chứa" trên `name`/`phone` khách hàng (scope `Searchable` của Customer, kể cả khách đã xóa mềm), HOẶC khớp đúng `id` nếu chuỗi toàn chữ số (≤ 18 ký tự). Cả nhóm bọc trong một `where(...)` để `OR` không thoát khỏi `visibleTo()`.
- Test tìm kiếm dùng phone khách cố định (`INVOICE_NO_ID_PHONE = '0000000000'` không bao giờ chứa id) để không chập chờn; helper test có tiền tố `invoice` (`invoiceAssertNothingWritten`, `invoiceSell`).
- `items` trong chi tiết hóa đơn sắp theo `id` (thứ tự client gửi).

## Ghi chú / vấn đề ngoài phạm vi

- Worktree ban đầu trỏ `f277164` (master) thay vì `766306d`; đã `git merge --ff-only 766306d` trên branch của worktree.
- Thiếu `tests/Unit/`: luồng chính đã thêm `tests/Unit/.gitkeep` (`63591e2`).
- Hợp đồng tìm theo số điện thoại toàn chữ số: luồng chính đã sửa `docs/API.md` (`63591e2`).
