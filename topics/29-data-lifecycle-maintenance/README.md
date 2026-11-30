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

## Câu hỏi trung tâm

Topic này giải thích state transitions across request or worker lifetime. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó state from a previous request remains reachable in a new worker cycle. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 29 data lifecycle maintenance, evidence cần tạo là the state transition and correlation evidence for 29 data lifecycle maintenance. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
