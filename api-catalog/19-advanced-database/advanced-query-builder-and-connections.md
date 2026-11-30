# Advanced Query Builder và connections

## Query primitives

Query Builder hỗ trợ expressions/joins/subqueries và driver-specific capabilities; `DB::select`/raw expression cần bind values và allowlist identifiers. Không nối trực tiếp column/table/filter từ request.

## Multiple connections

`DB::connection('read')`/`using` chọn connection, nhưng transaction và model persistence phải thống nhất connection boundary. Read replica có thể stale; dùng write PDO/sticky policy sau mutation khi contract yêu cầu read-after-write.

```php
$orders = DB::connection('reporting')
    ->table('orders')
    ->selectRaw('status, COUNT(*) AS total')
    ->whereBetween('created_at', [$from, $to])
    ->groupBy('status')
    ->get();
```

## Plan và failure

Raw SQL không tự nhanh hơn Eloquent; đo SQL/bindings, EXPLAIN, rows examined, lock time và memory. Nếu database connection lỗi giữa các bước, retry chỉ an toàn khi write idempotent và transaction/lease protocol được định nghĩa. Cross-database write cần outbox/saga/reconcile, không giả định atomicity.
