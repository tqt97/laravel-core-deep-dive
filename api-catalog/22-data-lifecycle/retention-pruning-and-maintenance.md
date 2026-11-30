# Retention, pruning và maintenance

## Prunable models

`Prunable` cho phép model định nghĩa query record đủ điều kiện xóa; `MassPrunable` giảm model hydration/event overhead nhưng cũng bỏ qua một số per-model lifecycle. Chọn theo audit/observer/side-effect requirement, không chỉ theo tốc độ.

## Safe maintenance

Thêm dry-run count/sample, tenant/retention allowlist, batch size, lock/lease, timeout, resume marker và metric. Xóa DB row không tự xóa object storage/search document/cache; mỗi adapter cần cleanup/retry/reconcile policy.

## Operational contract

Backup/restore và legal hold có thể override retention. Log record class/count/range, không log payload nhạy cảm. Chạy maintenance qua scheduler lock, không để hai node cùng prune nếu query/driver không chịu được overlap.
