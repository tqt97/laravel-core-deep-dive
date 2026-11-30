# Retention, pruning và maintenance

## Prunable models

`Prunable` cho phép model định nghĩa query record đủ điều kiện xóa; `MassPrunable` giảm model hydration/event overhead nhưng cũng bỏ qua một số per-model lifecycle. Chọn theo audit/observer/side-effect requirement, không chỉ theo tốc độ.

## Safe maintenance

Thêm dry-run count/sample, tenant/retention allowlist, batch size, lock/lease, timeout, resume marker và metric. Xóa DB row không tự xóa object storage/search document/cache; mỗi adapter cần cleanup/retry/reconcile policy.

## Operational contract

Backup/restore và legal hold có thể override retention. Log record class/count/range, không log payload nhạy cảm. Chạy maintenance qua scheduler lock, không để hai node cùng prune nếu query/driver không chịu được overlap.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by retention pruning and maintenance. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a protected or recently written record falls inside the prune cutoff. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của retention pruning and maintenance là the state transition and correlation evidence for retention pruning and maintenance. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
