# Tiến độ refactor StoreManagement

File này dùng để tiếp tục công việc khi bị gián đoạn giữa chừng (hết token, mất phiên, đổi máy). Kế hoạch đầy đủ ở [REFACTOR_PLAN.md](REFACTOR_PLAN.md); quy tắc ghi file này ở mục "Ghi tiến độ và tiếp tục khi bị gián đoạn" của kế hoạch.

## Tiếp tục từ đâu

> Phiên mới đọc mục này trước tiên, rồi làm theo "Cách tiếp tục" ở cuối file.

- **Đợt hiện tại:** chưa bắt đầu (kế hoạch đã viết xong, chưa vào Đợt 0)
- **Branch:** `master` (chưa tạo `refactor/laravel-12`)
- **Commit cuối đã kiểm tra:** `f277164`
- **Bước tiếp theo:** commit `docs/`, tạo branch `refactor/laravel-12`, bắt đầu Giai đoạn 0 (ghi danh sách tính năng hiện có).
- **Đang dở:** không có
- **Vướng mắc / chờ người dùng:** người dùng xem lại các quyết định nghiệp vụ mặc định ở Giai đoạn 0 của kế hoạch

## Trạng thái các đợt và phiếu

Trạng thái: `chưa bắt đầu` · `đang làm` · `chờ review` · `đang sửa sau review` · `đã ghép` · `nghiệm thu xong`

| Đợt | Phiếu | Trạng thái | Branch / worktree | Ghi chú |
|---|---|---|---|---|
| 0 | Nền chung (luồng chính) | chưa bắt đầu | `refactor/laravel-12` | |
| 1 | W1-A Auth và danh mục | chưa bắt đầu | | |
| 1 | W1-B Hóa đơn và Dashboard | chưa bắt đầu | | |
| 2 | W2 Khung frontend | chưa bắt đầu | | |
| 3 | W3-A Các màn CRUD, Hóa đơn, Dashboard, Hồ sơ | chưa bắt đầu | | |
| 3 | W3-B Màn Bán hàng | chưa bắt đầu | | |
| 4 | Hoàn thiện (luồng chính) | chưa bắt đầu | | |

## Quyết định phát sinh

Ghi các quyết định đưa ra trong lúc làm mà kế hoạch chưa có (ngày, quyết định, lý do, ai quyết).

- 2026-12-11: Chốt các quyết định nghiệp vụ mặc định ở Giai đoạn 0 (phân quyền admin/staff, khách lẻ, soft delete, Bulma 0.x, Dashboard trong phạm vi). Chờ người dùng xác nhận.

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
