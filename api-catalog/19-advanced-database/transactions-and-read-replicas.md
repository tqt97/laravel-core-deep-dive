# Transactions, read replicas và consistency

## Transaction scope

`DB::transaction()` atomic trên một connection/database. Closure retry vì deadlock có thể chạy lại; không đặt email/HTTP/file side effect vào trong nếu chưa có idempotency/outbox.

## Read-after-write

Replica có thể trễ sau commit. Dùng write-PDO/sticky connection trong cửa sổ cần consistency hoặc chấp nhận eventual read với UI/status contract rõ. Không ép mọi read về primary vô hạn vì sẽ chuyển consistency requirement thành capacity bottleneck.

## Multiple databases

Hai connection không được transaction chung chỉ vì cùng process. Nếu business state và projection ở DB khác nhau, dùng outbox/CDC/saga/reconciliation; ghi attempt, lag và repair path. Test trên topology thật, không suy luận từ SQLite.
