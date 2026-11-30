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
