# Transactions, read replicas và consistency

## Transaction scope

`DB::transaction()` atomic trên một connection/database. Closure retry vì deadlock có thể chạy lại; không đặt email/HTTP/file side effect vào trong nếu chưa có idempotency/outbox.

## Read-after-write

Replica có thể trễ sau commit. Dùng write-PDO/sticky connection trong cửa sổ cần consistency hoặc chấp nhận eventual read với UI/status contract rõ. Không ép mọi read về primary vô hạn vì sẽ chuyển consistency requirement thành capacity bottleneck.

## Multiple databases

Hai connection không được transaction chung chỉ vì cùng process. Nếu business state và projection ở DB khác nhau, dùng outbox/CDC/saga/reconciliation; ghi attempt, lag và repair path. Test trên topology thật, không suy luận từ SQLite.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by transactions and read replicas. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a side effect is emitted before the database commit is durable. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của transactions and read replicas là the state transition and correlation evidence for transactions and read replicas. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
