# Eloquent: truy vấn và ghi dữ liệu

> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · Có ghi chú tương thích Laravel 12 khi cần; ví dụ chưa chạy trong ứng dụng của repo. `13.x` là nhánh rolling, hãy kiểm tra `composer.lock`.

## `find()` và `findOrFail()`

```php
$user = User::find($id);       // Model|null
$user = User::findOrFail($id); // Model; ném ModelNotFoundException nếu thiếu
```

Dùng `findOrFail` khi bản ghi bắt buộc phải tồn tại trong use case và để exception handler chuyển thành 404 ở HTTP boundary. Dùng `find` khi “không có” là kết quả bình thường cần xử lý rõ ràng, ví dụ lookup tùy chọn.

`findOrFail` chỉ biểu đạt trường hợp không tìm thấy. Connection errors, constraint errors vẫn là loại lỗi khác.

## `firstOrFail()` và `sole()`

```php
$user = User::where('email', $email)->firstOrFail();
$setting = Setting::where('key', $key)->sole();
```

- `firstOrFail`: cần ít nhất một kết quả; nếu nhiều kết quả thì lấy kết quả đầu theo query.
- `sole`: kỳ vọng chính xác một kết quả; 0 hoặc nhiều hơn 1 sẽ phát sinh exception.
- Nếu cần tính duy nhất dữ liệu bền vững, tạo unique constraint trong database; `sole()` không thay thế constraint.

## `firstOrNew()` và `firstOrCreate()`

```php
$draft = Draft::firstOrNew(['external_id' => $id]); // thiếu thì object chưa lưu
$record = WebhookReceipt::firstOrCreate(
    ['provider' => $provider, 'event_id' => $eventId],
    ['payload' => $payload],
);
```

- `firstOrNew`: truy vấn; thiếu thì khởi tạo model trong memory, không insert.
- `firstOrCreate`: truy vấn; thiếu thì tạo và lưu model.
- Laravel 13 triển khai `firstOrCreate()` bằng cách đọc trước rồi gọi `createOrFirst()`; nếu insert gặp unique violation, Laravel tìm lại row theo attributes trên write connection. Unique index vẫn là điều kiện bắt buộc để bảo vệ race; nếu conflict đến từ unique key khác hoặc row bị global scope che khuất (ví dụ soft delete), thao tác có thể ném lại exception.
- `firstOrNew()` chỉ đọc rồi khởi tạo object; chưa lưu và không có cơ chế giải quyết race khi object được save sau đó.
- `values` có thể là `Closure` trả về array: tiện để chỉ tính default khi cần tạo/cập nhật. Closure có thể vẫn chạy trong cuộc đua insert dù request khác thắng; riêng `updateOrCreate()` trên nhánh đua có thể đánh giá closure lần nữa để cập nhật row vừa tìm thấy. Giữ closure thuần/idempotent, không sinh token một lần hoặc gọi dịch vụ ngoài bên trong.

```php
$receipt = WebhookReceipt::firstOrCreate(
    ['provider' => $provider, 'event_id' => $eventId],
    fn () => ['payload_hash' => hash('sha256', $rawBody)],
);
```

## `createOrFirst()`

Ở các version có API này, `createOrFirst()` thử tạo trước rồi khi gặp unique constraint violation sẽ tìm bản ghi đã có theo attributes. Dùng cho create-if-absent với unique key được database bảo vệ; không thay thế cho thiết kế idempotency đầy đủ. Kiểm tra support và driver behavior ở version đang dùng.

```php
// Chỉ dùng nếu method có trong Laravel version của ứng dụng.
$receipt = WebhookReceipt::query()->createOrFirst(
    ['provider' => $provider, 'event_id' => $eventId],
    ['payload' => $payload],
);
```

Không nhầm `createOrFirst` với `createOrFail`: đây không phải hai cách viết tương đương.

## `updateOrCreate()` và `upsert()`

```php
$profile = Profile::updateOrCreate(
    ['user_id' => $userId],
    ['display_name' => $name],
);
```

`updateOrCreate` trả model và thường đi qua lifecycle Eloquent. Nó không tự đảm bảo một SQL statement atomic trong mọi trường hợp. Với bulk operation, cân nhắc `upsert()`; lưu ý khác biệt về model events, timestamps, casts và database driver.

```php
DB::table('inventory_snapshots')->upsert(
    $rows, // mỗi row có sku, warehouse_id, quantity
    uniqueBy: ['sku', 'warehouse_id'],
    update: ['quantity', 'updated_at'],
);
```

`upsert` cần unique index tương ứng với cặp conflict key; `uniqueBy` không tự tạo constraint. Trên MySQL/MariaDB, driver bỏ qua danh sách `uniqueBy` khi xác định conflict và dùng mọi primary/unique index của bảng; vì vậy một unique index khác cũng có thể làm row conflict ngoài business key dự kiến. Laravel 13 yêu cầu `uniqueBy` không rỗng nhưng vẫn không thể ép MySQL dùng riêng danh sách đó. Dùng Query Builder khi muốn bulk SQL thô hơn; dùng Eloquent Builder nếu cần semantics timestamps/unique IDs theo model. Cả hai đều không phát lifecycle event cho từng model.

Laravel 13 còn có hai counter API hữu ích:

```php
$counter = DailyMetric::query()->incrementOrCreate(
    ['metric_key' => 'invoice_created', 'day' => today()->toDateString()],
    column: 'count',
    default: 1,
    step: 1,
);

Order::query()->whereKey($orderId)->incrementEach([
    'view_count' => 1,
    'share_count' => 2,
]);
```

`incrementOrCreate` vẫn dựa vào unique key thật để chống race khi insert; không xem nó là idempotency ledger. `incrementEach` trên Builder là bulk SQL và không phát model event từng hàng. Muốn observer/state của instance, dùng counter API trên model đã hydrate và hiểu event semantics.

## `createOrFail()` — đính chính tên hàm

`createOrFail()` **không phải API chuẩn của Eloquent Model/Builder** trong Laravel 12/13. Laravel có `create()`; lỗi database/constraint có thể phát sinh exception theo nguyên nhân, nhưng “OrFail” không phải semantics của `create`. Eloquent Model có các thao tác instance transaction-aware:

```php
$user->fill(['name' => $name])->saveOrFail();
$user->updateOrFail(['name' => $name]);
$user->deleteOrFail();
```

`saveOrFail()`, `updateOrFail()` và `deleteOrFail()` lưu/cập nhật/xóa **một model trong transaction** và ném exception nếu thất bại. Chúng không tự gom các model liên quan, ghi audit, hay thao tác trên connection khác thành một use case atomic; dùng `DB::transaction()` cho ranh giới rộng hơn. `updateOrFail()` vẫn chịu mass-assignment rules như `update()`.

### `saveOrIgnore()` cho unique conflict có chủ đích

Laravel 13 có `saveOrIgnore()` trên model. API này lưu model và bỏ qua **xung đột unique được chỉ định**, thay vì biến mọi lỗi thành thành công:

```php
$receipt = WebhookReceipt::make([
    'provider' => $provider,
    'event_id' => $eventId,
    'payload' => $payload,
]);

$saved = $receipt->saveOrIgnore(uniqueBy: ['provider', 'event_id']);
if (! $saved) {
    // Không coi false là bằng chứng duy nhất của duplicate:
    // kiểm tra observer/event và tìm receipt hiện hữu theo nghiệp vụ.
}
```

Đây là shorthand cho insert-if-unique-conflict, không phải `upsert`: nó không cập nhật row cũ và không đảm bảo payload trùng là tương đương về nghiệp vụ. Giữ unique index ở database, kiểm tra Laravel version/driver, và phân biệt conflict với lỗi kết nối/constraint khác. Với conflict key không truyền tường minh, semantics phụ thuộc implementation/driver nên nên chỉ rõ `uniqueBy` khi API hỗ trợ.

Nếu muốn tất cả thay đổi tạo đơn hàng cùng commit/rollback:

```php
$order = DB::transaction(function () use ($customer, $items) {
    $order = Order::create(['customer_id' => $customer->id]);

    foreach ($items as $item) {
        $order->items()->create($item);
    }

    return $order;
});
```

Nếu cần tìm-or-create, chọn `firstOrCreate`/`createOrFirst` theo version và unique index. Nếu cần validate trước khi tạo, dùng validation/domain rules rõ ràng. Đừng tự đặt method `createOrFail` rồi ngầm định nó có transaction nếu implementation không làm vậy.

## `DB::transaction()`

```php
$order = DB::transaction(function () {
    // Callback throw exception thì Laravel rollback rồi ném exception tiếp.
    return Order::create([...]);
}, attempts: 3);
```

Transaction gom các query trên cùng connection thành một đơn vị commit/rollback. Nếu closure ném exception, Laravel rollback rồi ném tiếp; nếu thành công, Laravel commit. `attempts` là tổng số lần chạy transaction tối đa, gồm lần đầu; `attempts: 3` cho tối đa hai lần chạy lại nếu deadlock:

```php
$order = DB::transaction(function () use ($input) {
    $order = Order::create($input['order']);
    $order->items()->createMany($input['items']);

    return $order;
}, attempts: 3);
```

Các lưu ý vận hành:

- Callback có thể chạy lại từ đầu khi retry. Không gửi email, gọi payment provider, ghi file hay phát side effect không idempotent bên trong; ghi intent/outbox trong DB rồi xử lý sau commit.
- Đưa queue job ra sau commit bằng `$job->afterCommit()` hoặc cấu hình connection `after_commit`; job được dispatch trong transaction sẽ không chạy trước khi dữ liệu commit và bị bỏ nếu transaction rollback. Đây không phải bảo đảm delivery exactly-once.
- `DB::afterCommit($callback)` đăng ký callback theo transaction hiện hành; `DB::afterRollBack($callback)` dành cho cleanup khi rollback. Đặt đăng ký bên trong closure transaction. Callback sau commit chạy sau khi DB đã commit nên nếu callback lỗi, dữ liệu không tự rollback; cần outbox để bảo đảm delivery.
- Model PHP đã bị mutate bên trong closure vẫn có thể giữ attribute mới sau rollback; rollback chỉ phục hồi database. Không dùng instance đó như thể phản ánh DB hiện tại—reload bằng `fresh()`/`refresh()` hoặc bỏ instance.
- Nested `DB::transaction()` trên cùng connection tham gia transaction scope bên ngoài; transaction lồng không phải commit độc lập. Savepoint/rollback behavior cụ thể phụ thuộc driver.
- Một transaction chỉ bảo vệ connection của nó. Hai database connection không trở thành atomic chỉ vì cùng nằm trong closure; cần outbox/saga hoặc cơ chế phân tán phù hợp.
- Đảm bảo model tham gia dùng đúng connection đang mở transaction. Model khai báo `$connection` riêng hoặc relation trỏ DB khác sẽ không tự được enlist vào transaction này.
- Giữ transaction ngắn: không chờ HTTP/queue hoặc làm file I/O trong lúc giữ row locks. Dùng unique constraint, isolation level hay `lockForUpdate()` theo invariant; transaction đơn thuần không loại bỏ race condition.

Với orchestration thủ công, `DB::beginTransaction()`, `commit()` và `rollBack()` hữu ích khi cần điều khiển ranh giới thấp hơn, nhưng phải đảm bảo rollback trên mọi nhánh lỗi. Closure `transaction()` thường dễ đọc và an toàn hơn.

### Short-hand điều kiện của Builder

```php
$users = User::query()
    ->where('tenant_id', $tenantId)
    ->when($term !== null, fn ($query) => $query->whereLike('name', "%{$term}%"))
    ->unless($includeDisabled, fn ($query) => $query->where('active', true))
    ->whereKey($userIds)
    ->get();
```

- `when($value, $callback, $default)` chạy nhánh chính khi `$value` truthy; `unless()` chạy khi falsey. Nếu `0`, `'0'` hoặc chuỗi rỗng là input hợp lệ, truyền điều kiện boolean tường minh như `$term !== null` để tránh bỏ mất filter.
- `whereKey($id)`/`whereKey([...])` lọc theo primary key mà model khai báo, hữu ích khi model không dùng cột `id` mặc định. Nó không thay authorization hoặc tenant scope.
- Callback nhận Builder hiện tại và có thể trả Builder để tiếp tục chain. Dùng `when()` cho filter tùy chọn; với điều kiện phức tạp hoặc cần phân nhánh nhiều bước, `if` tường minh thường dễ debug hơn.

## Đọc sau khi ghi khi dùng read replica

Trong read/write split, replica có replication lag. Vừa ghi primary rồi đọc replica có thể thấy dữ liệu cũ. Laravel 13 có hai mức xử lý:

```php
// Một critical read (cùng connection; gồm Eloquent/relation query trong callback).
$profile = DB::connection()->usingWritePdo(fn ($connection) =>
    User::query()->whereKey($userId)->firstOrFail()
);
```

- `usingWritePdo($callback)` tạm buộc query đọc trong callback đi qua write PDO rồi khôi phục read preference trước đó, kể cả callback ném exception. Dùng cho một critical read nhỏ.
- `PreventStaleDatabaseReads` middleware giữ reads của session trên write connection trong cửa sổ ngắn sau write (mặc định 2 giây); cần chạy sau `StartSession`, chỉ theo dõi default connection/session. Hữu ích cho web UX sau POST, nhưng tăng tải primary.
- `sticky` connection option dính reads sang write connection sau write trong request lifecycle; behavior rộng hơn, cân nhắc worker/session lifecycle.
- Không API nào làm replica tuyến tính nhất quán giữa nhiều request/client; nghiệp vụ cần consistency mạnh vẫn phải đọc primary hoặc thiết kế token/version semantics.

```php
// bootstrap/app.php: thêm sau middleware bắt đầu session.
use Illuminate\Foundation\Http\Middleware\PreventStaleDatabaseReads;

$middleware->web(append: [PreventStaleDatabaseReads::for(5)]);
```

`Connection::withoutAffectingStickiness(fn () => ...)` thực hiện write phụ (ví dụ heartbeat/audit không cần primary read pin) mà không làm sticky state của các read tiếp theo đổi theo write đó.

## Transaction duration và query inspection

| API | Ít được dùng để | Cảnh báo |
| --- | --- | --- |
| `DB::whenTransactionRunsLongerThan($ms, $callback)` | Tìm transaction giữ lock lâu; callback có event commit/rollback và duration | Dùng metric/alert có sampling; không log bindings/PII |
| `DB::connection()->totalQueryDuration()` | Đọc cumulative query time hiện tại | Reset/lifecycle phải đúng request/worker; không nhầm wall-clock request time |
| `DB::pretend($callback)` | Thu SQL được phát trong callback để review | Callback PHP vẫn chạy; không thực thi/không chứng minh query plan hay DDL an toàn |
| `DB::listen($callback)` | Chẩn đoán từng query | Đăng ký một lần lúc boot; không log SQL/raw bindings production mặc định |

Khi transaction dài, tìm external HTTP call, queue wait, file I/O hoặc render bên trong transaction; tối ưu thường là rút ngắn transaction, không chỉ tăng timeout. Với `DB::pretend`, chỉ gọi code path an toàn cho side effect vì Laravel bỏ execution SQL nhưng vẫn thực thi closure PHP.

## Scalar `OrFail` và callback fallback

Laravel 13 Eloquent Builder có `firstOr($columns, $callback)`, `valueOrFail($column)` và `soleValue($column)`:

```php
$name = User::query()->whereKey($id)->valueOrFail('name');
$uniqueToken = Invite::query()->where('code', $code)->soleValue('id');

$user = User::query()->where('email', $email)->firstOr(
    callback: fn () => User::make(['email' => $email]),
);
```

`valueOrFail` trả scalar của row đầu hoặc lỗi khi thiếu; `soleValue` cần đúng một row, vẫn không thay unique constraint. `firstOr` callback là fallback khi không có row, không tự lưu model và không phải `firstOrCreate`.

## Eager loading và quan hệ

| API | Object / kết quả | Side effect và giới hạn |
| --- | --- | --- |
| `with('author')` | Eloquent Builder → models có relation loaded | Thường thêm query theo nhóm; dùng để tránh N+1. Không tải mọi quan hệ vô hạn |
| `withCount('comments')` | Eloquent Builder → models có `{relation}_count` | Aggregate trong SQL; không trả collection comments |
| `$user->posts()` | Relation/Builder | Chưa tự tải collection; thêm điều kiện hoặc gọi terminal |
| `$user->posts` | Model property, relation result | Lazy-load nếu chưa loaded; có thể query ngầm |
| `loadMissing('author')` | Model/Collection đã có | Chỉ tải relation chưa loaded; phù hợp sau khi có model |

Các API có ở Laravel 12/13; kiểm tra relationship type, selected columns và foreign key cần cho hydration. [Tài liệu relationships 13.x](https://laravel.com/docs/13.x/eloquent-relationships).

## Query Builder nâng cao: lateral join, JSON và full-text

Khi quan hệ cần **top-N theo từng parent** hoặc phép tổng hợp phức tạp, lateral subquery có thể diễn đạt việc subquery tham chiếu row hiện tại:

```php
$recentPosts = DB::table('posts')
    ->select('id as post_id', 'title', 'created_at')
    ->whereColumn('user_id', 'users.id')
    ->latest()
    ->limit(3);

$rows = DB::table('users')
    ->leftJoinLateral($recentPosts, 'recent_posts')
    ->select('users.id', 'users.name', 'recent_posts.post_id', 'recent_posts.title')
    ->get();
```

Lateral join được đánh giá cho từng row phía ngoài và có thể tạo tối đa N row kết quả cho mỗi parent; nó khác eager loading (hydrate model graph) và `joinSub` (subquery không tham chiếu row hiện tại). Hỗ trợ cú pháp/hiệu năng phụ thuộc database/version. Kiểm tra grammar/EXPLAIN trên engine production; nếu mục tiêu là model relations, eager loading thường dễ hiểu và ổn định hơn.

Các predicate chuyên dụng giúp tận dụng kiểu dữ liệu/index của engine:

```php
$products = DB::table('products')
    ->whereJsonContains('attributes->colors', 'blue')
    ->whereFullText(['name', 'description'], 'wireless keyboard')
    ->get();
```

- `whereJsonContains`/`whereJsonDoesntContain` chỉ chạy trên JSON operators mà grammar/driver hỗ trợ; JSON path và array semantics có thể khác engine.
- `whereJsonContainsKey`/`whereJsonDoesntContainKey` kiểm tra path có key; phân biệt key vắng với key có giá trị `null` nếu engine biểu đạt được semantics đó. `whereJsonLength(path, operator, length)` phù hợp kiểm tra số phần tử array, không thay validation/schema cho JSON document.
- `whereFullText`/`orWhereFullText` cần full-text index phù hợp; cú pháp được Laravel chuyển theo database nhưng ranking, stemming, stop words và tokenizer vẫn theo engine.
- Bind parameter bảo vệ **value**, không bind được tên table/column, direction hoặc SQL fragment. Nếu cần dynamic identifier, map input qua allowlist; tránh nối input vào `orderByRaw`, `selectRaw`, `whereRaw`.
- `DB::raw()`/`selectRaw()` hữu ích với expression có bindings; `DB::unprepared()` không bind parameters và đặc biệt nguy hiểm với input không tin cậy. DDL có thể implicit commit trong một số engine dù đang ở transaction.

Đừng chuyển query sang raw SQL chỉ vì ORM không có method đúng tên; trước tiên xác định query plan, driver capability, khả năng test và rủi ro portability.

### `whereAny`, `whereAll`, `whereNone`: cùng predicate trên nhiều cột

```php
$term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $validatedSearch).'%';

$users = DB::table('users')
    ->where('tenant_id', $tenantId)
    ->whereAny(['name', 'email', 'phone'], 'like', $term)
    ->get();
```

- `whereAny([...], operator, value)` tạo nhóm OR: khớp ít nhất một cột.
- `whereAll([...], operator, value)` tạo nhóm AND: mọi cột đều phải khớp.
- `whereNone([...], operator, value)` phủ định nhóm OR: không cột nào khớp.

Các helper tự nhóm điều kiện cột trong ngoặc; điều kiện tenant/authorization bên ngoài tiếp tục kết hợp bằng AND. Chỉ lấy danh sách cột từ allowlist cố định—PDO bind value chứ không bind identifier. `LIKE` wildcard `%`/`_` có semantics riêng, nên quyết định rõ người dùng được phép wildcard hay phải escape theo database/driver.

`whereNone` cần chú ý SQL three-valued logic: nếu một cột nullable là `NULL`, biểu thức `column LIKE ...` là UNKNOWN; `NOT (A OR B)` có thể cũng thành UNKNOWN và row bị loại khỏi kết quả. Nếu nghiệp vụ muốn coi null là “không match”, biểu đạt policy tường minh (ví dụ `whereNull`/`COALESCE`) và kiểm tra SQL/EXPLAIN trên driver mục tiêu.

### `whereNullSafeEquals`: so sánh hai giá trị nullable

```php
$lastLoginIp = $request->input('last_login_ip');

$users = DB::table('users')
    ->whereNullSafeEquals('last_login_ip', $lastLoginIp)
    ->get();
```

`whereNullSafeEquals`/`orWhereNullSafeEquals` coi `NULL` bằng `NULL`, khác phép so sánh SQL thông thường vốn cho kết quả UNKNOWN khi một vế null. Hữu ích khi tham số lọc được phép null; vẫn phải validate/authorize ý nghĩa “không có IP”. Cú pháp được grammar chuyển theo driver, nên xác minh trên engine mục tiêu.

### Vector similarity query trên Query Builder

```php
$documents = DB::table('documents')
    ->where('tenant_id', $tenantId)
    ->whereVectorSimilarTo('embedding', $queryVector, minSimilarity: 0.65)
    ->limit(20)
    ->get();
```

`whereVectorSimilarTo()` lọc theo cosine similarity và mặc định sắp xếp gần nhất trước; `minSimilarity` nằm trong `[0.0, 1.0]`, với `1.0` là giống hệt. Có thể truyền `order: false` nếu muốn tự chọn thứ tự khác, nhưng khi đó hãy tự thêm tie-breaker ổn định (`created_at`, khóa chính) nếu phân trang/độ lặp kết quả quan trọng. Query Builder còn có `selectVectorDistance()`, `whereVectorDistanceLessThan()` và `orderByVectorDistance()` để chọn theo **distance** thay vì similarity; không đảo ngưỡng similarity thành distance mà chưa kiểm tra metric/driver.

```php
// PostgreSQL: extension phải tồn tại trước khi tạo vector column.
Schema::ensureVectorExtensionExists();

Schema::create('documents', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('tenant_id')->index();
    $table->vector('embedding', dimensions: 1536)->index();
});

```

Laravel hỗ trợ vector column/query trên PostgreSQL với `pgvector` và MariaDB 11.7+. Dimension phải khớp embedding model ở cả ingest/query; vector index mặc định dùng cosine distance. Kiểm tra extension, index operator class/plan và migration trên engine production. Nếu truyền plain text thay vì vector, Laravel có thể gọi Laravel AI SDK để tạo embedding—điều đó thêm provider dependency, latency, chi phí và khả năng gửi nội dung ra ngoài; trong đường request quan trọng, cân nhắc tạo embedding tường minh trước và truyền vector.

Đặt tenant/authorization filters trong cùng query và vẫn authorize record trước khi trả nội dung. Vector similarity chỉ là xếp hạng retrieval, không phải quyền truy cập hay bằng chứng nguồn đúng; cân nhắc lọc ACL trước khi rerank và giới hạn candidate count.

### Predicate theo dải và danh sách số nguyên lớn

```php
// Tìm sản phẩm mà giá trị đề nghị nằm trong khoảng giá từng row.
$products = DB::table('products')
    ->whereValueBetween($quotedPrice, ['min_price', 'max_price'])
    ->get();

// Lọc các row có số đo nằm trong hai cột ngưỡng trên cùng row.
$patients = DB::table('patients')
    ->whereBetweenColumns('weight', ['minimum_allowed_weight', 'maximum_allowed_weight'])
    ->get();

// Phủ định dải cột; row có NULL vẫn chịu SQL UNKNOWN.
$outOfRange = DB::table('products')
    ->whereValueNotBetween($quotedPrice, ['min_price', 'max_price'])
    ->get();

// Tập IDs rất lớn nhưng đã parse/validate là integer.
$rows = DB::table('events')->whereIntegerInRaw('id', $validatedIntegerIds)->get();
```

`whereValueBetween(value, [minColumn, maxColumn])`/`whereValueNotBetween` đảo hướng so sánh so với `whereBetween(column, [lower, upper])`; `whereBetweenColumns` so cột bên trái với hai cột trên cùng row. `BETWEEN` bao gồm hai biên; nếu cần biên mở, viết `>`/`<` tường minh. `NOT BETWEEN` với một ngưỡng null không tự thành true; tên cột phải cố định/allowlist.

`whereIntegerInRaw`/`whereIntegerNotInRaw` giảm memory bindings cho danh sách integer lớn bằng cách đưa integer literals vào SQL thay vì tạo binding cho từng phần tử. Chỉ dùng với input đã được xác thực/chuyển thành integer; không truyền chuỗi tùy ý hoặc giá trị decimal. Nó không làm `IN` list miễn phí: SQL vẫn dài, parse tốn CPU, có giới hạn engine và có thể tạo query plan kém; với danh sách rất lớn, cân nhắc join bảng tạm/values table hoặc subquery.

### `whereLike`: tìm chuỗi mà không tự viết raw SQL

```php
$users = DB::table('users')
    ->where('tenant_id', $tenantId)
    ->whereLike('email', '%@example.com')
    ->get();

$exactCase = DB::table('users')
    ->whereLike('name', '%McDonald%', caseSensitive: true)
    ->get();
```

`whereLike`/`orWhereLike` và biến thể `whereNotLike`/`orWhereNotLike` cho pattern match qua Query Builder; mặc định không phân biệt hoa thường, có thể yêu cầu `caseSensitive: true`. Case sensitivity vẫn phụ thuộc grammar/collation; Laravel docs hiện ghi tùy chọn này chưa hỗ trợ trên SQL Server. Đây là pattern matching, không phải full-text search: `%term%` thường không tận dụng B-tree index như prefix search, và không có ranking/tokenization. Với truy vấn tìm kiếm lớn, cân nhắc full-text index/Scout theo yêu cầu, đo query plan và kiểm soát wildcard từ input.

## Scalar reads, aggregates và bulk lifecycle

| API | Kết quả | Khi phù hợp / giới hạn |
| --- | --- | --- |
| `exists()` / `doesntExist()` | `bool` | Chỉ cần biết có hàng; không hydrate Model |
| `value('column')` | scalar hoặc `null` | Đọc một cột của hàng đầu tiên; đặt điều kiện/thứ tự rõ nếu nhiều hàng |
| `pluck('column')` | Collection các giá trị | Chỉ lấy cột cần thiết; không trả Model đầy đủ |
| `count`, `sum`, `avg`, `min`, `max` | scalar aggregate | Tính trong database thay vì tải hết dữ liệu |
| `update([...])` trên Builder | số hàng bị ảnh hưởng | Bulk SQL; không chạy model events cho từng model |
| `delete()` trên Builder | số hàng bị ảnh hưởng | Bulk delete; xem soft delete/global scopes và không trông chờ observer từng model |
| `$model->save()` / `$model->delete()` | Model/bool tùy API | Đi qua lifecycle của instance và model events |

Chọn bulk API vì lượng dữ liệu lớn hoặc atomic SQL, nhưng hãy chuyển side effects quan trọng sang một cơ chế tường minh. `exists()` chỉ là ảnh chụp tại thời điểm truy vấn; không đảm bảo hàng vẫn tồn tại khi ghi tiếp theo. Dùng unique/foreign-key constraint hoặc transaction/lock khi invariant phụ thuộc đồng thời.

### Đọc scalar và nhiều result set ở tầng Connection

Khi truy vấn SQL đặc thù không cần hydrate Model/row object, `DB::scalar()` lấy cột đầu tiên của hàng đầu tiên; dùng binding cho dữ liệu đầu vào:

```php
$activeCount = DB::scalar(
    'select count(*) from users where tenant_id = ? and active = ?',
    [$tenantId, true],
);
```

Nếu stored procedure trả nhiều result set, `DB::selectResultSets()` trả từng tập kết quả theo thứ tự driver cung cấp:

```php
$resultSets = DB::selectResultSets('CALL monthly_report(?)', [$month]);
$summary = $resultSets[0] ?? [];
$rows = $resultSets[1] ?? [];
```

Đây là API cấp Connection, không áp Eloquent scopes/casts/events. Hỗ trợ nhiều result set phụ thuộc PDO driver và cách procedure được viết; kiểm tra production driver, quyền truy cập và xử lý result set rỗng. Không ghép input trực tiếp vào SQL string.

## Bulk write và xử lý nhiều hàng

| API | Loại | Dùng khi | Cảnh báo |
| --- | --- | --- | --- |
| `upsert($rows, $uniqueBy, $update)` | Eloquent/Query Builder bulk write | Đồng bộ nhiều hàng trong ít statement | Database unique indexes/driver quyết định conflict semantics; không chạy lifecycle từng model |
| `$model->increment()` / `decrement()` | Eloquent Model instance đã tồn tại | Cộng/trừ atomic; cập nhật state instance và phát `updating`/`updated` | Không tương đương `save()` đầy đủ; kiểm tra event/cast và invariant |
| `Model::query()->increment()` / `decrement()` | Eloquent Builder bulk SQL | Cộng/trừ hàng theo điều kiện | Không phát event cho từng model; có thể cập nhật `updated_at` |
| `chunkById($size, $callback)` | Builder iteration | Duyệt rồi cập nhật theo key | Thêm điều kiện key; nhóm các điều kiện `OR`; không tạo snapshot |
| `lazyById($size)` | Builder → LazyCollection | Stream theo key, giảm memory | Tương tự chunk-by-id; dữ liệu thay đổi trong lúc quét có ảnh hưởng |
| `lockForUpdate()` | Query Builder/Eloquent Builder | Khóa row trong transaction khi cần serialize cạnh tranh | SQL/hiệu lực tùy driver, index và isolation; không dùng như lock toàn cục |
| `sharedLock()` | Query Builder/Eloquent Builder | Đọc với shared lock theo driver | Khác biệt driver; không thay validation/constraint |

```php
DB::transaction(function () use ($productId, $quantity) {
    $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
    if ($product->stock < $quantity) {
        throw new InsufficientStock();
    }
    $product->decrement('stock', $quantity);
}, attempts: 3);
```

Retry có thể chạy closure nhiều lần. Giữ side effects ngoài transaction hoặc đưa qua outbox/idempotent consumer. Xem [database concurrency lab](../../examples/labs/database-concurrency/README.md).

Đừng nhầm hai dạng `increment`: gọi trên instance đã hydrate phát `updating` và `updated`, còn gọi trên Builder thực thi bulk update và bỏ qua model events. Nếu observer là nơi ghi audit hoặc đồng bộ domain state, chọn instance operation hoặc phát một sự kiện nghiệp vụ rõ ràng; không dựa vào observer cho bulk SQL.

## Chọn nhanh

| Ý định | Lựa chọn |
| --- | --- |
| Không tồn tại là bình thường | `find()`/`first()` và xử lý `null` |
| Không tồn tại là lỗi tài nguyên | `findOrFail()`/`firstOrFail()` |
| Phải có đúng một bản ghi | `sole()` + unique constraint nếu là invariant |
| Khởi tạo nếu chưa có nhưng chưa lưu | `firstOrNew()` |
| Tìm rồi tạo nếu thiếu | `firstOrCreate()` hoặc `createOrFirst()` theo version/constraint |
| Cập nhật hoặc tạo theo nghiệp vụ | `updateOrCreate()`; đánh giá concurrency |
| Nhiều thao tác DB phải cùng thành công | `DB::transaction()` |

## Nguồn chính thức

- [Eloquent](https://laravel.com/docs/13.x/eloquent) · [Database transactions](https://laravel.com/docs/13.x/database#database-transactions) · [Query Builder](https://laravel.com/docs/13.x/queries)
- [Queue jobs and database transactions](https://laravel.com/docs/13.x/queues#jobs-and-database-transactions) · [Eloquent Model API](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/Model.html)
- [Laravel 13 DB facade API](https://api.laravel.com/docs/13.x/Illuminate/Support/Facades/DB.html) · [Laravel 13 transaction manager source](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Database/Concerns/ManagesTransactions.php)
- [Laravel 13 Connection API](https://api.laravel.com/docs/13.x/Illuminate/Database/Connection.html) (`scalar`, `selectResultSets`)
- [Lateral joins](https://laravel.com/docs/13.x/queries#lateral-joins) · [JSON clauses](https://laravel.com/docs/13.x/queries#json-where-clauses) · [Full-text clauses](https://laravel.com/docs/13.x/queries#full-text-where-clauses)
- [Vector similarity clauses](https://laravel.com/docs/13.x/queries#vector-similarity-clauses) · [Migrations and vector columns](https://laravel.com/docs/13.x/migrations)
- [LIKE clauses](https://laravel.com/docs/13.x/queries#additional-where-clauses)
- [Laravel 13 upsert driver behavior](https://laravel.com/docs/13.x/upgrade#database-upsert-with-mysql-or-mariadb)
- [Raw statements và binding](https://laravel.com/docs/13.x/database#running-an-unprepared-statement)
- Laravel 13 additions: [framework changelog](https://laravel.com/framework/docs/changelog) · [Eloquent Builder API](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/Builder.html)
