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
