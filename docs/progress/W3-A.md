# W3-A: Các màn Dashboard, Sản phẩm, Nhà cung cấp, Khách hàng, Nhân viên, Hóa đơn, Hồ sơ

Branch: worktree-agent-a5894e81d7ac923e2 (từ `refactor/laravel-12` @ d9d0732)

## Đã xong

- [x] Bước 1: 8 màn trên khung W2 (useResource + DataTable/FormModal/FormField/ConfirmDelete/Pagination/SearchBox):
  - `DashboardPage`: 3 ô số liệu thật (doanh thu hôm nay, số hóa đơn hôm nay, số sản phẩm sắp hết) + ô "New sale" → `/sale`; thẻ `events-card` thành "Low stock (≤ ngưỡng)", nút "View" → `/products?search=<tên>`, trống thì "All products are well stocked."
  - `ProductsPage`: cột ID, Product Name, Price, Quantity, Type, Vendor, Action; modal có select loại/nhà cung cấp (`per_page=100`); tồn ≤ 5 tô đỏ; đọc `?search=` từ URL.
  - `VendorsPage`, `CustomersPage` (staff thêm/sửa, chỉ admin xóa), `UsersPage` (cột Role; sửa chính mình: ẩn ô mật khẩu + ghi chú link Profile, ẩn nút xóa dòng mình, sau khi lưu gọi `auth.fetchUser()`; tự hạ quyền thì về Dashboard).
  - `InvoicesPage` (Add Invoice → `/sale`, cột Staff, "Walk-in customer", nút Detail), `InvoiceDetailPage` (thông tin, bảng items, Subtotal/Discount/Total, 404 → "Invoice not found.").
  - `ProfilePage`: 2 form (hồ sơ, mật khẩu), 422 dưới trường, thông báo thành công.
  - `AppNavbar.vue`: mục Invoice sáng ở `/invoices/:id`.
- [x] Bước 2: E2E `tests/e2e/screens-{catalog,people,invoices}.spec.js` (11 test, pass).

- [x] Bước 3: toàn bộ lệnh kiểm tra pass (xem dưới).

## Điểm còn nghi ngờ / đề xuất cho luồng chính

- Ngưỡng tô đỏ cột Quantity ở màn Products là hằng `5` trong màn (API danh sách sản phẩm không trả `low_stock_threshold`; chỉ Dashboard có). Nếu đổi `STORE_LOW_STOCK_THRESHOLD` thì màn Products không theo.
- Helper E2E (`login`, `api` gọi API với cookie phiên + `X-XSRF-TOKEN` + `Referer`) lặp lại trong 3 file spec vì phiếu chỉ cho tạo `screens-*.spec.js`; nên gom vào `tests/e2e/helpers.js` dùng chung với W3-B.
- `page.request` cần header `Referer` cùng origin để Sanctum coi là stateful (không có thì 401) — ghi chú cho các spec khác.

## Test đã thêm

- `screens-catalog.spec.js`: Products CRUD admin (422, chọn type/vendor, sửa giá, tìm, xóa); staff chỉ đọc Products; Vendors thêm/sửa/409/xóa.
- `screens-people.spec.js`: Customers CRUD admin; staff Customers (thêm/sửa, không xóa); Users thêm staff → đăng nhập được → xóa; admin sửa chính mình; Profile đổi tên → Header, sai mật khẩu hiện tại → lỗi, đổi mật khẩu thành công.
- `screens-invoices.spec.js`: hóa đơn tạo qua API → danh sách → Detail (items, tiền VND), Invoice sáng ở sidebar; staff không thấy hóa đơn admin, `/invoices/<id>` → "Invoice not found."; hóa đơn không tồn tại; Dashboard ô số liệu + low stock + link sang Products (`?search=`, link sidebar xóa bộ lọc) + ô New sale.

## Lệnh kiểm tra gần nhất

- `npm run build`: OK
- `npm run test:unit`: 27 passed
- `npm run test:e2e` (toàn bộ, gồm auth + smoke): 19 passed
- `php artisan test`: 243 passed
