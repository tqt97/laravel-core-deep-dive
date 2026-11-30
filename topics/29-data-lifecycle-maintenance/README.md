# Data lifecycle, pruning và maintenance

## Dữ liệu có vòng đời

Soft delete, retention, anonymization, pruning, archive và hard delete là quyết định nghiệp vụ/pháp lý, không chỉ là lệnh cron. Cần phân biệt row canonical, audit evidence, cache/index/object storage và backup retention.

## Pruning contract

Model pruning có thể chạy batch, bỏ qua event hoặc phát event tùy API/strategy. Job phải resumable, giới hạn batch/lock/thời gian, tránh xóa nhầm tenant và có dry-run/metric trước khi hard delete.

## Failure modes

- DB row đã xóa nhưng object/search/cache còn orphan.
- Prune đang chạy cùng transaction nghiệp vụ mới.
- Backup giữ dữ liệu lâu hơn retention policy.
- Cascade delete làm mất audit record hoặc relationship ngoài scope.

## Bài tập

Thiết kế retention cho document/order/audit, chạy dry-run rồi prune theo batch; kiểm tra relation, object storage, search index, backup và restore. Xem [pruning API](../../api-catalog/22-data-lifecycle/retention-pruning-and-maintenance.md).
