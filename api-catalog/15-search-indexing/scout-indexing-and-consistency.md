# Scout, indexing và consistency

## Index lifecycle

Scout kết nối model với search engine; `Searchable`/index settings quyết định document shape và sync trigger. Queued indexing giảm latency request nhưng tạo lag và retry. Dữ liệu trong index phải rebuild được từ canonical DB.

```php
$results = Product::search($query)
    ->where('tenant_id', $tenantId)
    ->paginate(20);
```

## Guardrails

- Filter tenant/visibility trên engine nếu có, rồi authorize/hydrate ở app.
- Định nghĩa behavior khi record bị xóa, soft-delete, đổi schema hoặc index job cũ chạy sau job mới.
- Reindex phải chunk, resumable, rate-limited và có verify count/sample.
- Fake engine kiểm tra orchestration, không chứng minh ranking/latency/provider semantics.

Scout semantic/hybrid/vector phụ thuộc engine/package version; score không phải authorization và không thay unique/index constraint DB.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by scout indexing and consistency. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến an index update arrives after a newer delete or authorization change. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của scout indexing and consistency là the state transition and correlation evidence for scout indexing and consistency. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
