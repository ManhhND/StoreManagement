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
- [x] Review vòng 1 (merge `refactor/laravel-12` @ f526c7f):
  1. [CHẶN] Spec không còn giả định dòng seed ("Mineral Water 500ml", "Nguyen Van An") nằm ở trang 1: mỗi test tự tạo bản ghi tên/điện thoại duy nhất (mới nhất nên ở trang 1) và assert theo bản ghi đó; staff Products so số dòng với response `GET /api/products`; Dashboard so danh sách low stock với response `GET /api/dashboard` (không giả định sản phẩm của mình lọt top 10); tìm hóa đơn của admin bằng tài khoản staff so với response thay vì chờ "No invoices."; xóa tìm kiếm kiểm bằng request không có `search` + ô search rỗng + sản phẩm mới nhất hiện. Hóa đơn dùng khách hàng tự tạo. Dọn (xóa qua API) sản phẩm/khách hàng/user test tạo ra.
  2. [NÊN SỬA] `UsersPage`: admin tự hạ quyền → gọi `usersApi.update` trực tiếp (không tải lại danh sách → không còn toast 403 giả), `auth.fetchUser()`, thông báo "User updated.", về `/`. Test E2E mới: tạo admin thứ hai, đăng nhập bằng admin đó, tự hạ quyền → về `/`, không có thông báo đỏ.
  3. [GÓP Ý] Dashboard: ô "Low stock products" hiện "10+" khi API trả đủ 10 (giới hạn của API).

## Điểm còn nghi ngờ / đề xuất cho luồng chính

- Ngưỡng tô đỏ cột Quantity ở màn Products là hằng `5` trong màn (API danh sách sản phẩm không trả `low_stock_threshold`; chỉ Dashboard có). Nếu đổi `STORE_LOW_STOCK_THRESHOLD` thì màn Products không theo.
- Helper E2E (`login`, `api` gọi API với cookie phiên + `X-XSRF-TOKEN` + `Referer`) lặp lại trong 3 file spec vì phiếu chỉ cho tạo `screens-*.spec.js`; nên gom vào `tests/e2e/helpers.js` dùng chung với W3-B.
- `page.request` cần header `Referer` cùng origin để Sanctum coi là stateful (không có thì 401) — đã được đưa vào CLAUDE.md.
- Flake một lần ở `auth.spec.js` (ngoài phạm vi): test product types thấy 2 dòng "Frozen Food" (tạo 2 lần) ngay sau khi Save; không tái hiện trong 56 lần chạy lại. Có thể là gửi trùng request (retry 419 của interceptor?) — chưa xác định.

## Test đã thêm

- `screens-catalog.spec.js`: Products CRUD admin (422, chọn type/vendor, sửa giá, tìm, xóa); staff chỉ đọc Products; Vendors thêm/sửa/409/xóa.
- `screens-people.spec.js`: Customers CRUD admin; staff Customers (thêm/sửa, không xóa); Users thêm staff → đăng nhập được → xóa; admin sửa chính mình; Profile đổi tên → Header, sai mật khẩu hiện tại → lỗi, đổi mật khẩu thành công.
- `screens-invoices.spec.js`: hóa đơn tạo qua API → danh sách → Detail (items, tiền VND), Invoice sáng ở sidebar; staff không thấy hóa đơn admin, `/invoices/<id>` → "Invoice not found."; hóa đơn không tồn tại; Dashboard ô số liệu + low stock + link sang Products (`?search=`, link sidebar xóa bộ lọc) + ô New sale.

## Lệnh kiểm tra gần nhất (sau review vòng 1)

- `npm run build`: OK
- `npm run test:unit`: 27 passed
- `npm run test:e2e` có `sale.spec.js` của W3-B tạm (kèm SalePage/cart của W3-B chép tạm để spec đó chạy được) + spec tạm thêm 20 sản phẩm (12 cái stock 0), 20 khách, 20 vendor, 20 hóa đơn staff chạy trước: 27 passed × 2 lần.
- `npm run test:e2e` có `sale.spec.js` tạm (không filler): lần 1 25 passed, 1 failed ở `auth.spec.js` (product types: "Frozen Food" xuất hiện 2 dòng — xem nghi ngờ); lần 2 26 passed. Chạy lại riêng `auth.spec.js --repeat-each=8`: 56 passed, không tái hiện.
- `npm run test:e2e` không có file tạm: 20 passed (một lần chạy khác bị server cổng 8001 chết giữa chừng, `ERR_CONNECTION_REFUSED`, do môi trường dùng chung cổng).
- `php artisan test`: 243 passed
- File tạm (`sale.spec.js`, filler, SalePage/cart của W3-B) đã xóa, không commit.
