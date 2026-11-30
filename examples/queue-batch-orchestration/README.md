# Example: queue chain/batch orchestration

## Mục tiêu

Dựng import workflow gồm prepare → fan-out batch → finalization, có progress, allow failures, cancellation và replay an toàn.

## Failure cases

1. Kill worker giữa batch; resume không tạo duplicate record.
2. Một job timeout/retry; finalizer chỉ chạy đúng policy.
3. Cancel batch; job đang chạy dừng ở checkpoint, job chưa chạy không tạo side effect.
4. Callback/finalizer lỗi; trạng thái workflow vẫn quan sát và replay được.

Batch metadata là orchestration evidence, không thay database invariant/unique key hoặc outbox. Database queue không đại diện semantics Redis/SQS.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by queue batch orchestration. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với queue batch orchestration, cố ý tạo duplicate, retry or cancellation race. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của queue batch orchestration là job IDs, transition log and replay. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
