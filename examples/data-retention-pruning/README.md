# Example: retention, pruning và orphan cleanup

## Mục tiêu

Thiết kế dry-run → approve → batch prune cho một document có DB metadata, object storage và search index.

## Quy trình

1. Chọn retention cutoff, legal hold và tenant allowlist.
2. Dry-run count/sample, ghi metric và review trước khi mutate.
3. Claim batch bằng lease, xóa/ẩn canonical row theo policy.
4. Cleanup object/search/cache với retry và reconcile orphan.
5. Rerun an toàn, kiểm tra audit/backup/restore và alert khi backlog tăng.

Không đánh dấu “đã xóa sạch” chỉ vì DB query trả zero; storage/index/backup có lifecycle riêng.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by data retention pruning. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với data retention pruning, cố ý tạo cutoff or partial deletion. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của data retention pruning là dry-run, protected fixture and audit. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
