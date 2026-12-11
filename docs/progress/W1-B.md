# W1-B — Hóa đơn và Dashboard

Phiếu: luồng tạo hóa đơn (`App\Actions\CreateInvoice`), xem hóa đơn theo quyền, Dashboard.

## Trạng thái

- [x] Chuẩn bị worktree (đưa branch lên `766306d`, `composer install`, `.env`), test cũ 19 pass trên SQLite và MySQL
- [x] InvoicePolicy, StoreInvoiceRequest, CreateInvoice, Invoice resources, InvoiceController (chưa có test)
- [x] DashboardController + DashboardResource (chưa có test)
- [ ] Test Invoice*, Dashboard*
- [ ] Kiểm tra cuối: SQLite, MySQL, pint, phpstan

## Ghi chú

- Worktree ban đầu trỏ `f277164` (master) thay vì `766306d`; đã `git merge --ff-only 766306d` trên branch của worktree.
- `php artisan test` lỗi "Test directory tests/Unit not found" vì git không giữ thư mục rỗng. Tạo `tests/Unit/` cục bộ (không commit, ngoài phạm vi phiếu) để chạy test.
