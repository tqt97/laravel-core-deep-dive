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
