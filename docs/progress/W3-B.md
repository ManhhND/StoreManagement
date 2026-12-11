# W3-B — Màn Bán hàng (POS) + store `cart` + E2E

Branch: `worktree-agent-ab82442cc79de8487` (fast-forward từ `refactor/laravel-12` @ d9d0732). Trạng thái: **đã sửa theo review vòng 2, chờ luồng chính kiểm**.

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

## Review vòng 1 (đã sửa)

Đã merge `refactor/laravel-12` @ f108a33 (chỉ docs/CLAUDE.md).

1. [CHẶN] Giỏ của người trước còn lại cho người đăng nhập sau trên cùng tab: store `cart` có `owner_id`, action `claim(userId)` (khác chủ hoặc `null` → `reset()` rồi gán chủ mới; cùng người thì giữ giỏ), `reset()` xóa cả `owner_id`. `SalePage` `watch(() => auth.user?.id, …, { immediate: true })` gọi `claim` và xóa lỗi/banner của người trước. Vitest 6 test owner; E2E đúng kịch bản tái hiện (staff thêm món + discount 1000 → Home → quay lại /sale vẫn còn giỏ → Logout → admin → Sale: giỏ rỗng, discount rỗng, tổng 0, khách lẻ, Save disabled). Đã kiểm chứng test E2E này **fail** khi bỏ `claim`.
2. [NÊN SỬA] Banner thành công: "Invoice #N saved. Total: <total server trả>" + link. Sau mọi 422: `refreshCart()` gọi `products.get` cho mọi dòng trong giỏ (cập nhật tên/giá/tồn kho; 404 → lỗi dòng "This product is no longer available." nếu server chưa báo). E2E: đổi giá sau khi thêm vào giỏ → banner hiện tổng theo giá mới; giá giảm dưới discount → 422 `discount` → Total làm mới, báo "Discount cannot exceed the total.", Save disabled, không có hóa đơn mới.
3. Ô Discount: `@change`/`@blur` ghi lại giá trị đã chuẩn hóa (`-5` → rỗng, `1500.7` → `1500`). E2E trong test discount.
4. Enter trong ô tìm sản phẩm chọn sản phẩm **còn hàng** đầu tiên; không có thì không làm gì. E2E riêng.

Ghi chú hạ tầng: khi hai worktree cùng chạy `npm run test:e2e`, có thể có tranh chấp cổng 8001: cả hai thấy cổng trống, một server không bind được nhưng Playwright của nó vẫn thấy `/up` (của worktree kia) và chạy test lên server/CSDL của worktree kia. Đã gặp 2 lần (lỗi "Frozen Foods" trùng trong auth.spec, 8 test sale fail với thời gian 1,2 phút). Hai lần chạy cuối đã kiểm tra tiến trình giữ cổng 8001 là của worktree này. Đề xuất cho luồng chính: khóa (lock file) hoặc cổng riêng cho từng worktree trong `scripts/e2e-server.sh`/`playwright.config.js`.

## Review vòng 2 (đã sửa)

Đã merge `refactor/laravel-12` @ 1d158f2 (có W3-A và `E2E_PORT`).

1. `reset()` không xóa `owner_id` nữa (chỉ `claim()` đổi chủ): sau khi lưu hóa đơn, giỏ kế tiếp vẫn thuộc người bán đó, rời /sale rồi quay lại vẫn còn.
2. `claim(null)` (đăng xuất / hết phiên) không làm gì; `claim(id)` chỉ reset khi đã có chủ và chủ khác `id`. `SalePage` chỉ xóa lỗi/banner trong đúng trường hợp đó.
- Vitest: nhóm `owner` viết lại (8 test: cùng người giữ giỏ, người khác thì rỗng, `claim(null)` không đổi gì, hết phiên rồi đúng người đăng nhập lại thì giữ, đăng xuất rồi người khác thì rỗng, `reset` giữ chủ, payload không có `owner_id`).
- E2E: test đổi người thêm bước "lưu → thêm hàng → Home → Sale → giỏ còn", rồi "lưu → thêm hàng → Logout (không quay lại /sale) → admin → giỏ rỗng". Đã kiểm chứng bước sau **fail** nếu `reset()` xóa `owner_id`. Test mới: Save bị chặn trả 401 (`page.route`) → về `/login?redirect=/sale` → staff đăng nhập lại → giỏ và discount còn nguyên → lưu được.

## Lệnh kiểm tra gần nhất

- `npm run build`: sạch.
- `npm run test:unit`: 68 pass (6 file; cart 41).
- `E2E_PORT=8013 npm run test:e2e`: 31 pass (gồm sale 11), hai lần liên tiếp.
- `php artisan test`: 243 pass.
