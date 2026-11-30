# Example: external service resilience

## Mục tiêu

Dựng một adapter gọi provider với connect/total timeout, retry có budget, idempotency key, 429 handling và reconciliation khi timeout sau commit.

## Failure matrix

| Tình huống | Expected behavior |
| --- | --- |
| DNS/connect timeout | retry giới hạn, không tạo side effect local giả |
| 429 + Retry-After | backoff theo header, không retry vô hạn |
| 5xx transient | retry nếu operation idempotent, ghi attempt |
| timeout sau provider commit | trạng thái `unknown`, query/reconcile bằng key |
| 4xx validation/auth | không retry, map error an toàn |

## Bằng chứng

Ghi deadline tổng, attempt count, response class, correlation ID và final state. `Http::fake()` kiểm tra classification/orchestration; provider thật vẫn cần contract/integration test riêng.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by external service resilience. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với external service resilience, cố ý tạo slow provider or partial success. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của external service resilience là attempt budget, fake clock and compensation state. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
