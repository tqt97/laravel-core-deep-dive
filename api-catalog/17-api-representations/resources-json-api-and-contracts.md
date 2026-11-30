# Resources, JSON:API và contract evolution

## Resource boundary

`JsonResource`/resource collection chuyển model hoặc paginator thành representation có chủ ý. `whenLoaded`, `whenCounted` và `mergeWhen` giúp tránh query ngầm/field thừa; chúng không tự scope query hay authorize record.

```php
return OrderResource::make($order->load('items'))
    ->additional(['meta' => ['request_id' => $requestId]]);
```

JSON:API resources phù hợp khi client cần document/relationship/include/sparse fieldsets theo chuẩn. Đặt allowlist cho `include`, `fields`, `sort`, `filter` và cap depth/query cost; không để client biến serializer thành arbitrary graph loader.

## Versioning

Thêm field thường additive nhưng đổi nullability, enum, ordering, error code hoặc relationship shape có thể breaking. Giữ deprecation window, contract tests và content negotiation rõ; `Accept`/media type cần đi cùng cache `Vary` policy.

## Pagination/errors

Cursor cần ordering ổn định và opaque token. Error response nên có machine-readable code, request ID và field errors; message tự do không phải compatibility contract. Resource serializer không thay policy, tenant scope hoặc database constraint.
