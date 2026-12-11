# W3-B — Màn Bán hàng (POS) + store `cart` + E2E

Branch: `worktree-agent-ab82442cc79de8487` (fast-forward từ `refactor/laravel-12` @ d9d0732). Trạng thái: **xong, chờ review**.

## Đã xong

- [x] Store `cart` (`resources/js/stores/cart.js`, option store như `auth`): state `items`/`customer`/`discount`/`note`; getter `subtotal`, `total`, `itemCount`, `isEmpty`, `discountTooHigh`, `overStock(id)`; action `add`, `increment`, `decrement`, `setQuantity`, `remove`, `updateProduct` (cập nhật tên/giá/tồn kho đã biết), `setCustomer`, `setDiscount`, `setNote`, `toPayload`, `reset`. Không lưu localStorage.
  - Thêm so với phiếu: `add()` từ chối sản phẩm có `stock <= 0` (trả `false`); số lượng kẹp trong 1..100 000 (`MAX_QUANTITY`, đúng giới hạn API).
- [x] `SalePage.vue` + `pages/sale/{ProductSearch,CartTable,CustomerPanel}.vue` + `pages/sale/useLiveSearch.js` (tìm có debounce 300 ms, bỏ kết quả của request cũ, `flush()` cho phím Enter).
  - Cột trái: ô "Search product..." (Enter chọn kết quả đầu, Esc đóng), dropdown kiểu cũ (tên, Product ID, Price VND, Stock; "Out of stock" không thêm được); bảng giỏ STT/Product ID/Product Name/Quantity (+, ô số gõ được, −)/Price/Total/xóa; dòng lỗi tô đỏ và có thông điệp dưới dòng.
  - Cột phải: "User: <tên>", nút Home; khối Customer (tìm khách, mặc định "Walk-in customer", nút quay lại khách lẻ, sửa khách đã chọn, "Add" mở modal Add New Customer, 422 dưới trường, thêm xong chọn luôn); khối Pay (Total, Discount, Note, Customer Pay, nút Save đen).
  - Lưu: `invoices.create(cart.toPayload())`; chụp thứ tự `product_id` lúc gửi để map `items.N.*` về đúng dòng; `discount` dưới ô Discount; `customer_id` trong khối Customer; khóa khác (note, items) ở khối lỗi chung. Sau 422 ở dòng hàng gọi `products.get(id)` để cập nhật tồn kho đã biết. Khi đang gửi: nút Save, giỏ, ô tìm, khối khách bị khóa (chống double click).
  - Thành công: banner "Invoice #N saved." + link "View invoice" (`/invoices/N`) trong khối Pay, giỏ và khách reset, focus lại ô tìm sản phẩm.
- [x] Vitest `resources/js/stores/cart.test.js` (33 test).
- [x] E2E `tests/e2e/sale.spec.js` (6 test): luồng chính (staff, khách seed, discount, note, tồn kho −3, `unit_price`/`total` qua API, link hóa đơn); hết hàng giữa chừng (422 đúng dòng, giỏ giữ nguyên, tồn kho và số hóa đơn không đổi, giảm số lượng rồi lưu được); khách lẻ + gõ số lượng + Enter; discount vượt tổng; sản phẩm stock 0; thêm/sửa khách từ màn Bán hàng. Mỗi test tự tạo sản phẩm tên duy nhất qua API admin, không sửa dữ liệu seed.

## Quyết định cần luồng chính biết

- Không dùng thông báo toàn cục (toast) cho "Invoice #N saved." và thêm/sửa khách: `AppNotifications` nằm góc dưới phải, đè lên nút Save trong 6 s (E2E đo được: click Save phải chờ toast biến mất). Dùng banner trong khối Pay (có link, điều toast không làm được). Nếu muốn dùng toast trên màn này, cần cho `AppNotifications` vị trí khác khi ở `/sale` (file ngoài phạm vi).

## Lệnh kiểm tra gần nhất

- `npm run build`: sạch.
- `npm run test:unit`: 60 pass (6 file).
- `npm run test:e2e`: 14 pass (auth 7, sale 6, smoke 1).
- `php artisan test`: 243 pass.
