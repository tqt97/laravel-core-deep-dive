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
