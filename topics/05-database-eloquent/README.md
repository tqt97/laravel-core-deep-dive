# Database và Eloquent: query, ghi dữ liệu và concurrency

> Ưu tiên Laravel 13.44.1 (PHP 8.3+); tham chiếu Laravel 12.x (PHP 8.2+) · Source/docs đối chiếu 29-11-2026; runtime chưa chạy.

> **Phạm vi bài học:** tập trung vào hydration, invariant dữ liệu và concurrency. Tra chi tiết method, driver, cast, schema và return semantics trong [API Catalog · Eloquent/Database](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md); quy ước chung ở [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Câu hỏi cần trả lời

- Kết quả hiện tại là Query Builder, Eloquent Builder, Model, Relation hay Collection?
- Các thay đổi có phải nguyên tử? Điều gì ngăn hai request cùng bán một đơn vị hàng cuối?
- Query có tải đủ quan hệ mà view/service sẽ truy cập? Có N+1 hoặc ghi đè dữ liệu mới hơn?

## Các lớp không nên nhập làm một

| Object | Tạo từ | Khi thực thi | Kết quả và semantics |
| --- | --- | --- | --- |
| Query Builder | `DB::table('products')` | terminal như `get`, `first`, `update` | `stdClass`/scalar; không hydrate model, không chạy Eloquent events/casts |
| Eloquent Builder | `Product::query()` / `Product::where(...)` | terminal như `get`, `first`, `update` | Model/Collection hoặc số hàng; query scope và Eloquent behavior tùy đường gọi |
| Model | `Product::find(...)`, `new Product` | `save`, `delete`, hoặc đọc attributes | Một entity; `save()` chạy lifecycle/events phù hợp thao tác model |
| Relation | `$user->posts()` | Builder terminal hoặc association operation | Query đã gắn foreign key/scope; nhiều method trả builder |
| Dynamic relation property | `$user->posts` | Truy cập property | Lazy-load kết quả; có thể phát sinh query ngầm |
| Collection | `->get()` | Xử lý trong PHP | Tập kết quả đã tải; filter/map ở đây không bổ sung SQL filter |

## Đường đọc dữ liệu và hydration

```mermaid
sequenceDiagram
    participant App as Application
    participant EB as Eloquent Builder
    participant QB as Query Builder
    participant C as Connection / Grammar
    participant DB as Database
    App->>EB: Product::query()->where(...)->get()
    EB->>QB: áp điều kiện + chọn cột
    QB->>C: compile SQL + bindings
    C->>DB: execute prepared statement
    DB-->>C: rows
    C-->>EB: result rows
    EB->>EB: hydrate models + eager load relations
    EB-->>App: Eloquent Collection<Product>
```

Query Builder và Eloquent Builder trì hoãn truy vấn cho tới terminal operation. Khi debug, kiểm tra SQL *và bindings*, connection/transaction hiện hành, số query, số hàng và kế hoạch thực thi. Không nối input người dùng trực tiếp vào raw SQL; bind parameters cho values, whitelist identifiers/sort directions.

## Ghi dữ liệu qua Eloquent

`$model->save()` xác định insert hay update dựa trên model state/key, áp timestamps/casts và lifecycle hooks phù hợp rồi ghi qua connection. `Model::create()` là mass assignment; chỉ truyền dữ liệu đã validate và cấu hình `$fillable`/`$guarded`. `DB::table(...)->update()` bypass model hydration/events/casts/observers. Eloquent Builder bulk update cũng không tạo từng model để chạy `saving`/`saved` cho từng hàng; đọc tài liệu version cụ thể trước khi dựa vào hooks.

`$model->isDirty()`, `getDirty()`, `wasChanged()` giúp quan sát thay đổi thuộc tính nhưng không phải optimistic locking. Để phát hiện lost update, thêm cột version và update có điều kiện `where('version', $expected)` rồi kiểm tra affected rows, hoặc dùng chiến lược DB phù hợp. Unique/check/foreign key constraints vẫn là hàng rào cuối cùng cho invariant.

## Quan hệ và N+1

Method `$user->posts()` cho một relation query, vì vậy có thể thêm `where`, `count`, `exists`; property `$user->posts` đọc collection đã load hoặc lazy-load. N model trong vòng lặp truy cập `$post->author` có thể tạo N+1. Dùng `with()` để eager load; dùng `withCount()` khi chỉ cần số lượng. Eager load giới hạn cột cần giữ foreign key liên quan để Eloquent ghép kết quả đúng. `preventLazyLoading()` trong dev/test giúp bắt lỗi query ngầm; behavior có thể cấu hình khác giữa môi trường.

```php
// BAD: query mỗi author trong vòng lặp
$posts = Post::all();
foreach ($posts as $post) {
    echo $post->author->name;
}

// GOOD: query posts và authors theo nhóm
$posts = Post::with('author:id,name')->get();
foreach ($posts as $post) {
    echo $post->author?->name;
}
```

`with()` giảm query round trips nhưng tăng dữ liệu giữ trong memory; constrain eager loads và paginate khi tập dữ liệu lớn. Relation `belongsToMany` còn có pivot semantics; `attach`, `sync`, `syncWithoutDetaching` có hành vi khác nhau và nên được bảo vệ bằng unique key trên pivot nếu không cho phép lặp.

Query shape cần khớp dữ liệu thực sự dùng: lọc parent và child nhất quán, tránh lazy load ngược ngoài dự kiến, cân bằng query count với object graph/memory. Các shorthand như `withWhereHas()`, `chaperone()` và automatic eager loading có semantics riêng trong [Relationships catalog](../../api-catalog/01-eloquent-database/eloquent-relationships-and-state.md).

## Transaction, lock và retry

Transaction đảm bảo nhóm thao tác DB cùng commit hoặc rollback trên cùng connection. `DB::transaction($callback, attempts: 3)` có thể chạy lại closure khi framework nhận diện concurrency error; closure cần idempotent đối với tác dụng ngoài DB. Không gửi email/gọi cổng thanh toán/dispatch side effect không thể lặp bên trong closure retry. Dispatch after commit hoặc transactional outbox phù hợp khi cần phối hợp DB và message broker; after-commit vẫn không phải distributed atomic commit.

Khi invariant có thể biểu đạt trong một câu `UPDATE`, conditional write thường giảm race và thời gian giữ lock so với read → kiểm tra → write:

```php
$changed = DB::table('products')
    ->where('id', $productId)
    ->where('stock', '>=', $quantity)
    ->decrement('stock', $quantity);

if ($changed !== 1) {
    throw new InsufficientStock();
}
```

### Ghi một entity hay đồng bộ theo lô?

Chọn instance-level persistence khi nghiệp vụ cần state transition, model lifecycle hoặc kết quả model cụ thể. Chọn set-based/bulk write khi workload là import hoặc đồng bộ nhiều hàng và observer/event từng entity không phải phần bắt buộc của hợp đồng. Trong cả hai trường hợp, race protection đến từ database constraint/conditional write, không phải kiểm tra trước ở PHP. Bảng so sánh method, driver behavior và event semantics nằm trong [Eloquent query/write catalog](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md).

Đặt ràng buộc `CHECK (stock >= 0)` nếu engine/schema mục tiêu hỗ trợ; với nhiều bảng, ghi audit/order/reservation liên quan trong cùng transaction. `DB::afterCommit()` hoặc queue `afterCommit()` chỉ trì hoãn callback/job tới khi transaction gốc commit thành công; process có thể chết sau commit trước callback/publish, vì vậy yêu cầu không mất intent cần outbox.

Pessimistic lock (`lockForUpdate`, `sharedLock`) phụ thuộc driver và thường cần nằm trong transaction. Lock chỉ bảo vệ các hàng/range DB thực sự khóa theo isolation/index/driver; một lần `SELECT ... FOR UPDATE` không tự biến business invariant thành đúng ở mọi engine. Khóa theo thứ tự ổn định, transaction ngắn, có index phù hợp và retry có giới hạn. Deadlock là một kết quả có thể xảy ra khi nhiều transaction khóa theo thứ tự khác nhau; ghi nhận, thử lại toàn bộ đơn vị công việc nếu an toàn.

```mermaid
flowchart TD
    A[Nhận yêu cầu mua hàng] --> B[BEGIN transaction]
    B --> C[SELECT product FOR UPDATE]
    C --> D{Còn đủ tồn?}
    D -->|Không| E[Rollback + lỗi nghiệp vụ]
    D -->|Có| F[Trừ tồn + tạo order/items]
    F --> G{DB concurrency error?}
    G -->|Có, còn lượt| B
    G -->|Không| H[Commit]
    H --> I[Dispatch sau commit / outbox]
```

### Khóa bi quan hay optimistic concurrency?

| Tình huống | Thường cân nhắc | Đánh đổi |
| --- | --- | --- |
| Tranh chấp cao, invariant phải quyết định ngay trên row | Transaction + `lockForUpdate` | Chặn request khác; deadlock/lock timeout; driver-specific |
| Tranh chấp thấp, chấp nhận báo conflict | Version column + conditional update | Caller phải xử lý conflict/reload; cần kiểm tra affected rows |
| Chỉ chống tạo trùng theo business key | Unique index + xử lý duplicate | Không thay transaction cho nhiều ghi liên quan |
| Điều phối ngoài một DB transaction | Cache lock/queue uniqueness | Lease expiry, driver và failure semantics; không thay DB constraint |

## Read-after-write với replica

Read replica có thể trễ sau commit; vì vậy user vừa cập nhật dữ liệu có thể đọc lại state cũ. Chọn consistency theo hợp đồng: request quan trọng đọc primary, hoặc cấp version/token để client biết dữ liệu đã bắt kịp. Ép tất cả traffic lên primary làm tăng tải và không tạo consistency xuyên nhiều request. Các API Laravel 13 cho primary read/sticky window và vị trí middleware được mô tả tại [Eloquent query/write catalog](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md#đọc-sau-khi-ghi-khi-dùng-read-replica).

## Migrations và an toàn rollout

Schema migration là thay đổi production behavior, không chỉ là DDL. Dùng expand → deploy code tương thích hai schema → backfill theo lô → chuyển read/write → contract ở release sau. Đánh giá lock duration, replication, rollback và tương thích giữa request/worker của hai bản deploy. Thực hành rollout nhiều release trong [zero-downtime migration lab](../../examples/labs/zero-downtime-migration/README.md).

Thuật toán DDL có thể giữ lock hoặc thất bại tùy engine/version; migration phải được thử trên schema gần production. Laravel Schema Builder không làm cho DDL portable hay online mặc định. Xem [Schema/Migrations catalog](../../api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md) để tra option theo driver.

Không đặt DDL gây implicit commit bên trong transaction nghiệp vụ. Một số lệnh schema (ví dụ `CREATE TABLE` trên MySQL) có thể commit trực tiếp ở engine, khiến transaction level Laravel không còn khớp trạng thái thực. Tách migration khỏi transaction ứng dụng; ưu tiên Schema Builder nhưng vẫn xác minh engine/version vì DDL semantics khác nhau.

### Pooling, casts và schema theo driver

Transaction pooler có thể đổi backend connection giữa các transaction; không dựa vào session state nếu pooler không giữ session. Tương tự, PHP `null`, JSON `null` và SQL `NULL` là các giá trị khác nhau. Khi đổi cách lưu hoặc topology kết nối, cần kiểm tra dữ liệu hiện có, backfill và cách migration chạy. Cấu hình PostgreSQL pooler/direct connection và nullable cast Laravel 13 được tra trong [Schema catalog](../../api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md) và [Casts catalog](../../api-catalog/01-eloquent-database/eloquent-casts-scopes-and-hooks.md).

## Đọc tập dữ liệu lớn

`get()` nạp toàn bộ kết quả. `chunk()` phân trang theo offset và có thể bỏ/lặp hàng nếu query predicate thay đổi khi đang xử lý. Khi vừa lọc vừa cập nhật record theo key tăng dần, cân nhắc `chunkById()`/`lazyById()` và nhóm logic `OR` trong closure vì API thêm điều kiện key riêng. Đây không phải snapshot nhất quán tự động: record được thêm/sửa trong lúc quét có semantics phụ thuộc truy vấn/isolation.

Khi nhóm dữ liệu trong PHP, phân biệt nhóm theo đoạn liền kề với gom tất cả phần tử cùng key; khi dữ liệu lớn, ưu tiên lọc/aggregate ở DB hoặc stream có thứ tự ổn định. Chi tiết `chunkBy()`, `chunkById()` và `LazyCollection` nằm trong [Collections catalog](../../api-catalog/01-eloquent-database/collections-and-streaming.md).

## Bản đồ mã nguồn

| Vùng | Điểm bắt đầu trong framework | Câu hỏi khi trace |
| --- | --- | --- |
| Eloquent builder | `Illuminate\Database\Eloquent\Builder::get`, `getModels` | Khi nào chạy SQL? Eager load ra sao? |
| Hydration | `Illuminate\Database\Eloquent\Model::newFromBuilder` | Attributes, connection, existence state được set ở đâu? |
| Persistence | `Model::save`, `performInsert`, `performUpdate` | Event/timestamp/cast và SQL insert/update nào được gọi? |
| Relation | `Illuminate\Database\Eloquent\Relations\Relation` + subclass | Foreign key/scope được thêm ở đâu? |
| SQL builder | `Illuminate\Database\Query\Builder` | SQL clauses, bindings và lock được compile thế nào? |
| Transaction | `Illuminate\Database\Concerns\ManagesTransactions::transaction` | Rollback, nested savepoint và retry xử lý ra sao? |
| Driver | `Illuminate\Database\Query\Grammars\*Grammar` | Lock syntax và SQL khác nhau theo driver thế nào? |

Source map là điểm tra cứu, không phải bằng chứng đã kiểm tra mọi nhánh. So với `vendor/laravel/framework` đúng version và grammar driver đang chạy.

## Lab

[Đặt đơn và giữ tồn kho trên MySQL](../../examples/labs/database-concurrency/README.md) tạo migration, action có transaction/row lock, feature tests cho commit/rollback và kế hoạch kiểm tra cạnh tranh trên hai connection. SQLite có thể dùng cho flow CRUD cơ bản nhưng không chứng minh semantics row locking MySQL.

## Lỗi thường gặp và cách gỡ lỗi

- N+1: đếm query bằng Telescope/Debugbar/query listener trong môi trường local; thêm eager loading và giới hạn cột.
- Giá trị cũ bị ghi đè: xem update predicates/affected rows, thêm optimistic version nếu cần.
- Stock âm: kiểm tra transaction boundary, SQL condition/lock, DB constraint và engine thực tế.
- Deadlock lặp lại: log transaction/query/lock order; khóa nhiều bảng theo thứ tự ổn định; giảm phạm vi và thời lượng.
- Callback chạy hai lần: closure transaction có retry; tách I/O bên ngoài DB hoặc dùng outbox/idempotency.
- Model events không chạy: xác định code path là instance `save()` hay bulk update/query builder.
- Query chạy sai database: kiểm tra connection/model connection, read/write split và transaction connection.

## Câu hỏi tự kiểm tra

1. `User::where(...)->get()` và `DB::table(...)->get()` trả kiểu gì, có chạy model events không?
2. Khi nào gọi `$user->posts()` khác `$user->posts`? Vẽ query count trước/sau `with()`.
3. Nếu transaction retry, đoạn gửi email trong closure gây ra điều gì?
4. Unique index bảo vệ điều gì mà `firstOrCreate` không thể đảm bảo một mình?
5. Vì sao test SQLite pass không chứng minh `lockForUpdate()` đúng trên MySQL?

## Tham khảo

- [Query Builder 13.x](https://laravel.com/docs/13.x/queries) · [Eloquent 13.x](https://laravel.com/docs/13.x/eloquent) · [Relationships 13.x](https://laravel.com/docs/13.x/eloquent-relationships) · [Transactions 13.x](https://laravel.com/docs/13.x/database#database-transactions)
- [Eloquent `withWhereHas` và `chaperone`](https://laravel.com/docs/13.x/eloquent-relationships#constraining-eager-loads-with-relationship-existence) · [Database transaction callbacks](https://api.laravel.com/docs/13.x/Illuminate/Database/Connection.html)
- [Eloquent upserts](https://laravel.com/docs/13.x/eloquent#upserts) · [Implicit transaction commits](https://laravel.com/docs/13.x/database#implicit-commits)
- [PostgreSQL pooled connections](https://laravel.com/docs/13.x/database#pooled-postgresql-connections) · [Eloquent casts](https://laravel.com/docs/13.x/eloquent-mutators#array-and-json-casting)
- [Query Builder source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Database/Query/Builder.php) · [Transaction source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Database/Concerns/ManagesTransactions.php)
- [Query Builder 12.x](https://laravel.com/docs/12.x/queries) · [Eloquent 12.x](https://laravel.com/docs/12.x/eloquent) · [Relationships 12.x](https://laravel.com/docs/12.x/eloquent-relationships) · [Transactions 12.x](https://laravel.com/docs/12.x/database#database-transactions)
- [Query Builder source 12.x](https://github.com/laravel/framework/blob/12.x/src/Illuminate/Database/Query/Builder.php) · [Transaction source 12.x](https://github.com/laravel/framework/blob/12.x/src/Illuminate/Database/Concerns/ManagesTransactions.php)
