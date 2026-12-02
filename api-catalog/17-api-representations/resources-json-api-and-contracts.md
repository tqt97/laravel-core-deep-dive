# Resources, JSON:API và contract evolution

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Resource là representation boundary, không phải authorization layer hay database query. Xác định schema public, policy, relationship loading và compatibility trước khi serialize.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Mô hình representation](#mo-hinh-representation)
- [Tạo resource và collection](#tao-resource-va-collection)
- [Conditional fields và relationships](#conditional-fields-va-relationships)
- [Response envelope và pagination](#response-envelope-va-pagination)
- [Contract evolution](#contract-evolution)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `JsonResource::make()` | Bọc một model thành representation | Không tự authorize hoặc eager load relationship |
| `Resource::collection()` | Serialize nhiều model/collection | Shape collection khác single resource và paginator |
| `toArray()` | Định nghĩa allowlist field | Field type/nullability trở thành public contract |
| `when()` | Thêm field theo điều kiện | Điều kiện phải dựa server policy/state, không dựa client flag |
| `whenLoaded()` | Serialize relationship đã eager load | Tránh lazy-loading/N+1; không tự load relation |
| `whenCounted()` | Serialize aggregate count đã được load | Count phải được query ở data layer và có tên ổn định |
| `mergeWhen()` | Gộp fragment có điều kiện | Không trộn numeric key hoặc fragment có schema mơ hồ |
| `additional()` | Thêm top-level metadata/links | Metadata phải ổn định và không đè data envelope |
| `with()` | Bổ sung top-level data của resource | Không dùng để giấu field nhạy cảm theo request thiếu policy |
| `response()` | Lấy response để đặt status/header | Representation và transport header là hai contract khác nhau |

## Mô hình representation

```text
query + policy scope -> model/domain state -> Resource::toArray()
                    -> conditional relationships/meta -> HTTP response
                    -> client contract tests/version/deprecation
# Output: query/policy chuẩn bị dữ liệu; resource map representation; HTTP layer phát transport contract.
```

Model database, domain object và public representation không phải cùng một shape. Resource nên là allowlist có chủ đích: field nào xuất hiện, kiểu dữ liệu nào, quan hệ nào được phép include và metadata nào ổn định.

> [!WARNING]
> `return response()->json($model)` có thể làm lộ field mới khi model thay đổi. Public API nên serialize qua Resource hoặc DTO có schema được review.

Resource cũng không tự đảm bảo:

- actor có quyền xem record;
- query đã scope tenant hoặc visibility;
- relationship đã được eager load;
- pagination cursor tương thích với client;
- error/status/header contract không đổi.

## Tạo resource và collection

#### `JsonResource::make()`

```php
return OrderResource::make($order);
// Output: một OrderResource được chuyển thành JSON representation theo toArray().
```

**Bản chất.** `make()` tạo resource wrapper quanh một model hoặc resource object. Wrapper trì hoãn việc chuyển thành array/response cho tới khi framework serialize, nên có thể truy cập request context trong resource.

**Khi dùng.** Dùng cho endpoint trả một record và cần allowlist, conditional field, relationship hoặc top-level meta. Policy, tenant scope và query `findOrFail()` phải hoàn tất trước khi gọi `make()`.

> [!WARNING]
> Khi kiểm tra, nếu actor không có quyền xem order, query phải bị chặn trước khi `make()`; resource chỉ kiểm tra shape, không được trở thành lớp quyết định authorization.

#### `Resource::collection()`

```php
$orders = Order::query()
    ->where('tenant_id', $tenantId)
    ->latest('id')
    ->paginate(20);

return OrderResource::collection($orders);
// Output: collection representation; paginator có thể thêm links/meta pagination theo response contract.
```

**Bản chất.** `collection()` serialize nhiều model và giữ semantics của collection/paginator. Nó không biến query thành pagination; query layer vẫn phải chọn `paginate`, `simplePaginate` hoặc `cursorPaginate` phù hợp.

**Khi dùng.** Dùng resource collection cho list endpoint. Với paginator, cố định page size tối đa, thứ tự ổn định và schema của `links/meta`; đừng để client truyền `per_page` không giới hạn.

> [!IMPORTANT]
> Single resource, plain collection và paginator có envelope khác nhau. Contract test phải kiểm tra đúng loại response mà client nhận.

> [!NOTE]
> Khi kiểm tra, chạy cùng resource với plain `Collection` và paginator phải cho thấy khác biệt envelope/links đúng thiết kế; không dùng một snapshot cho cả ba trường hợp.

#### `toArray()`

```php
final class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->resource->getKey(),
            'status' => $this->resource->status->value,
            'total_minor' => (int) $this->resource->total_minor,
            'created_at' => $this->resource->created_at?->toIso8601String(),
        ];
    }
}
// Output: representation có field/type/format rõ; field không nằm trong allowlist không xuất hiện.
```

**Bản chất.** `toArray()` là schema mapping từ resource input sang output array. Tên field, nullability, numeric/string type, enum representation và date format đều là public contract.

**Khi dùng.** Map money bằng minor unit hoặc decimal contract đã thống nhất; dùng string cho identifier nếu client có thể vượt giới hạn integer; serialize enum theo value ổn định. Không gọi query mới trong `toArray()`.

**Không nên dùng.** Không trả trực tiếp `$this->resource->toArray()` nếu model có field nội bộ hoặc relation lazy-load. Không dùng resource để thay đổi database state.

> [!IMPORTANT]
> Khi kiểm tra, thêm một column nhạy cảm vào model không được tự xuất hiện trong JSON; nếu output đổi chỉ vì migration/model thay đổi thì allowlist đang bị phá vỡ.

## Conditional fields và relationships

#### `when()`

```php
return [
    'id' => (string) $this->id,
    'email' => $this->when(
        $request->user()?->can('viewEmail', $this->resource),
        $this->email,
    ),
];
// Output: key email bị loại khỏi output khi actor không có quyền, thay vì trả null tùy tiện.
```

**Bản chất.** `when()` conditionally includes value trong representation. “Key bị thiếu” và “key có giá trị null” là hai schema semantics khác nhau; client phải được thông báo contract nào được dùng.

**Khi dùng.** Dùng policy/server state làm điều kiện. Nếu điều kiện cần relation hoặc permission query, preload/authorize ở application layer để tránh N+1 trong serializer.

> [!WARNING]
> Không dùng query parameter kiểu `?include_private=1` làm bằng chứng cho phép lộ field.

> [!NOTE]
> Quyết định có field phải tái lập được từ actor, resource và server state. Cùng fixture nhưng đổi `include_private` mà output đổi quyền riêng tư là dấu hiệu contract không an toàn.

#### `whenLoaded()`

```php
return [
    'id' => (string) $this->id,
    'customer' => CustomerResource::make(
        $this->whenLoaded('customer')
    ),
];

// Output: customer chỉ xuất hiện khi query layer đã eager load relation đó; resource không tự phát query.
```

**Bản chất.** `whenLoaded()` kiểm tra relation đã được load trên model hay chưa. Đây là seam giữa query plan và serializer, giúp tránh lazy-loading ngầm trong vòng lặp.

**Khi dùng.** Query layer phải quyết định include được phép, ví dụ `with('customer:id,name')`, và giữ foreign key cần cho hydration. Nếu relation không loaded, client nhận representation không có field đó; hãy document semantics này hoặc dùng endpoint contract riêng.

> [!WARNING]
> Khi kiểm tra, bật `Model::preventLazyLoading()` trong test và serialize list có relation chưa load; bài test phải không phát sinh query ngầm và field phải absent theo contract.

#### `whenCounted()`

```php
$orders = Customer::query()
    ->withCount('orders')
    ->paginate(20);

return CustomerResource::collection($orders);

// Trong resource:
'orders_count' => $this->whenCounted('orders'),
// Output: orders_count chỉ xuất hiện khi aggregate đã được load ở query layer.
```

**Bản chất.** `whenCounted()` serialize attribute count do `withCount()`/load count tạo ra. Nó không tự đếm và không làm rõ count scope nếu query không đặt scope.

**Khi dùng.** Đặt tên aggregate và filter rõ, ví dụ count chỉ tính active orders. Nếu client cần nhiều aggregate khác nhau, version field hoặc tách endpoint để tránh đổi nghĩa của cùng một key.

> [!IMPORTANT]
> `orders_count` và `visible_orders_count` không được dùng chung một key. Khi kiểm tra, count trong JSON phải khớp đúng scope query, không chỉ khớp tổng số record trong fixture.

#### `mergeWhen()`

```php
return [
    'id' => (string) $this->id,
    $this->mergeWhen($request->user()?->isAdmin(), [
        'internal_code' => $this->internal_code,
        'risk_level' => $this->risk_level,
    ]),
];
// Output: cả fragment admin được thêm hoặc bỏ nguyên khối; field public không bị trộn ngẫu nhiên.
```

**Bản chất.** `mergeWhen()` đưa nhiều key vào cùng một representation khi condition đúng. Nó phù hợp với fragment có schema liên quan, nhưng làm contract khó đọc nếu fragment chứa key trùng hoặc logic authorization phân tán.

**Khi dùng.** Group field theo capability/role có tên rõ và test cả hai nhánh. Tránh numeric keys và tránh nhiều `mergeWhen()` chồng nhau khiến thứ tự/ghi đè key không thể đoán.

> [!WARNING]
> Nếu hai fragment cùng chứa một key, thứ tự merge có thể che khuất dữ liệu mà không báo lỗi. Mỗi capability fragment cần key namespace hoặc test collision rõ ràng.

## Response envelope và pagination

#### `additional()`

```php
return OrderResource::collection($orders)
    ->additional([
        'meta' => [
            'request_id' => (string) $requestId,
            'schema' => 'orders.v1',
        ],
    ]);

// Output: top-level meta được thêm vào resource response mà không trộn vào từng order.
```

**Bản chất.** `additional()` gắn top-level data/meta/links vào resource response. Nó khác field trong `toArray()` và không nên dùng để trả dữ liệu phụ thuộc từng item.

**Khi dùng.** Dùng cho request ID, schema identifier, links hoặc metadata áp dụng cho toàn response. Giữ key ổn định; không thay đổi shape meta theo role mà không có contract/version rõ.

> [!NOTE]
> Khi kiểm tra, `request_id` phải xuất hiện đúng một lần ở top-level và không lặp trong từng item; client không nên phải dò metadata trong mảng `data`.

#### `with()`

```php
final class OrderResource extends JsonResource
{
    public function with(Request $request): array
    {
        return [
            'meta' => [
                'schema' => 'orders.v1',
            ],
        ];
    }
}
// Output: mỗi response của resource có top-level metadata theo resource contract.
```

**Bản chất.** `with()` định nghĩa thêm top-level data khi resource được trả về. Đây là resource-level default, khác `additional()` là metadata được thêm tại call site.

**Khi dùng.** Dùng metadata bất biến của resource contract. Dùng `additional()` cho context cụ thể của request như request ID hoặc links đã tính; tránh để `with()` truy vấn DB hoặc thực hiện side effect.

> [!IMPORTANT]
> `with()` và `additional()` có thể cùng ghi một top-level key. Chọn một owner cho `meta`/`links`; contract test phải phát hiện overwrite thay vì chấp nhận kết quả phụ thuộc thứ tự.

#### `response()`

```php
return OrderResource::make($order)
    ->response()
    ->setStatusCode(200)
    ->header('ETag', $etag)
    ->header('Vary', 'Accept');

// Output: representation giữ schema resource; transport status/header được đặt ở HTTP response layer.
```

**Bản chất.** `response()` lấy response object để điều chỉnh status, headers và transport metadata. Header/cache semantics không tự thay đổi field schema.

**Khi dùng.** Dùng khi cần ETag, content negotiation, cache scope hoặc status cụ thể. ETag phải đại diện cho đúng representation và authorization/cache scope; `304` không bỏ qua kiểm tra quyền.

> [!WARNING]
> Khi kiểm tra, cùng resource nhưng khác actor hoặc tenant không được dùng chung ETag nếu representation khác nhau. Test phải kiểm tra `Vary`, cache key và status khi `If-None-Match` khớp.

## Contract evolution

Thay đổi API cần phân biệt:

| Thay đổi | Rủi ro |
| --- | --- |
| Thêm field nullable/additive | Thường an toàn nếu client tolerant |
| Đổi field name/type/nullability | Breaking với consumer strict |
| Đổi enum/status/error code | Có thể phá switch hoặc retry policy |
| Đổi relationship từ object sang array | Breaking về shape và query expectation |
| Đổi pagination/meta/cursor | Có thể phá navigation và cache |
| Bỏ field sau deprecation window | Chỉ an toàn khi có telemetry consumer |

Version không chỉ là `/v1` và `/v2`. Media type, `Accept`, `Content-Type`, error schema, cursor format, enum semantics và deprecation header đều có thể là contract. Contract test nên kiểm tra cả field presence/absence, type, authorization branch, relationship include và pagination links.

## Ví dụ trọng tâm

```php
$orders = Order::query()
    ->where('tenant_id', $tenantId)
    ->with(['customer:id,name'])
    ->withCount(['items as visible_items_count' => fn ($query) =>
        $query->where('is_visible', true)
    ])
    ->orderByDesc('id')
    ->cursorPaginate(20);

return OrderResource::collection($orders)
    ->additional([
        'meta' => [
            'schema' => 'orders.v1',
            'request_id' => (string) $requestId,
        ],
    ]);

// Output: query scope/relationship/count được quyết định trước; resource chỉ serialize dữ liệu đã chuẩn bị.
```

Nếu client yêu cầu `include=customer`, server phải allowlist include, eager load đúng cột, authorize relationship và giữ giới hạn depth. Không để resource tự đọc relation theo input client vì serializer sẽ trở thành một query planner không được kiểm soát.

## So sánh API gần nghĩa

| API/chiến lược | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| `JsonResource::make()` | Một model thành representation | Không tự query/authorize |
| `Resource::collection()` | Nhiều model hoặc paginator | Envelope/links/meta phụ thuộc collection type |
| `toArray()` | Định nghĩa field schema | Không phải nơi đặt HTTP status/header |
| `when()` | Một field có điều kiện | Key absent khác key null |
| `whenLoaded()` | Relation đã được query trước | Không tự eager load |
| `whenCounted()` | Aggregate đã được load | Không tự tính count hoặc scope |
| `additional()` | Metadata tại call site | Không thay field/item schema |
| `with()` | Metadata mặc định của resource | Không nên phụ thuộc request side effect |
| `response()` | Status/header/cache transport | Không thay đổi authorization |
| `return $model` | Prototype/internal endpoint | Không phù hợp public contract ổn định |

## Lưu ý khi sử dụng

> [!WARNING]
> Resource serialization không thay authorization, tenant scope, validation hoặc database constraint.

> [!NOTE]
> Snapshot/contract test chỉ chứng minh output tại fixture hiện tại. Vẫn cần test policy branch, N+1/query count, pagination boundary và consumer compatibility.

- Không gọi query, dispatch job hoặc mutate model trong `toArray()`.
- Allowlist `include`, `fields`, `sort`, `filter` và giới hạn relationship depth/query cost.
- Giữ type, nullability, enum và date format ổn định; tiền nên có contract về minor unit/decimal.
- Eager load ở query layer, giữ foreign key cần cho relation và dùng `whenLoaded()` để ngăn lazy-loading.
- Khi thêm field nhạy cảm, review PII, cache scope, authorization và log/telemetry trước khi deploy.

## Tham khảo

- [Tài liệu Laravel 13 — Eloquent API Resources](https://laravel.com/docs/13.x/eloquent-resources)
- [Tài liệu Laravel 13 — Pagination](https://laravel.com/docs/13.x/pagination)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
