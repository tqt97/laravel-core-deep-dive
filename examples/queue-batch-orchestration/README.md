# Example: queue chain/batch orchestration

## Mục tiêu

Dựng import workflow gồm prepare → fan-out batch → finalization, có progress, allow failures, cancellation và replay an toàn.

## Failure cases

1. Kill worker giữa batch; resume không tạo duplicate record.
2. Một job timeout/retry; finalizer chỉ chạy đúng policy.
3. Cancel batch; job đang chạy dừng ở checkpoint, job chưa chạy không tạo side effect.
4. Callback/finalizer lỗi; trạng thái workflow vẫn quan sát và replay được.

Batch metadata là orchestration evidence, không thay database invariant/unique key hoặc outbox. Database queue không đại diện semantics Redis/SQS.
