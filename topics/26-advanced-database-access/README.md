# Advanced database access

## Khi Eloquent chưa đủ

Query Builder, raw expression, multiple connections, read/write split, replica lag, database-specific features và analytical workload cần được chọn theo invariant/query plan, không theo sở thích ORM.

## Connection boundary

Transaction chỉ atomic trong connection/database phù hợp. Nếu đọc replica sau write, cần sticky/write-PDO hoặc consistency policy. Nếu một use case ghi hai database, đó là distributed workflow cần outbox/saga/reconciliation, không phải `DB::transaction()` bình thường.

## Raw SQL có trách nhiệm

Bind values, allowlist identifiers, đo query plan và giữ migration/index cùng query shape. Raw SQL có thể cần cho CTE/window/full-text/driver capability nhưng không nên bypass authorization/tenant filter vì “đã tối ưu”.

## Bài tập

So sánh Eloquent, Query Builder và raw SQL cho một report; chạy trên connection read/write, kiểm tra replica lag, EXPLAIN và failure khi connection lỗi. Xem [advanced DB API](../../api-catalog/19-advanced-database/advanced-query-builder-and-connections.md).
