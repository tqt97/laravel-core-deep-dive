# Collection, LazyCollection và truy vấn theo lô

> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · Ví dụ chưa chạy trong ứng dụng của repo. API thuộc nhiều lớp; phân biệt các loại Collection, Eloquent Builder và Query Builder trước khi dùng.

## Chọn đúng nơi chạy phép biến đổi

| Đầu vào | Xử lý ở đâu | Dùng khi | Rủi ro thường gặp |
| --- | --- | --- | --- |
| `Collection` | PHP, toàn bộ items đã nằm trong memory | Tập kết quả nhỏ/vừa, cần nhiều phép biến đổi linh hoạt | `filter()` không giảm rows đọc từ DB; memory tăng theo số items |
| `LazyCollection` | PHP tuần tự, mỗi phần tử được yield khi cần | Đọc file lớn hoặc stream dữ liệu | Bước sau có thể materialize; pipeline vẫn chịu backpressure/IO limits |
| Eloquent/Query Builder | Database trước khi trả rows | Lọc, aggregate, sort, paginate, lock | Semantics SQL/driver; model events khác bulk path |
| `chunkById` / `lazyById` | Nhiều truy vấn theo key | Quét/update tập lớn và tránh offset drift | Không phải snapshot; key cần ổn định và điều kiện OR phải nhóm |

Quy tắc thực tế: đẩy filter/aggregate xuống DB khi đó là semantics truy vấn; dùng Collection cho logic trong PHP; dùng LazyCollection khi nguồn có thể đọc tăng dần và consumer không giữ toàn bộ output.

## Tra cứu đúng một phần tử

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
```

## Biến đổi Collection hữu ích

| API | Input → output | Side effect/giới hạn |
| --- | --- | --- |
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

[$paid, $other] = collect($orders)->partition(
    fn (Order $order) => $order->status === 'paid',
);
```

Nếu truy vấn có thể trả hàng trăm nghìn rows, `get()->groupBy()` thường là dấu hiệu đang materialize dữ liệu quá lớn. Dùng `groupBy` SQL, aggregate hoặc cursor/chunk tùy yêu cầu.

## LazyCollection và nguồn dữ liệu lớn

| API | Hành vi | Chọn khi |
| --- | --- | --- |
| `collect($items)` | Tạo Collection đã materialized | Nguồn vốn nhỏ hoặc đã ở memory |
| `Collection::lazy()` | Tạo LazyCollection từ Collection hiện có | Muốn lazy ở các bước sau; không giảm memory đã dùng để tạo Collection |
| `LazyCollection::make($generator)` | Bọc iterable/generator | Đọc stream, file hoặc nguồn tự sinh |
| `tapEach($callback)` | Gắn callback chạy lười trên từng item được consumer lấy | Đo tiến độ/log nhẹ mà giữ item; side effect chỉ chạy khi iterate và có thể chạy lại nếu pipeline bị replay |
| `cursor()` | Một truy vấn; hydrate từng model khi iterate | Đọc tuần tự và không cần eager load relations |
| `lazy($chunkSize)` | Nhiều truy vấn theo offset/chunk theo API | Quét tuần tự khi dataset không bị thay đổi gây lệch offset |
| `lazyById($size, $column, $alias)` | Chunk theo khóa tăng/giảm | Quét/update rows khi dữ liệu có thể đổi trong lúc chạy |

`cursor()` không eager load relationships; truy cập relation trong vòng lặp có thể tạo N+1. Driver/PDO có thể buffer result nên một model tại một thời điểm không nhất thiết đồng nghĩa memory luôn hằng số với mọi driver/data volume. Đo trên connection thật.

### `chunkBy()` chia theo giá trị liền kề

Laravel 13 thêm `Collection::chunkBy($key)` và `LazyCollection::chunkBy($key)`. Nó bắt đầu chunk mới mỗi khi key được chọn đổi; cùng key xuất hiện lại sau một chunk khác thì thuộc chunk mới, khác `groupBy()` vốn gom mọi occurrence cùng key:

```php
$groups = collect(['a', 'a', 'b', 'b', 'a'])
    ->chunkBy(fn (string $value) => $value);
// [['a', 'a'], ['b', 'b'], ['a']]
```

Hữu ích cho stream đã sắp xếp theo phase/status/key và cần giữ thứ tự gốc. Không thay SQL `GROUP BY`/aggregate; với LazyCollection, callback/group chỉ chạy khi consumer iterate, và materialize từng chunk vẫn tốn memory theo chunk lớn nhất.

Lazy pipeline chỉ chạy khi iterate/terminal được gọi. Với generator một lần, đọc stream, hoặc closure có side effect, đừng giả định có thể lặp `LazyCollection` nhiều lần mà không tiêu thụ nguồn/side effect lần nữa; giữ pipeline thuần và materialize có chủ đích nếu cần replay.

`tapEach()` khác `each()`: callback của `tapEach()` chỉ chạy khi phần tử được consumer kéo qua, còn `each()` thực thi ngay toàn bộ lượt duyệt. Dùng `tapEach()` cho metric/progress khi stream thực sự được tiêu thụ; tránh gửi notification/thanh toán trong callback vì terminal hoặc replay có thể khiến side effect chạy nhiều lần.

`remember()` cho phép đọc lại LazyCollection bằng cách cache các item đã yield. Đây là cache trong memory theo số item đã đi qua: tiện khi nguồn chỉ đọc được một lần nhưng cần replay tập nhỏ, còn với export lớn có thể phá mục tiêu tiết kiệm memory của lazy pipeline. Đừng nhầm với `Cache::remember()` vốn lưu giá trị trong cache store.

```php
Order::query()
    ->where('status', 'pending')
    ->lazyById(500)
    ->each(function (Order $order): void {
        // Công việc cho từng hàng; không gom tất cả vào array.
    });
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
```

`chunk()` dựa trên page/offset và có thể bỏ sót/đọc lại khi cập nhật tập kết quả trong lúc quét. `chunkById()` tiến theo key, thường phù hợp hơn khi update; cần chọn cột unique, có index, và nhóm logic `OR`. Cả hai không mặc định mở transaction snapshot toàn scan.

## Bộ lọc nhanh

- Muốn chỉ giữ item đầu tiên trùng key: `unique()` / `uniqueStrict()`; đây là dedup trong memory, không enforce DB uniqueness.
- Muốn lookup map: `keyBy()`; chỉ dùng khi key duplicate đã được xử lý có chủ ý.
- Muốn test shape của collection: `ensure()`; đầu vào HTTP vẫn phải validate bằng Validator.
- Muốn xử lý theo cửa sổ: `sliding()`; kiểm soát kích thước window và memory.
- Muốn tránh query DB: xác nhận object là Collection chứ không phải Builder; gọi `get()`/`all()` có thể materialize.

## Tài liệu và mã nguồn

- [Collections](https://laravel.com/docs/13.x/collections) · [Eloquent Collections](https://laravel.com/docs/13.x/eloquent-collections) · [Eloquent chunk/cursor](https://laravel.com/docs/13.x/eloquent)
- [Laravel Framework changelog: `chunkBy`](https://laravel.com/framework/docs/changelog)
- Mã nguồn: `Illuminate\Support\Collection`, `Illuminate\Support\LazyCollection`, `Illuminate\Database\Concerns\BuildsQueries`.
- Liên quan: [Eloquent query/write APIs](eloquent-query-and-write.md), [chuyên đề Database/Eloquent](../../topics/05-database-eloquent/README.md).
