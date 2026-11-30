# Model events, observers và dispatch

## Lifecycle hooks

`creating/created`, `updating/updated`, `saving/saved`, `deleting/deleted` có thứ tự và transaction visibility khác nhau. `mass update/delete` có thể không hydrate từng model nên không phát cùng model events; bulk path phải có explicit invalidation/audit nếu cần.

## Quiet/after commit

`saveQuietly`, `withoutEvents` và observer suppression bỏ side effects có chủ đích; dùng sai có thể bỏ audit/index/cache. `ShouldHandleEventsAfterCommit`/after-commit dispatch trì hoãn listener nhưng không làm provider/queue exactly-once.

## Dispatch contract

Event payload nhỏ, serializable và versioned. Listener queued phải chịu missing model, retry, duplicate và transaction rollback. Nếu event là durable integration intent, transactional outbox rõ hơn observer dispatch trực tiếp.
