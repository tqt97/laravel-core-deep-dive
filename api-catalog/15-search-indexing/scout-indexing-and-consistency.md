# Scout, indexing và consistency

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; engine, queue, analyzer và replica consistency cần kiểm chứng runtime.

> [!IMPORTANT]
> Search index là projection, không phải canonical database. Mọi kết luận về freshness, authorization, delete/privacy và ranking phải phân biệt index state với DB state.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Searchable model và projection](#searchable-model-va-projection)
- [Query và indexing lifecycle](#query-va-indexing-lifecycle)
- [Drift, soft delete và rebuild](#drift-soft-delete-va-rebuild)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `searchableAs()` | Chọn index/collection name | Đổi tên là schema migration, không phải string refactor |
| `toSearchableArray()` | Project model thành search document | Field type, N+1, PII và schema drift |
| `shouldBeSearchable()` | Admission rule cho document | False có thể cần remove document cũ |
| `search()` | Tạo Scout search builder | Engine ranking/pagination/hydration khác Eloquent |
| Search builder `where()` | Filter candidate tại engine | Field phải filterable; không thay authorization |
| `searchable()` | Import/update projection | Queue/chunk/lag/retry và version ordering |
| `unsearchable()` | Remove document khỏi projection | Delete/update race và privacy retention |
| `withoutSyncingToSearch()` | Tắt sync tự động trong callback | DB/index drift cố ý tạo ra |
| `searchIndexShouldBeUpdated()` | Gate reindex lifecycle | Dependency thiếu làm document stale |
| `withTrashed()` | Include soft-deleted search records | Không phục hồi document đã purge |
| `onlyTrashed()` | Chỉ query soft-deleted records | Index state không chứng minh DB state |

## Searchable model và projection

#### `searchableAs()`

```php
public function searchableAs(): string
{
    return 'orders_'.app()->environment().'_v3';
}
// Output: mọi operation của model dùng index name versioned theo environment/schema.
```

**Bản chất.** `searchableAs()` xác định tên index/collection mà model dùng. Tên thường gắn với mapping, analyzer, synonym, alias hoặc tenant strategy.

**Khi dùng.** Dùng khi cần version schema, bounded context hoặc tách environment. Đổi tên phải coi là migration: tạo index mới, backfill, verify rồi chuyển traffic.

> [!IMPORTANT]
> Deploy code đổi index name trước khi backfill có thể làm search rỗng. Test index existence/mapping, document count, sample query và cutover/rollback path.

#### `toSearchableArray()`

```php
public function toSearchableArray(): array
{
    return [
        'id' => (string) $this->getKey(),
        'tenant_id' => (string) $this->tenant_id,
        'title' => $this->title,
        'status' => $this->status,
        'updated_at' => $this->updated_at?->timestamp,
    ];
}
// Output: document projection có type/tenant/status rõ để engine search/filter/sort.
```

**Bản chất.** Method là projection boundary từ Eloquent model sang document search. Nó quyết định field nào searchable/filterable/sortable và dữ liệu nào được sao chép khỏi DB.

**Khi dùng.** Chỉ đưa field cần cho search; chuẩn hóa type và thêm tenant/visibility/version khi cần. Eager-load mọi relation/accessor được dùng trước bulk import.

> [!WARNING]
> Projection có thể lộ PII hoặc tạo N+1. Test field allowlist, type mapping, missing relation, query count và document schema; index không tự áp policy DB.

#### `shouldBeSearchable()`

```php
public function shouldBeSearchable(): bool
{
    return $this->status === 'published'
        && $this->tenant?->search_enabled === true;
}
// Output: true cho document được phép tồn tại trong index; false yêu cầu lifecycle xử lý removal/update.
```

**Bản chất.** Đây là admission rule cho sync model vào index. Khi false, engine/lifecycle có thể remove document hoặc bỏ qua update; không nên giả định document cũ tự biến mất nếu event không phát.

**Khi dùng.** Dùng cho điều kiện indexability ổn định từ canonical state.

> [!IMPORTANT]
> Khi field status/tenant policy đổi, phải phát indexing intent/remove tương ứng. Test transition true→false và false→true, không chỉ create model.

## Query và indexing lifecycle

#### `search()`

```php
$results = Order::search($request->string('q')->toString())
    ->where('tenant_id', (string) $tenantId)
    ->paginate(20);
// Output: search result/paginator theo engine; ranking và hydration không phải Eloquent query semantics.
```

**Bản chất.** `search()` tạo Scout search builder và chuyển query sang configured engine. Ranking, typo tolerance, facets, pagination và model hydration phụ thuộc engine/package.

**Khi dùng.** Dùng cho full-text/relevance/typo/facet khi engine hỗ trợ. Với dữ liệu nhạy cảm, filter tenant tại engine rồi re-check authorization/canonical state trước serialize.

> [!WARNING]
> Search result có thể stale hoặc chứa ID record đã đổi quyền. Không coi candidate result là authorization proof; test empty index, engine timeout, stale document và hydration missing.

#### Search builder `where()`

```php
$results = Order::search('invoice')
    ->where('tenant_id', (string) $tenantId)
    ->where('status', 'published')
    ->get();
// Output: engine chỉ trả candidate khớp filter đã index; field type/engine semantics quyết định kết quả.
```

**Bản chất.** `where()` trên Scout là filter gửi tới search engine, không phải Query Builder `where()`. Field phải được index/filterable đúng kiểu.

**Khi dùng.** Dùng filter để giảm candidate set và bảo vệ tenant/visibility query path; vẫn authorize canonical resource.

> [!IMPORTANT]
> Filter field bị thiếu mapping, sai type hoặc stale có thể trả thiếu/thừa. Test tenant isolation, numeric/date/string semantics và filter ngoài engine capability.

#### `searchable()`

```php
Order::query()
    ->where('tenant_id', $tenantId)
    ->where('status', 'published')
    ->searchable();
// Output: các model trong scope được import/update vào index; có thể sync hoặc queue tùy config.
```

**Bản chất.** `searchable()` biến model/collection/query thành indexing operation. Queue configuration, chunk size, engine bulk API và retry quyết định khi nào projection visible.

**Khi dùng.** Dùng cho backfill/reindex có scope, correlation ID và lag metric; tạo index mới rồi import trước cutover.

> [!WARNING]
> Lệnh không giới hạn có thể làm queue/engine quá tải. Test partial failure, retry ordering, duplicate import, rate limit provider và document count sau import.

#### `unsearchable()`

```php
$order->unsearchable();
// Output: document của order được yêu cầu remove khỏi search projection; DB record không tự bị xóa.
```

**Bản chất.** `unsearchable()` gỡ model khỏi index. Delete có thể race với update job đang queue, khiến document cũ quay lại nếu không có version/order guard.

**Khi dùng.** Dùng trong delete/retention/privacy erasure có scope rõ.

> [!IMPORTANT]
> Với privacy deletion, verify primary index, replica, cache, suggestion và provider retention/backup. Test delete→late update race và ensure stale document không resurrect.

## Drift, soft delete và rebuild

#### `withoutSyncingToSearch()`

```php
Order::withoutSyncingToSearch(function () use ($orders): void {
    foreach ($orders as $order) {
        $order->updateQuietly(['status' => 'archived']);
    }
});
// Output: DB batch chạy mà automatic search sync bị tắt trong callback; index có thể stale sau đó.
```

**Bản chất.** API tạm tắt automatic synchronization trong callback. Nó tối ưu bulk maintenance nhưng cố ý mở consistency gap DB/index.

**Khi dùng.** Dùng khi có batch boundary và bước reindex/verify sau đó; callback failure phải có replay plan.

> [!WARNING]
> Đừng dùng trong request user-facing nếu không có repair path. Test callback throw, partial DB commit, reindex scope và visibility lag.

#### `searchIndexShouldBeUpdated()`

```php
public function searchIndexShouldBeUpdated(): bool
{
    return $this->wasChanged(['title', 'status', 'updated_at']);
}
// Output: lifecycle chỉ phát update khi dependency projection được coi là thay đổi.
```

**Bản chất.** Đây là optimization gate cho reindex lifecycle. Nó chỉ an toàn khi dependency list bao phủ mọi field trực tiếp, accessor, relation và policy state trong projection/admission.

**Khi dùng.** Dùng để giảm indexing noise khi model có metadata không liên quan.

> [!IMPORTANT]
> `wasChanged()` của model cha không biết relation/tenant policy đổi. Phát indexing intent từ transaction/event của relation hoặc chạy reconciliation định kỳ.

#### `withTrashed()` và `onlyTrashed()`

```php
$all = Order::search('invoice')->withTrashed()->get();
$deleted = Order::search('invoice')->onlyTrashed()->get();
// Output: query mở rộng/lọc soft-deleted document theo engine/config; không tự restore hoặc purge index.
```

**Bản chất.** `withTrashed()` include document soft-deleted; `onlyTrashed()` chỉ lấy nhóm đó. Đây là query-time scope, không chứng minh document còn trong index hay record còn hợp lệ trong DB.

**Khi dùng.** Dùng cho admin recovery/reconciliation có authorization, retention và canonical DB check.

> [!WARNING]
> Nếu document đã purge khỏi engine, thêm `withTrashed()` không phục hồi nó. Không public “trash search” nếu index chứa dữ liệu nhạy cảm hoặc soft-delete policy chưa rõ.

## Flow tham khảo

```php
$results = Order::search($request->string('q')->toString())
    ->where('tenant_id', (string) $tenantId)
    ->where('status', 'published')
    ->paginate(20);

$orders = $results->getCollection()
    ->filter(fn (Order $order) => $this->authorize('view', $order) === null);
// Output: engine lọc candidate; application re-check policy trước khi serialize response.
```

Flow này không biến search filter thành authorization. Khi index lag, canonical DB/policy phải quyết định response cuối; khi cần read-after-write, trả trạng thái pending hoặc đọc writer path theo contract.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Version index/schema | `searchableAs()` | Đổi tên trực tiếp có thể làm search rỗng |
| Định nghĩa document | `toSearchableArray()` | Không trả model tùy ý cho engine |
| Admission indexability | `shouldBeSearchable()` | False cần xử lý remove document |
| Full-text/relevance | `search()` | Không có Eloquent ranking semantics |
| Tenant/visibility filter | Search builder `where()` + auth | Filter không thay policy canonical |
| Backfill/reindex | `searchable()` | Cần chunk/lag/retry/partial failure |
| Remove projection | `unsearchable()` | Không xóa DB và có delete/update race |
| Bulk DB change không sync | `withoutSyncingToSearch()` | Phải có reindex/verify sau đó |
| Soft-deleted recovery | `withTrashed()`/`onlyTrashed()` | Không restore/purge document đã mất |

## Giới hạn bằng chứng

- **Static evidence:** projection, query, indexing lifecycle, soft-delete và consistency cards được đối chiếu với rule và Scout docs.
- **Chưa có runtime evidence:** chưa chạy engine adapter, analyzer/mapping, queue import, replica lag, delete race hoặc provider outage.
- **Khi tích hợp:** test document schema/count, tenant isolation, ranking/filter type, indexing lag, version ordering, delete privacy, reindex cutover và canonical authorization.

## Tham khảo

- [Laravel Scout](https://laravel.com/docs/13.x/scout)
- [Search indexing consistency trong repo](../../docs/REFERENCES.md)
