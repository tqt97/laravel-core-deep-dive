# Model events, observers và dispatch

## Lifecycle hooks

`creating/created`, `updating/updated`, `saving/saved`, `deleting/deleted` có thứ tự và transaction visibility khác nhau. `mass update/delete` có thể không hydrate từng model nên không phát cùng model events; bulk path phải có explicit invalidation/audit nếu cần.

## Quiet/after commit

`saveQuietly`, `withoutEvents` và observer suppression bỏ side effects có chủ đích; dùng sai có thể bỏ audit/index/cache. `ShouldHandleEventsAfterCommit`/after-commit dispatch trì hoãn listener nhưng không làm provider/queue exactly-once.

## Dispatch contract

Event payload nhỏ, serializable và versioned. Listener queued phải chịu missing model, retry, duplicate và transaction rollback. Nếu event là durable integration intent, transactional outbox rõ hơn observer dispatch trực tiếp.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by model events observers and dispatch. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a model is changed through a path that bypasses the expected observer/event. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của model events observers and dispatch là the state transition and correlation evidence for model events observers and dispatch. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
