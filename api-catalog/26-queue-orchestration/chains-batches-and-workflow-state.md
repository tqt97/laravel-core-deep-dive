# Chains, batches và workflow state

## Chain

`Bus::chain([...])` đảm bảo thứ tự dispatch các job; job sau không chạy nếu bước trước fail theo chain semantics. Mỗi job vẫn cần retry/timeout/idempotency và payload serializable.

## Batch

`Bus::batch([...])` lưu batch metadata, progress, `allowFailures()`, `cancel()` và callbacks như `then/catch/finally`. Callbacks có thể chạy async; không đặt closure capture connection/request state hoặc giả định callback là transaction nghiệp vụ.

```php
$batch = Bus::batch($jobs)
    ->name('rebuild-search')
    ->allowFailures()
    ->finally(fn (Batch $batch) => $this->recordCompletion($batch))
    ->dispatch();
```

## Semantics cần kiểm tra

Progress là số job completed, không phải số record business committed. Cancellation cần được job kiểm tra và dừng an toàn. Failed job/batch có thể được retry/replay; finalizer phải idempotent và không gửi duplicate notification.
