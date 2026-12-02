# Collection, LazyCollection và truy vấn theo lô

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải xác định receiver là Collection, Eloquent Builder hay Query Builder trước khi suy luận memory, SQL, exception và lifecycle.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn đúng nơi chạy phép biến đổi](#chon-dung-noi-chay-phep-bien-doi)
- [Tra cứu đúng một phần tử](#tra-cuu-dung-mot-phan-tu)
- [Biến đổi Collection hữu ích](#bien-doi-collection-huu-ich)
- [LazyCollection và nguồn dữ liệu lớn](#lazycollection-va-nguon-du-lieu-lon)
- [`chunkById` khác offset chunk](#chunkbyid-khac-offset-chunk)
- [Bộ lọc nhanh](#bo-loc-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Rủi ro cần kiểm soát |
| --- | --- | --- |
| Collection, filter, first | Biến đổi/lookup eager trong PHP | Dữ liệu đã materialize; không giảm số row database đã đọc |
| LazyCollection, collect, Collection::lazy | Tạo hoặc trì hoãn pipeline | Lazy không hoàn tác memory cost và không làm side effect retry-safe |
| partition, keyBy, mapWithKeys, mapInto | Phân nhóm, lập index và project object | Key trùng có thể ghi đè; constructor/type failure cần được xử lý |
| ensure, pipe, pipeThrough, when | Assertion và compose pipeline | Output callback có thể đổi type hoặc ẩn side effect |
| unique, uniqueStrict, sliding, get, all | Lọc duplicate, window và chuyển output | Strictness, memory và materialization khác nhau |
| cursor, lazy, lazyById, chunkById | Đọc tập lớn theo cursor/batch/key | Relation loading, offset drift và cursor column phải được kiểm soát |
## Chọn đúng nơi chạy phép biến đổi


#### `Collection`

```php
$orders = collect($rows);
$open = $orders->where('status', 'open')->values();
// Output: toàn bộ rows đã materialize trong memory; open là Collection mới.
```

**Bản chất.** Collection là eager, mọi item đã tồn tại trong memory trước khi pipeline chạy. Nó khác Eloquent Builder ở chỗ method như `filter()` không sửa SQL và không giảm rows database đã đọc.

**Khi dùng.** Dùng cho tập nhỏ/vừa hoặc dữ liệu đã hydrate; chuyển filter/aggregate xuống DB khi semantics có thể thực hiện bằng SQL.

> [!NOTE]
> Với `get()->filter()`, query count vẫn là 1 nhưng peak memory chứa toàn bộ result trước khi lọc. Nếu filter được đẩy xuống Builder, số row/bytes trả về phải giảm; đây là tiêu chí chọn API cho export lớn.

#### `filter()`

```php
$visible = collect($posts)->filter(
    fn (Post $post) => $post->published_at !== null && $post->is_public,
)->values();
// Output: chỉ giữ item callback trả truthy; key cũ được giữ cho tới khi values().
```

**Bản chất.** `filter()` chạy predicate trong PHP và giữ key gốc; nó không phải SQL WHERE và không gọi model authorization.

**Khi dùng.** Dùng cho logic presentation/domain sau khi đã load đúng tập; dùng `where()`/scope ở Builder nếu điều kiện có thể đẩy xuống database.

> [!NOTE]
> Nếu pipeline bị iterate lại, predicate có thể chạy lại trên cùng item; giữ callback thuần vì side effect sẽ bị nhân đôi.

#### `LazyCollection`

```php
$rows = LazyCollection::make(function () use ($handle): Generator {
    while (($row = fgetcsv($handle)) !== false) {
        yield $row;
    }
});
$rows->take(100)->each($consume);
// Output: generator chỉ đọc tới số item consumer yêu cầu; chưa materialize toàn file.
```

**Bản chất.** LazyCollection trì hoãn việc lấy item cho tới khi iterate/terminal operation. Nó giảm peak memory nhưng không làm I/O, callback hoặc source generator trở thành retry-safe.

**Khi dùng.** Dùng cho file/stream/cursor hoặc pipeline lớn; tránh `all()`, `collect()` hoặc operation làm materialize lại toàn bộ nguồn.

> [!NOTE]
> Một generator có thể chỉ đọc được một lần; replay pipeline có thể lặp I/O hoặc side effect.

| Đầu vào | Xử lý ở đâu | Dùng khi | Rủi ro thường gặp |
| --- | --- | --- | --- |
| `Collection` | PHP, toàn bộ items đã nằm trong memory | Tập kết quả nhỏ/vừa, cần nhiều phép biến đổi linh hoạt | `filter()` không giảm rows đọc từ DB; memory tăng theo số items |
| `LazyCollection` | PHP tuần tự, mỗi phần tử được yield khi cần | Đọc file lớn hoặc stream dữ liệu | Bước sau có thể materialize; pipeline vẫn chịu backpressure/IO limits |
| Eloquent/Query Builder | Database trước khi trả rows | Lọc, aggregate, sort, paginate, lock | Semantics SQL/driver; model events khác bulk path |
| `chunkById` / `lazyById` | Nhiều truy vấn theo key | Quét/update tập lớn và tránh offset drift | Không phải snapshot; key cần ổn định và điều kiện OR phải nhóm |

Quy tắc thực tế: đẩy filter/aggregate xuống DB khi đó là semantics truy vấn; dùng Collection cho logic trong PHP; dùng LazyCollection khi nguồn có thể đọc tăng dần và consumer không giữ toàn bộ output.

## Tra cứu đúng một phần tử


#### `first()`

```php
$matching = collect($alreadyLoaded)->first(
    fn (array $row) => $row['active'] === true,
);
// Output: item đầu tiên match hoặc null; Collection không query database.
```

**Bản chất.** Collection `first()` duyệt item đã có trong memory và trả item đầu tiên match. Semantics exception khác Builder/Eloquent.

**Khi dùng.** Dùng cho optional lookup trong tập đã load; nếu thiếu là lỗi, dùng `firstOrFail()` của đúng lớp receiver.

> [!NOTE]
> `first()` chỉ rút một item từ Collection đã có trong memory; nó không thể giảm số row mà `get()` đã đọc hoặc hydrate trước đó.

#### `firstOrFail()`

```php
$matching = collect($alreadyLoaded)->firstOrFail(
    fn (array $row) => $row['active'] === true,
);
// Output: item đầu tiên match; thiếu item ném ItemNotFoundException.
```

**Bản chất.** Collection `firstOrFail()` chỉ assert có ít nhất một item match; nó không assert chỉ có một item.

**Khi dùng.** Dùng khi thiếu item là lỗi của pipeline in-memory; không dùng để thay query-level 404 nếu tập chưa được load đúng scope.

> [!NOTE]
> `Collection::firstOrFail()` fail trên tập in-memory và có exception semantics khác Eloquent; chỉ dùng nó sau khi query boundary đã load đúng scope.

#### `sole()`

```php
$matching = collect($alreadyLoaded)->sole(
    fn (array $row) => $row['active'] === true,
);
// Output: đúng một item match; thiếu hoặc nhiều item đều ném exception.
```

**Bản chất.** Collection `sole()` kiểm tra cardinality trên tập đã materialize, khác query `sole()` ở cost và exception class.

**Khi dùng.** Dùng cho invariant của tập in-memory; nếu invariant phải bền vững giữa request, dùng unique constraint/database query.

> [!NOTE]
> Nếu duplicate là lỗi domain, `first()` sẽ che mất bằng chứng; dùng `sole()` hoặc unique constraint tùy invariant cần bảo vệ.

#### `hasSole()`

```php
$exactlyOne = collect($alreadyLoaded)->hasSole(
    fn (array $row) => $row['active'] === true,
);
// Output: true khi có đúng một item match, false khi thiếu hoặc có nhiều.
```

**Bản chất.** `hasSole()` là predicate boolean, không ném lỗi cardinality như `sole()` và không trả item.

**Khi dùng.** Dùng khi chỉ cần quyết định boolean; nếu cần item và failure rõ, dùng `sole()`.

> [!NOTE]
> Tập rỗng trả false; đây không phải bằng chứng database không có row ngoài tập đã load.

| API | Lớp | Trường hợp thiếu/nhiều | Ghi chú |
| --- | --- | --- | --- |
| `first()` | Collection/Builder | `null` nếu thiếu; Builder lấy phần tử đầu | Query cần order tường minh nếu “đầu tiên” có ý nghĩa |
| `firstOrFail()` | Collection/Query Builder/Eloquent Builder | Ném exception riêng theo lớp | Collection ném `ItemNotFoundException`; Eloquent ném `ModelNotFoundException`; Query Builder ném `RecordNotFoundException` |
| `sole()` | Collection/Query Builder/Eloquent Builder | Thiếu hoặc nhiều hơn một đều lỗi | Collection dùng `ItemNotFoundException`/`MultipleItemsFoundException`; query dùng `RecordsNotFoundException`/`MultipleRecordsFoundException`; không tạo unique constraint |
| `hasSole()` | Collection | Boolean | Kiểm tra đúng một item theo predicate/key mà không trả item |

Không suy rộng exception từ một lớp sang lớp khác chỉ vì tên method giống nhau. `sole()` ở query có thể cần đọc thêm để xác định có hàng thứ hai; invariant vẫn nên được bảo vệ bằng unique index.

```php
$user = User::query()
    ->where('email', $email)
    ->sole();

$matching = collect($alreadyLoaded)->firstOrFail(
    fn (array $row) => $row['active'] === true,
);
// Output: query `sole()` yêu cầu đúng một row; Collection fallback trả item đầu tiên match hoặc ném lỗi nếu thiếu.
```

## Biến đổi Collection hữu ích


#### `partition($callback)`

```php
[$paid, $other] = collect($orders)->partition(
    fn (Order $order) => $order->status === 'paid',
);
// Output: hai Collection giữ nguyên item; paid chứa item callback trả true.
```

**Bản chất.** `partition()` trả đúng hai Collection theo predicate, khác `filter()` ở chỗ giữ cả nhánh true và false.

**Khi dùng.** Dùng khi cả hai nhánh cần dùng lại cùng collection đã materialize. Nếu dataset vượt memory budget, chuyển predicate xuống SQL hoặc stream; `partition()` không làm giảm số row đã đọc từ DB.

> [!NOTE]
> Callback phải chạy đúng một lần trên từng item đã materialize và hai partition phải chứa đủ tổng số item ban đầu. `partition()` không giảm số row database đã đọc; muốn giảm input phải lọc ở Builder trước.

#### `keyBy($key)`

```php
$ordersById = collect($orders)->keyBy('id');
// Output: map có key là id; nếu trùng key, item sau ghi đè item trước.
```

**Bản chất.** `keyBy()` tạo lookup map, không group các item cùng key. Duplicate key bị mất dấu nếu caller không kiểm tra trước.

**Khi dùng.** Dùng cho lookup O(1) trong tập đã load; dùng `groupBy()` nếu cần giữ mọi item có cùng key.

> [!NOTE]
> Nếu key là business identity, assertion phải phát hiện duplicate trước khi biến thành map; `keyBy()` tự giữ item sau cùng nên có thể che mất dữ liệu trùng. Unique index ở DB mới bảo vệ invariant giữa nhiều request.

#### `mapWithKeys($callback)`

```php
$totals = collect($orders)->mapWithKeys(
    fn (Order $order) => [$order->id => $order->total_minor],
);
// Output: mỗi callback trả một cặp key/value; key trùng sẽ ghi đè.
```

**Bản chất.** `mapWithKeys()` vừa transform vừa định nghĩa key, khác `map()` ở shape output.

**Khi dùng.** Dùng để dựng dictionary rõ ràng; nếu duplicate key là lỗi, kiểm tra trước hoặc dùng aggregate/group.

> [!NOTE]
> Callback trả nhiều cặp hoặc trả shape không phải một associative pair sẽ làm output sai; kiểm tra duplicate key nếu key có ý nghĩa identity.

#### `mapInto($class)`

```php
$commands = collect($rows)->mapInto(CreateOrderData::class);
// Output: mỗi item được truyền vào constructor của CreateOrderData.
```

**Bản chất.** `mapInto()` biến từng item thành instance của class đích; constructor là contract runtime của phép biến đổi.

**Khi dùng.** Dùng cho DTO/value object có constructor ổn định; validation input nên diễn ra trước khi map.

> [!NOTE]
> Constructor throw ở một item sẽ dừng toàn bộ pipeline; không dùng cho input chưa được kiểm soát.

#### `ensure($type)`

```php
$users = collect($models)->ensure(User::class);
// Output: trả Collection sau khi assert mọi item là User; sai type ném UnexpectedValueException.
```

**Bản chất.** `ensure()` là runtime type assertion cho collection, không phải HTTP validation hay schema enforcement.

**Khi dùng.** Dùng sau boundary đã tạo object; không dùng để tin tưởng payload client mà chưa validate.

> [!NOTE]
> Với collection rỗng, `ensure()` vẫn pass vì không có item để kiểm tra. Nếu invariant yêu cầu phải có dữ liệu, ghép `isNotEmpty()`/`sole()` và viết test riêng cho input rỗng.

#### `pipe($callback)`

```php
$summary = collect($orders)->pipe(
    fn (Collection $orders) => $orders->groupBy('status')->map->count(),
);
// Output: callback nhận toàn Collection và có thể trả về kiểu khác Collection.
```

**Bản chất.** `pipe()` chuyển collection vào một callback và trả nguyên kết quả callback, khác method chain luôn kỳ vọng Collection.

**Khi dùng.** Dùng để đặt ranh giới giữa collection pipeline và projector/domain function; tránh callback có side effect ẩn.

> [!NOTE]
> `pipe()` có thể trả scalar, DTO hoặc response; sau ranh giới này không được mặc định rằng fluent Collection API vẫn còn.

#### `pipeThrough([...])`

```php
$result = collect($orders)->pipeThrough([
    fn (Collection $items) => $items->filter->is_public,
    fn (Collection $items) => $items->pluck('id')->all(),
]);
// Output: output của bước trước truyền vào bước sau; bước cuối có thể trả array.
```

**Bản chất.** `pipeThrough()` compose các callback tuần tự, nhưng không tự đảm bảo type giữa các bước.

**Khi dùng.** Dùng cho pipeline tái sử dụng có bước thuần; đặt tên bước hoặc DTO rõ nếu pipeline dài.

> [!NOTE]
> Mỗi callback phải nhận đúng shape của bước trước và trả shape mà bước sau yêu cầu; nếu callback 1 trả scalar thay vì Collection, callback 2 phải fail rõ ở unit test thay vì lỗi mơ hồ cuối pipeline.

#### `when($condition, $callback)`

```php
$result = collect($orders)->when(
    $includeArchived,
    fn (Collection $items) => $items->whereNotNull('archived_at'),
);
// Output: callback chỉ chạy khi condition truthy; collection vẫn được trả về.
```

**Bản chất.** `when()` là conditional pipeline trong memory; nó không thay conditional query builder và callback có thể trả output khác nếu viết không cẩn thận.

**Khi dùng.** Dùng cho filter presentation nhỏ; với query lớn, dùng `Builder::when()` trước khi execute để điều kiện chạy ở database.

> [!NOTE]
> Cùng tên `when()` nhưng receiver Collection và Builder có cost/side effect khác nhau.

| `API` | Input → output | Side effect/giới hạn |
| `---` | --- | --- |
| `partition($callback)` | Collection → hai Collection | Materialized; callback chạy trên từng item |
| `keyBy($key)` | Collection → map theo key | Key trùng: phần tử sau thay phần tử trước |
| `mapWithKeys($callback)` | Collection → Collection key/value | Mỗi callback nên trả một cặp; key trùng có thể ghi đè |
| `mapInto($class)` | Collection → object của class đích | Mỗi item truyền thành argument constructor; constructor failure dừng phép biến đổi |
| `ensure($type)` | Collection → Collection | Ném `UnexpectedValueException` nếu item không đúng type; assertion runtime chứ không thay validation input |
| `pipe($callback)` | Collection → kết quả bất kỳ | Chuyển collection cho một callback |
| `pipeThrough([...])` | Collection → kết quả cuối | Chạy closure tuần tự; kết quả trung gian không nhất thiết là Collection |
| `when($condition, $callback)` | Collection → Collection hoặc callback result | Conditional pipeline; giữ callback ngắn và tránh ẩn query side effect |
| `sliding($size, $step)` | Collection → các cửa sổ con | Hữu ích cho batch/window nhỏ; Collection nguồn vẫn ở memory |

```php
$byStatus = Order::query()
    ->where('created_at', '>=', now()->subDay())
    ->get(['id', 'status', 'total_minor'])
    ->groupBy('status');
// Output: rows được hydrate trước rồi group trong memory theo status.

[$paid, $other] = collect($orders)->partition(
    fn (Order $order) => $order->status === 'paid',
);
```

Nếu truy vấn có thể trả hàng trăm nghìn rows, `get()->groupBy()` thường là dấu hiệu đang materialize dữ liệu quá lớn. Dùng `groupBy` SQL, aggregate hoặc cursor/chunk tùy yêu cầu.

## LazyCollection và nguồn dữ liệu lớn


#### `collect($items)`

```php
$items = collect(['01', '02', '03']);
$result = $items->map(fn (string $id) => (int) $id)->all();
// Output: [1, 2, 3]
```

**Bản chất.** `collect()` tạo một `Collection` eager từ array hoặc iterable. Mọi item đã được đưa vào memory trước khi `map()` chạy; nó không liên quan đến việc mở cursor database.

**Khi dùng.** Dùng để bắt đầu pipeline PHP với dữ liệu nhỏ hoặc đã được đọc từ boundary khác. Nếu input là query lớn, đừng gọi `get()->collect()` chỉ để đổi kiểu xử lý.

> [!NOTE]
> `collect()` không copy sâu object bên trong; mutate một object trong Collection vẫn mutate cùng instance được tham chiếu ở nơi khác.

#### `Collection::lazy()`

```php
$orders = Order::query()->get()->lazy()->take(100);
// Output: lazy các bước sau, nhưng get() đã materialize toàn bộ orders trước đó.
```

**Bản chất.** `Collection::lazy()` bọc Collection đã có thành LazyCollection; nó không hoàn tác memory cost của `get()`.

**Khi dùng.** Dùng để trì hoãn transform cho đến khi consumer thực sự duyệt; với DB lớn, đo peak memory và chuyển sang `cursor()`/`lazy()` trên Builder nếu collection đã materialize gây OOM.

> [!NOTE]
> `Collection::lazy()` chỉ trì hoãn iteration trên dữ liệu đã có; `collect($query->get())->lazy()` vẫn trả toàn bộ row về memory trước. Hãy đo peak memory và query count để phân biệt nó với `cursor()`/`lazyById()`.

#### `LazyCollection::make($generator)`

```php
$rows = LazyCollection::make(fn () => yield from readCsv($path));
$rows->each($consume);
// Output: source chỉ được consume khi each() iterate.
```

**Bản chất.** `make()` bọc iterable/generator thành lazy pipeline, nên source lifecycle và replay behavior thuộc callback.

**Khi dùng.** Dùng cho file/stream tự sinh; đóng resource và tránh callback có side effect không idempotent.

> [!NOTE]
> Generator có thể giữ file handle, cursor hoặc state một lần đọc; retry/iterate lại phải định nghĩa lifecycle và khả năng mở lại source.

#### `tapEach($callback)`

```php
$seen = [];
$result = LazyCollection::make([10, 20])
    ->tapEach(fn (int $value) => $seen[] = $value)
    ->take(1)
    ->all();
// Output: result = [10], seen = [10]
```

**Bản chất.** `tapEach()` gắn một callback quan sát vào lazy pipeline; callback chỉ chạy khi downstream thực sự yêu cầu item.

**Khi dùng.** Dùng cho progress counter hoặc debug nhẹ. Không dùng để gửi email, charge tiền hoặc ghi side effect không idempotent vì pipeline có thể không consume hết hoặc bị iterate lại.

> [!NOTE]
> Đặt `tapEach()` trước `take()` nghĩa là chỉ những item được lấy mới được tap; đặt sau `take()` sẽ giới hạn số item trước khi callback.

#### `cursor()`

```php
$orders = Order::query()->where('status', 'pending')->cursor();
foreach ($orders as $order) {
    process($order);
}
// Output: model được yield tuần tự từ một query; relations lazy trong loop có thể tạo N+1.
```

**Bản chất.** `cursor()` dùng LazyCollection để hydrate từng model và không eager load relations. PDO/driver có thể buffering nên cần đo trên topology thật.

**Khi dùng.** Dùng cho scan read-only tuần tự không cần eager load. Nếu cần relation eager load, update/delete cùng tập hoặc checkpoint/resume, chọn `lazyById()` thay vì `cursor()`.

> [!NOTE]
> Truy cập relation trong vòng lặp `cursor()` phải giữ query count ở mức dự kiến; nếu mỗi model phát thêm query, đó là N+1. Khi cần eager load theo batch, chuyển sang `lazy()`/`lazyById()` và đo memory trên driver thật.

#### `lazy($chunkSize)`

```php
$ids = User::query()->where('active', true)->lazy(500)
    ->map(fn (User $user) => $user->getKey())
    ->take(3)
    ->all();
// Output: [101, 102, 103] (ví dụ); query tiếp theo chỉ mở khi consumer cần batch kế.
```

**Bản chất.** `lazy()` trên Eloquent Builder thực hiện nhiều query theo batch rồi trả về `LazyCollection`, khác `cursor()` ở chỗ mỗi batch có thể eager load relation và giải phóng model batch trước.

**Khi dùng.** Dùng khi muốn giữ memory ổn định bằng các query chunk và predicate/order ổn định. Khi callback thay đổi key/filter, `lazy()` có thể skip/duplicate; dùng `lazyById()` và lưu checkpoint để có tiêu chí kiểm chứng rõ.

> [!NOTE]
> `lazy()` không phải snapshot; row insert/delete giữa các batch có thể làm kết quả thay đổi.

#### `lazyById($size, $column, $alias)`

```php
$orders = Order::query()->where('status', 'pending')->lazyById(500);
$orders->each(fn (Order $order) => $order->update(['status' => 'processed']));
// Output: các batch tiến theo key, phù hợp hơn offset khi đang update rows.
```

**Bản chất.** `lazyById()` chia query theo khóa và yield dần; key cần ổn định, indexed và điều kiện OR phải được group.

**Khi dùng.** Dùng cho scan/update lớn; không coi nó là snapshot transaction và không update cursor column tùy tiện.

> [!NOTE]
> Nếu callback thay đổi chính cursor column hoặc key không có index, batch có thể bỏ sót row hoặc quét lặp; chọn cột cursor bất biến.


#### `chunkBy()`

```php
$groups = collect(['a', 'a', 'b', 'b', 'a'])
    ->chunkBy(fn (string $value) => $value)
    ->all();
// Output: [['a', 'a'], ['b', 'b'], ['a']]
```

**Bản chất.** `chunkBy()` cắt tại điểm key liền kề thay đổi. Nó khác `groupBy()` ở chỗ không gom hai đoạn cùng key nếu chúng bị ngăn bởi key khác.

**Khi dùng.** Dùng cho log/event stream đã được sắp xếp hoặc dữ liệu cần giữ các run liên tiếp. Dùng `groupBy()` nếu mục tiêu là gom toàn bộ occurrence theo key.

> [!NOTE]
> `chunkBy()` không tự sort input; cùng một key xuất hiện ở hai đoạn sẽ tạo hai chunk khác nhau.

#### `groupBy($groupBy)`

```php
$byStatus = collect(['new', 'paid', 'new'])
    ->groupBy(fn (string $status) => $status);
// Output: mọi occurrence cùng key được gom chung: new => ['new', 'new']; paid => ['paid'].
```

**Bản chất.** `groupBy()` materialize map theo key và gom mọi item cùng key, không giữ khái niệm “đoạn liên tiếp” như `chunkBy()`. Nó chạy trong PHP trên tập đã có trong memory.

**Khi dùng.** Dùng cho nhóm nhỏ cần truy cập theo key; nếu mục tiêu là aggregate/filter ở database hoặc dữ liệu lớn, dùng SQL `GROUP BY` hoặc stream/chunk phù hợp.

> [!NOTE]
> Cùng một key xuất hiện ở đầu và cuối input phải nằm trong cùng group; nếu cần giữ hai đoạn riêng, chọn `chunkBy()` thay vì `groupBy()`.

| `API` | Hành vi | Chọn khi |
| `---` | --- | --- |
| `collect($items)` | Tạo Collection đã materialized | Nguồn vốn nhỏ hoặc đã ở memory |
| `Collection::lazy()` | Tạo LazyCollection từ Collection hiện có | Muốn lazy ở các bước sau; không giảm memory đã dùng để tạo Collection |
| `LazyCollection::make($generator)` | Bọc iterable/generator | Đọc stream, file hoặc nguồn tự sinh |
| `tapEach($callback)` | Gắn callback chạy lười trên từng item được consumer lấy | Đo tiến độ/log nhẹ mà giữ item; side effect chỉ chạy khi iterate và có thể chạy lại nếu pipeline bị replay |
| `cursor()` | Một truy vấn; hydrate từng model khi iterate | Đọc tuần tự và không cần eager load relations |
| `lazy($chunkSize)` | Nhiều truy vấn theo offset/chunk theo API | Quét tuần tự khi dataset không bị thay đổi gây lệch offset |
| `lazyById($size, $column, $alias)` | Chunk theo khóa tăng/giảm | Quét/update rows khi dữ liệu có thể đổi trong lúc chạy |

`cursor()` không eager load relationships; truy cập relation trong vòng lặp có thể tạo N+1. Driver/PDO có thể buffer result nên một model tại một thời điểm không nhất thiết đồng nghĩa memory luôn hằng số với mọi driver/data volume. Đo trên connection thật.

### Vì sao chunk theo giá trị liền kề khác group theo key

Laravel 13 thêm `Collection::chunkBy($key)` và `LazyCollection::chunkBy($key)`. Nó bắt đầu chunk mới mỗi khi key được chọn đổi; cùng key xuất hiện lại sau một chunk khác thì thuộc chunk mới, khác `groupBy()` vốn gom mọi occurrence cùng key:

```php
$groups = collect(['a', 'a', 'b', 'b', 'a'])
    ->chunkBy(fn (string $value) => $value);
// Output: [['a', 'a'], ['b', 'b'], ['a']]; cùng key không liên tiếp tạo chunk mới.
// [['a', 'a'], ['b', 'b'], ['a']]
```

Hữu ích cho stream đã sắp xếp theo phase/status/key và cần giữ thứ tự gốc. Không thay SQL `GROUP BY`/aggregate; với LazyCollection, callback/group chỉ chạy khi consumer iterate, và materialize từng chunk vẫn tốn memory theo chunk lớn nhất.

Lazy pipeline chỉ chạy khi iterate/terminal được gọi. Với generator một lần, đọc stream, hoặc closure có side effect, đừng giả định có thể lặp `LazyCollection` nhiều lần mà không tiêu thụ nguồn/side effect lần nữa; giữ pipeline thuần và materialize có chủ đích nếu cần replay.

`tapEach()` khác `each()`: callback của `tapEach()` chỉ chạy khi phần tử được consumer kéo qua, còn `each()` thực thi ngay toàn bộ lượt duyệt. Dùng `tapEach()` cho metric/progress khi stream thực sự được tiêu thụ; tránh gửi notification/thanh toán trong callback vì terminal hoặc replay có thể khiến side effect chạy nhiều lần.

#### `each($callback)`

```php
$seen = [];
collect(['new', 'paid'])->each(function (string $status) use (&$seen): void {
    $seen[] = $status;
});
// Output: callback chạy ngay cho toàn bộ item; $seen === ['new', 'paid'] và method trả lại collection.
```

**Bản chất.** `each()` là terminal iteration eager trên Collection; callback chạy trong lượt gọi hiện tại và collection được trả lại để tiếp tục chain. Với `LazyCollection`, việc gọi terminal này bắt đầu tiêu thụ nguồn.

**Khi dùng.** Dùng cho side effect đã được giới hạn và idempotent trên tập đã materialize; dùng `tapEach()` nếu muốn side effect chỉ chạy theo lượng item consumer thực sự lấy.

> [!WARNING]
> Retry hoặc gọi lại `each()` sẽ lặp side effect. Không đặt thanh toán/gửi notification không idempotent trong callback nếu không có deduplication key.

`remember()` cho phép đọc lại LazyCollection bằng cách cache các item đã yield. Đây là cache trong memory theo số item đã đi qua: tiện khi nguồn chỉ đọc được một lần nhưng cần replay tập nhỏ, còn với export lớn có thể phá mục tiêu tiết kiệm memory của lazy pipeline. Đừng nhầm với `Cache::remember()` vốn lưu giá trị trong cache store.

#### `remember()`

```php
$source = LazyCollection::make(function (): Generator {
    yield from ['a', 'b', 'c'];
});

$replayable = $source->remember();
$firstPass = $replayable->take(2)->all();
$secondPass = $replayable->all();
// Output: item đã yield được cache để lần đọc sau dùng lại; cache tăng theo số item đã tiêu thụ.
```

**Bản chất.** `remember()` đặt một lớp cache trong memory trên `LazyCollection`, giúp replay các item đã được yield từ nguồn one-shot. Nó không tạo persistent cache và không làm nguồn bên ngoài trở nên idempotent.

**Khi dùng.** Dùng cho stream nhỏ cần đọc lại trong cùng process; không dùng cho export lớn hoặc worker sống lâu nếu số item không có bounded limit.

> [!WARNING]
> Hãy đo `memory_get_peak_usage()` khi replay một stream lớn; nếu memory tăng theo số item đã đọc, đó là semantics đúng của `remember()`, không phải lazy pipeline còn bounded.

```php
Order::query()
    ->where('status', 'pending')
    ->lazyById(500)
    ->each(function (Order $order): void {
        // Công việc cho từng hàng; không gom tất cả vào array.
    });
// Output: từng batch được đọc và xử lý tuần tự; bộ nhớ không giữ toàn bộ result.
```

Khi update cột dùng làm cursor, ưu tiên key bất biến khác hoặc kiểm tra kỹ semantics; điều kiện `OR` phải được nhóm trong closure để điều kiện key không làm lệch truy vấn.

## `chunkById` khác offset chunk

```php
Order::query()
    ->where(function ($query) {
        $query->where('status', 'pending')
            ->orWhere('status', 'retry');
    })
    ->chunkById(500, function ($orders): void {
        foreach ($orders as $order) {
            // Xử lý từng batch.
        }
    });
// Output: callback nhận từng batch theo khóa; không dùng offset nên ít bị lệch khi xử lý/update.
```

`chunk()` dựa trên page/offset và có thể bỏ sót/đọc lại khi cập nhật tập kết quả trong lúc quét. `chunkById()` tiến theo key, thường phù hợp hơn khi update; cần chọn cột unique, có index, và nhóm logic `OR`. Cả hai không mặc định mở transaction snapshot toàn scan.

## Bộ lọc nhanh


#### `unique()`

```php
$emails = collect(['A@example.test', 'a@example.test', 'b@example.test'])
    ->unique();
// Output: dedup theo so sánh mặc định; key gốc được giữ.
```

**Bản chất.** `unique()` dedup trong memory theo loose comparison/representation của Collection; nó không enforce uniqueness ở database.

**Khi dùng.** Dùng để loại duplicate trong output đã load; dùng unique index khi uniqueness là invariant persistence.

> [!NOTE]
> `unique()` chỉ deduplicate theo representation của PHP trong Collection; email/ID cần normalize và unique index nếu uniqueness phải bền vững.

#### `uniqueStrict()`

```php
$values = collect([1, '1', 2])->uniqueStrict()->values();
// Output: 1 và '1' được coi là khác kiểu; output là [1, '1', 2].
```

**Bản chất.** `uniqueStrict()` dedup bằng strict comparison, tránh việc PHP coi một số string/numeric là tương đương.

**Khi dùng.** Dùng khi type là một phần của identity; không nhầm với database collation/case sensitivity.

> [!NOTE]
> `uniqueStrict()` phân biệt kiểu trong PHP nhưng không thay đổi collation, cast hay case-sensitivity của database; đừng dùng nó để suy ra DB uniqueness.

#### `keyBy()`

```php
$bySku = collect($products)->keyBy('sku');
// Output: lookup map theo sku; item sau ghi đè nếu sku trùng.
```

**Bản chất.** `keyBy()` tạo map một item cho mỗi key, khác `groupBy()` giữ nhiều item cùng key.

**Khi dùng.** Dùng cho lookup trong memory sau khi đã quyết định semantics duplicate.

> [!NOTE]
> Nếu duplicate là bất thường, test input có hai item cùng key và yêu cầu log/throw trước khi map; nếu không, kết quả chỉ còn item sau cùng và mất bằng chứng item đầu.

#### `ensure()`

```php
$orders = collect($models)->ensure(Order::class);
// Output: Collection được type-check; item sai type ném UnexpectedValueException.
```

**Bản chất.** `ensure()` là assertion runtime trên item hiện có, không validate request và không kiểm tra type bên trong array payload.

**Khi dùng.** Dùng sau hydration/factory để bắt lỗi programming sớm; validate input trước đó bằng Validator.

> [!NOTE]
> `ensure()` chỉ kiểm tra type của item đang có; Collection rỗng vẫn pass, nên invariant “phải có item” cần `isNotEmpty()` hoặc `sole()` riêng.

#### `sliding()`

```php
$windows = collect([1, 2, 3, 4])->sliding(3);
// Output: [[1,2,3], [2,3,4]]; các window chồng lấn item.
```

**Bản chất.** `sliding()` tạo các cửa sổ liên tiếp và materialize từng window; đây là in-memory windowing, không phải SQL window function.

**Khi dùng.** Dùng cho rolling average/batch nhỏ; kiểm soát size vì source Collection vẫn nằm trong memory.

> [!NOTE]
> Nếu cần window trên hàng triệu row, đẩy aggregate/window function xuống database hoặc stream có bounded buffer.

#### `get()`

```php
$orders = Order::query()->where('status', 'open')->get();
// Output: query chạy ngay và trả Collection đã hydrate toàn bộ result.
```

**Bản chất.** Builder `get()` là terminal operation, materialize rows/models và kết thúc query pipeline.

**Khi dùng.** Dùng cho tập bounded; dùng `cursor`, `lazy` hoặc pagination khi result có thể lớn.

> [!NOTE]
> `get()->filter()` đã materialize toàn bộ result trước khi lọc; `where()` trên Builder mới giảm rows, memory và bytes từ database.

#### `all()`

```php
$orders = Order::query()->get()->all();
// Output: array chứa toàn bộ item của Collection; không phải query lazy.
```

**Bản chất.** `all()` trên Collection trả array nội bộ; nó thường làm mất fluent Collection API và vẫn giữ toàn bộ memory.

**Khi dùng.** Dùng ở boundary cần array cụ thể; nếu consumer hỗ trợ Collection, giữ Collection để tránh convert sớm.

> [!NOTE]
> `all()` trả array nội bộ và materialize toàn bộ input; với 100.000 item, test phải kiểm soát peak memory hoặc chuyển boundary sang `LazyCollection`/cursor thay vì truyền một array không giới hạn.

- Muốn chỉ giữ item đầu tiên trùng key: `unique()` / `uniqueStrict()`; đây là dedup trong memory, không enforce DB uniqueness.
- Muốn lookup map: `keyBy()`; chỉ dùng khi key duplicate đã được xử lý có chủ ý.
- Muốn test shape của collection: `ensure()`; đầu vào HTTP vẫn phải validate bằng Validator.
- Muốn xử lý theo cửa sổ: `sliding()`; kiểm soát kích thước window và memory.
- Muốn tránh query DB: xác nhận object là Collection chứ không phải Builder; gọi `get()`/`all()` có thể materialize.

## Ví dụ trọng tâm

Ví dụ này đặt ranh giới giữa cursor stream và Collection: query chỉ hydrate từng model khi consumer tiến tới item tiếp theo.

```php
$users = User::query()->where('active', true)->cursor()->take(2);
foreach ($users as $user) {
    echo $user->id;
}
// Output: từng model được yield tuần tự; không hydrate toàn bộ tập kết quả cùng lúc.
```

## So sánh API gần nghĩa

| `API` | Khi dùng | Khác biệt cần nhớ |
| `---` | --- | --- |
| `Collection` | Tập đã materialize cần filter/map/lookup trong PHP | Memory tăng theo toàn bộ input; không còn tác động lên SQL |
| `LazyCollection` | Pipeline tuần tự cần backpressure hoặc đọc từng item | Có thể one-shot; replay có thể lặp I/O và side effect |
| `cursor()` / `lazyById()` | Đọc bảng lớn từ database với memory bounded | `cursor()` khó eager-load; `lazyById()` cần key ổn định và index |

## Lưu ý khi sử dụng

> [!WARNING]
> Collection và LazyCollection phù hợp cho tập dữ liệu đã có trong bộ nhớ; cursor/chunk phù hợp khi cần giữ memory ổn định.

## Tham khảo

- [Collections](https://laravel.com/docs/13.x/collections) · [Eloquent Collections](https://laravel.com/docs/13.x/eloquent-collections) · [Eloquent chunk/cursor](https://laravel.com/docs/13.x/eloquent)
- [Laravel Framework changelog: `chunkBy`](https://laravel.com/framework/docs/changelog)
- Mã nguồn: `Illuminate\Support\Collection`, `Illuminate\Support\LazyCollection`, `Illuminate\Database\Concerns\BuildsQueries`.
- Liên quan: [Eloquent query/write APIs](eloquent-query-and-write.md), [chuyên đề Database/Eloquent](../../topics/05-database-eloquent/README.md).

- [Tài liệu Laravel 13 — database](https://laravel.com/docs/13.x/database)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
