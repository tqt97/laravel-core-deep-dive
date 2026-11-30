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

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by chains batches and workflow state. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the failure boundary of chains batches and workflow state. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của chains batches and workflow state là the state transition and correlation evidence for chains batches and workflow state. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
