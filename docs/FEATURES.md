# Danh sách tính năng chuẩn để đối chiếu

Ghi lại ở Giai đoạn 0 từ mã cũ (commit `f277164`, Laravel 5.6 + Vue 2). Đợt 4 đối chiếu từng dòng ở đây với ứng dụng sau refactor. Cột "Sau refactor" ghi cách tính năng được giữ hoặc sửa; đánh dấu `[x]` khi đã kiểm tra trên trình duyệt.

Xem mã cũ của một màn: `git show f277164:resources/js/components/<Tên>.vue`.

## Khung giao diện chung

| | Tính năng cũ | Sau refactor | Đã kiểm |
|---|---|---|---|
| L1 | Header tối (`navbar has-shadow`, nền `#333`): logo bấm về Dashboard, dropdown "Hi, <tên>" với Profile và Logout | Giữ markup; Logout gọi `POST /logout` hủy phiên thật | [ ] |
| L2 | Sidebar trái nền vàng (`aside column is-2`, `menu`): GENERAL › Dashboard; Administration › Sale, Product, Product Type, Invoice, User, Customer, Vendor | Giữ; mục User chỉ hiện với admin | [ ] |
| L3 | Footer đen chữ vàng "Copyright © by PainGain, 2018" | Giữ | [ ] |
| L4 | Tiền hiển thị VND (`Intl.NumberFormat`, 0 chữ số thập phân) | Giữ, một hàm `formatVnd` dùng chung | [ ] |
| L5 | Không có route guard thật (chỉ kiểm `localStorage.token` trong vài màn) | Guard toàn cục `meta.requiresAuth`, `meta.role` | [ ] |

## Các màn

| | Màn | Tính năng cũ | Sau refactor | Đã kiểm |
|---|---|---|---|---|
| S1 | Đăng nhập (`/`) | Hero `is-success is-fullheight`, box "WELCOME", email + mật khẩu, nút "Sign In"; sai thì `alert` | Giữ giao diện; Sanctum SPA; sai hiện lỗi dưới form; khóa tạm khi thử quá nhiều | [ ] |
| S2 | Dashboard | 4 ô số liệu (Revenue, Orders, New customers, New Products) và thẻ "Events" — **toàn bộ là số giả hardcode** | Ô số liệu lấy từ `GET /api/dashboard`: doanh thu hôm nay, số hóa đơn hôm nay, sản phẩm sắp hết hàng (bảng thay cho "Events") | [ ] |
| S3 | Bán hàng (`/sale`) | Toàn màn hình nền đen, cột trái 70%: tìm sản phẩm (dropdown kết quả), bảng giỏ hàng STT/ID/Tên/SL (+/−)/Giá/Thành tiền/xóa; cột phải: nút về Home, tên nhân viên, tìm khách hàng, thêm/sửa khách hàng qua modal, Total, Discount, Customer Pay, nút Save | Giữ bố cục; giỏ hàng chỉ ở client (store `cart`), gửi một lần `POST /api/invoices`; thêm "khách lẻ"; báo lỗi hết hàng / giảm giá vượt tổng. Sửa: ghi đè tồn kho, route không tồn tại, không có transaction | [ ] |
| S4 | Sản phẩm (`/product`) | Bảng ID, Product Name, Price, Quantity, Type, Vendor, Action; modal thêm/sửa (Name, Price, Quantity, Product Type select, Vendor select); xóa có `confirm`; ô tìm lọc ở client | Giữ cột và modal; tìm qua `?search=`, phân trang; xóa mềm | [ ] |
| S5 | Loại sản phẩm (`/type`) | Bảng ID, Type Name, Description, Action; modal thêm/sửa (Name, Description); xóa; tìm ở client | Giữ; 409 khi còn sản phẩm | [ ] |
| S6 | Nhà cung cấp (`/vendor`) | Bảng ID, Name, Address, Phone, Action; modal thêm/sửa; xóa; tìm | Giữ; 409 khi còn sản phẩm | [ ] |
| S7 | Khách hàng (`/customer`) | Bảng ID, Name, Address, Phone, Email, Action; modal thêm/sửa; xóa; tìm | Giữ | [ ] |
| S8 | Nhân viên (`/user`) | Bảng ID, Name, Email, Action; modal thêm (Name, Email, Password) / sửa (New Password); xóa | Giữ; chỉ admin; thêm cột/ô chọn vai trò; không tự xóa mình, không xóa/hạ admin cuối cùng | [ ] |
| S9 | Hóa đơn (`/invoice`) | Bảng Invoice ID, Date Created, Customer, Total, Action; nút "Add Invoice" mở màn Bán hàng; nút Detail mở modal "Edit Invoice" (không hoạt động) | Giữ bảng; nút Detail mở trang chi tiết (chỉ xem, không sửa); nhân viên chỉ thấy hóa đơn của mình | [ ] |
| S10 | Hồ sơ (`/profile`) | Form Name, Email, Password, nút "Save Changes" | Giữ; đổi mật khẩu cần `current_password` | [ ] |

## Ghi chú

- Màn `/home` và `/cart` (`ExampleComponent.vue`) là mã thử nghiệm, không thuộc danh sách tính năng; bỏ khi refactor.
- Bootstrap 4 và Vuetify được nạp qua CDN nhưng giao diện thực tế dùng Bulma 0.5.1; sau refactor chỉ dùng Bulma 0.9 qua npm (cộng Font Awesome cho icon).
