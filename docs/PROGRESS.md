# Tiến độ refactor StoreManagement

File này dùng để tiếp tục công việc khi bị gián đoạn giữa chừng (hết token, mất phiên, đổi máy). Kế hoạch đầy đủ ở [REFACTOR_PLAN.md](REFACTOR_PLAN.md); quy tắc ghi file này ở mục "Ghi tiến độ và tiếp tục khi bị gián đoạn" của kế hoạch.

## Tiếp tục từ đâu

> Phiên mới đọc mục này trước tiên, rồi làm theo "Cách tiếp tục" ở cuối file.

- **Đợt hiện tại:** 0 (đang làm — nền chung đã dựng xong, chưa đưa vào repo)
- **Branch:** `refactor/laravel-12`
- **Commit cuối đã kiểm tra:** `aa29174` (chỉ có `docs/`; mã vẫn là Laravel 5.6 cũ)
- **Bước tiếp theo:** thay mã cũ bằng khung Laravel 12 đã dựng ở scratchpad (`/private/tmp/claude-501/s/098795883082/scratchpad/l12`): xóa mọi thứ trừ `.git`, `docs/`; chép `l12/.` vào repo; chạy lại lệnh kiểm tra; commit; đẩy branch để CI chạy; nghiệm thu đợt 0.
- **Đang dở:** bước xóa mã cũ cần người dùng duyệt. Nếu scratchpad đã mất, dựng lại theo mục nhật ký 2026-12-12 "Đợt 0: dựng nền" bên dưới.
- **Vướng mắc / chờ người dùng:** duyệt việc xóa mã cũ trong repo.

## Trạng thái các đợt và phiếu

Trạng thái: `chưa bắt đầu` · `đang làm` · `chờ review` · `đang sửa sau review` · `đã ghép` · `nghiệm thu xong`

| Đợt | Phiếu | Trạng thái | Branch / worktree | Ghi chú |
|---|---|---|---|---|
| 0 | Nền chung (luồng chính) | đang làm | `refactor/laravel-12` | Đã dựng ở scratchpad, chờ đưa vào repo |
| 1 | W1-A Auth và danh mục | chưa bắt đầu | | |
| 1 | W1-B Hóa đơn và Dashboard | chưa bắt đầu | | |
| 2 | W2 Khung frontend | chưa bắt đầu | | |
| 3 | W3-A Các màn CRUD, Hóa đơn, Dashboard, Hồ sơ | chưa bắt đầu | | |
| 3 | W3-B Màn Bán hàng | chưa bắt đầu | | |
| 4 | Hoàn thiện (luồng chính) | chưa bắt đầu | | |

## Quyết định phát sinh

Ghi các quyết định đưa ra trong lúc làm mà kế hoạch chưa có (ngày, quyết định, lý do, ai quyết).

- 2026-12-11: Chốt các quyết định nghiệp vụ mặc định ở Giai đoạn 0 (phân quyền admin/staff, khách lẻ, soft delete, Bulma 0.x, Dashboard trong phạm vi).
- 2026-12-12: Người dùng yêu cầu "Thực hiện" kế hoạch → coi các quyết định ở Giai đoạn 0 là đã xác nhận.
- 2026-12-12 (luồng chính): Nhân viên được thêm/sửa khách hàng (không xóa), vì màn Bán hàng cũ có nút thêm/sửa khách. Đã ghi vào Giai đoạn 0 và 3 của kế hoạch và `docs/API.md`.
- 2026-12-12 (luồng chính): Giao diện và thông báo lỗi API giữ tiếng Anh như ứng dụng cũ; tài liệu `docs/` tiếng Việt.
- 2026-12-12 (luồng chính): Dùng **Vite 6** (laravel-vite-plugin 1.x, @vitejs/plugin-vue 5) thay vì Vite 7, vì máy dev đang chạy Node 20.12 còn Vite 7 cần Node ≥ 20.19. Lên Vite 7 khi môi trường lên Node 22.
- 2026-12-12 (luồng chính): Test đăng nhập bằng `actingAs()` qua guard `web` (helper `actingAsAdmin()`/`actingAsStaff()` trong `tests/Pest.php`) thay cho `Sanctum::actingAs()`, vì `Sanctum::actingAs()` cần trait `HasApiTokens` mà ứng dụng SPA không dùng. Guard `web` chính là thứ Sanctum SPA kiểm tra.
- 2026-12-12 (luồng chính): Hóa đơn của người khác với staff trả **404** (không phải 403) để không lộ sự tồn tại. Ghi trong `docs/API.md`.
- 2026-12-12 (luồng chính): Email nhân viên duy nhất kể cả tài khoản đã xóa mềm (khớp unique index ở CSDL). Khách hàng: `name`, `phone` bắt buộc; `address`, `email` tùy chọn. Nhà cung cấp: `address`, `phone` tùy chọn.
- 2026-12-12 (luồng chính): Router SPA dùng history mode; mọi GET không thuộc `api/`, `sanctum/`, `up` trả về `resources/views/app.blade.php`.
- 2026-12-12 (luồng chính): `APP_TIMEZONE` mặc định `Asia/Ho_Chi_Minh` để "hôm nay" trên Dashboard đúng giờ Việt Nam.

## Nhật ký

Mới nhất ở trên. Mỗi mục theo mẫu:

```
### <ngày> — <đợt/giai đoạn/phiếu>: <việc vừa xong>
- Đã làm: ...
- Commit: <hash> trên <branch>
- Lệnh kiểm tra: test <pass/fail>, pint <sạch/lỗi>, phpstan <sạch/lỗi>, build <ok/lỗi>
- Còn dở / vấn đề: ...
- Bước tiếp theo: ...
```

### 2026-12-12 — Đợt 0: dựng nền (chưa vào repo)
- Đã làm: tạo branch `refactor/laravel-12`, commit `docs/` và `docs/FEATURES.md` (danh sách tính năng chuẩn). Dựng Laravel 12.77 mới ở scratchpad, gồm: Sanctum (SPA, `statefulApi()`), Pest 3, Larastan 3 (level 6), Pint; Vue 3, Vue Router 4, Pinia, Bulma 0.9.4, Font Awesome 6, Vite 6, Vitest, Playwright. Migration 7 bảng theo kế hoạch (khóa ngoại, index, soft delete, tiền integer), model + factory + `DemoSeeder`, seeder lấy tài khoản từ `SEED_*` trong `.env`. `config/store.php` (ngưỡng sắp hết hàng). Toàn bộ route trong `routes/api.php`, `routes/web.php` + controller stub (501) cho W1-A/W1-B. Resource mẫu ProductType đầy đủ (policy, request, resource, controller, 19 test). `UserResource`, trait `Searchable`, helper `perPage()`, rate limiter `login`. `CLAUDE.md`, `docs/API.md`. `playwright.config.js` + `scripts/e2e-server.sh` + smoke test. Workflow `.github/workflows/ci.yml` (lint, test SQLite, test MySQL, build, E2E).
- Commit: chưa (mã còn ở scratchpad)
- Lệnh kiểm tra (ở scratchpad): test 19 pass (SQLite và MySQL 8 qua Docker), pint sạch, phpstan sạch, build ok, e2e smoke pass
- Còn dở / vấn đề: chờ duyệt xóa mã cũ trong repo
- Bước tiếp theo: như mục "Tiếp tục từ đâu".

### 2026-12-12 — Chuẩn bị: thêm cơ chế ghi tiến độ
- Đã làm: tạo `docs/PROGRESS.md`, thêm quy tắc ghi tiến độ vào kế hoạch.
- Commit: chưa commit (`docs/` còn untracked trên `master`)
- Lệnh kiểm tra: không áp dụng
- Bước tiếp theo: như mục "Tiếp tục từ đâu".

### 2026-12-11 — Chuẩn bị: viết và đánh giá kế hoạch
- Đã làm: viết `docs/REFACTOR_PLAN.md`, đánh giá đối chiếu với mã nguồn, sửa kế hoạch theo đánh giá.
- Commit: chưa commit
- Bước tiếp theo: commit `docs/`, tạo branch `refactor/laravel-12`.

## Cách tiếp tục

1. Đọc mục "Tiếp tục từ đâu" và mục nhật ký mới nhất ở trên.
2. Kiểm tra trạng thái thật, không chỉ tin file này: `git status`, `git log --oneline -10` trên branch ghi ở trên, và `git worktree list` nếu đang ở đợt có agent.
3. Nếu có phiếu đang làm, đọc `docs/progress/<mã phiếu>.md` trên branch của phiếu đó.
4. Chạy lại lệnh kiểm tra trong `CLAUDE.md` (khi đã có) để biết mã đang ở trạng thái nào.
5. Nếu trạng thái thật khác với file này, sửa file này cho đúng trước, rồi mới làm tiếp "Bước tiếp theo".
