# HTTP resilience: timeout, retry và circuit budget

## Deadline trước retry

`connectTimeout()` giới hạn kết nối; `timeout()` giới hạn request attempt. Tổng budget phải bao gồm số attempts, backoff, queue visibility và caller deadline.

```php
$response = Http::connectTimeout(2)
    ->timeout(5)
    ->retry([100, 250], throw: false)
    ->withToken($token)
    ->post($endpoint, $payload);
```

Chỉ retry lỗi transient hoặc operation có idempotency key. Không retry validation/auth hoặc POST side effect không có dedupe. Tôn trọng `Retry-After`, thêm jitter và giới hạn tổng thời gian.

## Ambiguous result

Timeout sau khi provider commit nhưng trước khi client nhận response là “unknown”, không mặc định failed. Lưu attempt/idempotency key, query provider hoặc reconciliation job. Circuit/bulkhead bảo vệ app capacity nhưng không tự sửa state.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by http resilience timeouts retries. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the client disconnects after headers or a retry crosses its deadline. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của http resilience timeouts retries là the state transition and correlation evidence for http resilience timeouts retries. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
