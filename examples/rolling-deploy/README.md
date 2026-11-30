# Example: rolling deploy và tương thích request/worker/schema

## Mục tiêu

Diễn tập một thay đổi `display_name` → `name` trong khi release cũ, release mới và worker cũ cùng tồn tại. Đây là bài về compatibility protocol, không chỉ viết migration.

## Các phase

1. **Expand:** thêm cột mới nullable/index tương thích.
2. **Dual-read:** code mới đọc `name`, fallback `display_name`.
3. **Dual-write:** request mới ghi cả hai trong transaction.
4. **Backfill:** chunk/resume, metric progress và retry từng batch.
5. **Switch:** đổi read path sau khi verify parity.
6. **Contract:** chỉ xóa cột cũ sau khi old request/worker đã drain và backup/rollback plan được kiểm tra.

## Failure drill

Kill worker giữa batch, rollback code sau expand, gửi job payload cũ và làm migration lock lâu. Ghi expected recovery, query/lock budget và phần chỉ là static guidance nếu chưa có database nhiều process.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by rolling deploy. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với rolling deploy, cố ý tạo old worker or rollback mismatch. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của rolling deploy là old/new matrix, replay and canary. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
