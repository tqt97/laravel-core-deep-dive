# Eloquent: truy vấn và ghi dữ liệu

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải xác định receiver và write connection trước khi suy luận atomicity, model events, replica visibility hoặc exception contract.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [`find()` và `findOrFail()`](#find-va-findorfail)
- [`firstOrFail()` và `sole()`](#firstorfail-va-sole)
- [`firstOrNew()` và `firstOrCreate()`](#firstornew-va-firstorcreate)
- [`createOrFirst()`](#createorfirst)
- [`updateOrCreate()` và `upsert()`](#updateorcreate-va-upsert)
- [`createOrFail()` — đính chính tên hàm](#createorfail-dinh-chinh-ten-ham)
- [`DB::transaction()`](#dbtransaction)
- [Đọc sau khi ghi khi dùng read replica](#doc-sau-khi-ghi-khi-dung-read-replica)
- [Transaction duration và query inspection](#transaction-duration-va-query-inspection)
- [Scalar `OrFail` và callback fallback](#scalar-orfail-va-callback-fallback)
- [Eager loading và quan hệ](#eager-loading-va-quan-he)
- [Query Builder nâng cao: lateral join, JSON và full-text](#query-builder-nang-cao-lateral-join-json-va-full-text)
- [Scalar reads, aggregates và bulk lifecycle](#scalar-reads-aggregates-va-bulk-lifecycle)
- [Bulk write và xử lý nhiều hàng](#bulk-write-va-xu-ly-nhieu-hang)
- [Chọn nhanh](#chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| Nhóm API | Vai trò | Rủi ro cần kiểm soát |
| --- | --- | --- |
| find, first, firstOrFail, sole | Lookup theo primary key, predicate hoặc cardinality | first không chứng minh uniqueness; sole cũng không thay unique index |
| firstOrNew, firstOrCreate, createOrFirst, updateOrCreate | Các biến thể read-then-write/create-if-absent | Race condition, soft delete, mass assignment và unique constraint |
| upsert, bulk update, delete | Ghi trực tiếp nhiều row ở SQL | Không hydrate model và không chạy lifecycle event từng row |
| DB::transaction | Gom nhiều query thành commit/rollback | Closure có thể retry; không đặt HTTP/file/queue wait bên trong |
| DB::listen, pretend, query duration | Quan sát và dựng SQL | Không nhầm telemetry với query plan; phải redact dữ liệu nhạy cảm |
| firstOr, valueOrFail, soleValue | Fallback hoặc lấy scalar với cardinality rõ | Scalar API không hydrate model; soleValue vẫn cần unique index |
| with, withCount, loadMissing | Kiểm soát eager loading và aggregate relation | Selected columns phải đủ khóa; tránh query ngầm trong serializer |
| exists, value, pluck, scalar | Projection nhỏ và boolean guard | Chọn đúng kiểu output để tránh hydrate dư thừa |
| increment, decrement, chunkById, lazyById | Atomic counter và scan theo key | Key phải ổn định/indexed; bulk path có boundary event khác |
| lockForUpdate, sharedLock | Serialize cạnh tranh khi đọc/ghi | Chỉ có ý nghĩa trong transaction và phụ thuộc isolation/driver |
| incrementOrCreate, incrementEach | Tăng counter khi có hoặc chưa có row | Cần unique key/check constraint; lifecycle khác instance save và bulk update |
| whereAny, whereAll, whereNone | Gom predicate trên nhiều cột | Cột phải allowlist; `NULL` và wildcard có semantics SQL riêng |
| whereNullSafeEquals, whereValueBetween | So sánh nullable hoặc value với cột biên | Xác minh grammar/driver; không nhầm với `whereBetween` |
| vector similarity, whereLike | Retrieval theo vector hoặc pattern text | Metric/collation/index quyết định kết quả; không thay authorization/full-text |
## `find()` và `findOrFail()`


#### `find()`

```php
$user = User::query()->find($id);
// Output: User|null; không có row trả null, không ném exception.
```

**Bản chất.** `find()` dùng primary key và trả `Model|null`; không có row là dữ liệu bình thường, không phải exception.

**Khi dùng.** Dùng khi missing là kết quả hợp lệ của lookup; nếu endpoint bắt buộc resource, chọn findOrFail() và scope tenant trước đó.

> [!NOTE]
> `find()` chỉ dùng primary key; test tenant khác hoặc row soft-deleted để chứng minh việc thêm scope trước terminal lookup là bắt buộc. Record tồn tại không đồng nghĩa caller được phép đọc.


#### `findOrFail()`

```php
$user = User::query()->findOrFail($id);
// Output: User; thiếu id ném ModelNotFoundException để HTTP layer có thể trả 404.
```

**Bản chất.** `findOrFail()` cùng lookup primary key nhưng chuyển missing thành `ModelNotFoundException`; nó không kiểm tra quyền hoặc uniqueness ngoài primary key.

**Khi dùng.** Dùng ở boundary mà missing phải trở thành exception/404; scope authorization trước khi gọi.



`findOrFail` chỉ biểu đạt trường hợp không tìm thấy. Connection errors, constraint errors vẫn là loại lỗi khác.

> [!NOTE]
> `ModelNotFoundException` không có nghĩa là user được phép truy cập; policy/tenant scope phải chạy trước.

## `firstOrFail()` và `sole()`


#### `firstOrFail()`

```php
$user = User::query()->where('email', $email)->firstOrFail();
// Output: trả user đầu tiên theo query; không có row thì ném ModelNotFoundException.
```

**Bản chất.** `firstOrFail()` chỉ yêu cầu có ít nhất một row; nếu query không có order tường minh, “first” không phải business ordering.

**Khi dùng.** Dùng cho resource lookup ở HTTP boundary khi missing phải trở thành 404. Nếu nhiều row là lỗi dữ liệu, API này không phát hiện invariant đó.

> [!NOTE]
> `firstOrFail()` chỉ yêu cầu có ít nhất một row và lấy row đầu theo order; nếu nhiều row là lỗi invariant, dùng `sole()` hoặc unique constraint.

#### `sole()`

```php
$setting = Setting::query()->where('key', $key)->sole();
// Output: đúng một setting được trả về; thiếu hoặc có bản ghi thứ hai đều là lỗi.
```

**Bản chất.** `sole()` biểu đạt cardinality “exactly one”, nhưng không tự tạo unique constraint và có thể phải kiểm tra thêm row để phát hiện duplicate.

**Khi dùng.** Dùng khi duplicate là data corruption cần phát hiện sớm; dùng migration unique index nếu invariant phải được bảo vệ bền vững.

> [!NOTE]
> `sole()` biến duplicate thành lỗi đọc rõ ràng; thay bằng `first()` sẽ làm dữ liệu bất thường lọt qua và khó truy vết.

```php
$user = User::where('email', $email)->firstOrFail();
$setting = Setting::where('key', $key)->sole();
// Output: firstOrFail() chỉ yêu cầu có row; sole() fail nếu key có 0 hoặc nhiều hơn một row.
```

- `firstOrFail`: cần ít nhất một kết quả; nếu nhiều kết quả thì lấy kết quả đầu theo query.
- `sole`: kỳ vọng chính xác một kết quả; 0 hoặc nhiều hơn 1 sẽ phát sinh exception.
- Nếu cần tính duy nhất dữ liệu bền vững, tạo unique constraint trong database; `sole()` không thay thế constraint.

## `firstOrNew()` và `firstOrCreate()`


#### `firstOrNew()`

```php
$draft = Draft::query()->firstOrNew(['external_id' => $id]);
// Output: model tồn tại hoặc model mới với exists=false; chưa có INSERT.
$draft->fill(['title' => $title])->save();
// Output: chỉ sau save() dữ liệu mới được ghi và lifecycle mới chạy.
```

**Bản chất.** `firstOrNew()` trả model đã tìm thấy hoặc một instance mới chưa persist; nó không tự INSERT và không tự giải quyết race giữa hai lookup.

**Khi dùng.** Dùng cho form draft hoặc flow cần thay đổi nhiều field trước insert. Sau `firstOrNew()` phải phân biệt `exists=false` với row đã tìm thấy; unique constraint và conflict handling vẫn bắt buộc khi save chạy đồng thời.

> [!NOTE]
> `firstOrNew()` chỉ trả instance chưa lưu khi thiếu row; hai request vẫn có thể cùng thấy thiếu, nên unique index và xử lý conflict vẫn bắt buộc.

#### `firstOrCreate()`

```php
$record = WebhookReceipt::query()->firstOrCreate(
    ['provider' => $provider, 'event_id' => $eventId],
    ['payload' => $payload],
);
// Output: trả row đã có hoặc row vừa insert; unique index bảo vệ duplicate.
```

**Bản chất.** `firstOrCreate()` đọc trước rồi tạo khi thiếu; values không được dùng để update row đã tồn tại.

**Khi dùng.** Dùng cho create-if-absent có business key rõ; cần xử lý soft delete/global scope và unique conflict theo nghiệp vụ.

> [!NOTE]
> `firstOrCreate()` gom read/create thành convenience flow nhưng không thay thế unique index, transaction hoặc idempotency key khi request có thể retry/cạnh tranh.

```php
$draft = Draft::firstOrNew(['external_id' => $id]); // thiếu thì object chưa lưu
$record = WebhookReceipt::firstOrCreate(
    ['provider' => $provider, 'event_id' => $eventId],
    ['payload' => $payload],
);
// Output: draft chưa persist; receipt được insert nếu business key chưa tồn tại.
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
// Output: default closure chỉ phục vụ nhánh create; row hiện hữu không bị overwrite.
```

## `createOrFirst()`


#### `createOrFirst()`

```php
$receipt = WebhookReceipt::query()->createOrFirst(
    ['provider' => 'stripe', 'event_id' => $eventId],
    ['payload' => $payload],
);
// Output: row vừa tạo hoặc row hiện hữu; unique index phải bảo vệ cặp provider/event_id.
```

**Bản chất.** Ở các version có API này, `createOrFirst()` thử tạo trước rồi khi gặp unique constraint violation sẽ tìm bản ghi đã có theo attributes. Dùng cho create-if-absent với unique key được database bảo vệ; không thay thế cho thiết kế idempotency đầy đủ.

**Khi dùng.** Dùng cho create-if-absent khi business key đã có unique constraint và muốn tận dụng create-first để giảm read-before-write. Không dùng để update row hiện hữu hoặc thay thế idempotency key cho side effect ngoài database.


Không nhầm `createOrFirst` với `createOrFail`: đây không phải hai cách viết tương đương.

> [!NOTE]
> Khi kiểm tra, concurrent insert cùng business key chỉ tạo một row và request còn lại đọc đúng row đó; conflict từ index khác, deadlock hoặc lỗi connection phải được ném ra thay vì bị coi là duplicate hợp lệ.

## `updateOrCreate()` và `upsert()`


#### `updateOrCreate()`

```php
$profile = Profile::query()->updateOrCreate(
    ['user_id' => $userId],
    ['display_name' => $name],
);
// Output: Profile đã persisted; đường đi Eloquent có thể phát model events.
```

**Bản chất.** `updateOrCreate()` đọc theo attributes rồi update hoặc insert; nó trả model nhưng không nên được xem là một statement atomic chống race.

**Khi dùng.** Dùng khi muốn trả model đã persist và chạy lifecycle Eloquent; không coi đây là một SQL upsert atomic.

> [!NOTE]
> Giá trị trả về là model nhưng thao tác không phải phép kiểm tra-ghi atomic cho mọi driver; bảo vệ key ở database.


#### `upsert()`

```php
$affected = DB::table('profiles')->upsert(
    [['user_id' => $userId, 'display_name' => $name]],
    ['user_id'],
    ['display_name'],
);
// Output: số row database xử lý; không trả collection model và không chạy event từng model.
```

**Bản chất.** `upsert()` gửi bulk conflict statement xuống database; không hydrate model và không phát lifecycle event từng row.

**Khi dùng.** Dùng khi conflict key đã được database bảo vệ và payload có thể đi qua bulk SQL; phát event/audit riêng nếu domain cần.



`upsert` cần unique index tương ứng với cặp conflict key; `uniqueBy` không tự tạo constraint. Trên MySQL/MariaDB, driver bỏ qua danh sách `uniqueBy` khi xác định conflict và dùng mọi primary/unique index của bảng; vì vậy một unique index khác cũng có thể làm row conflict ngoài business key dự kiến. Laravel 13 yêu cầu `uniqueBy` không rỗng nhưng vẫn không thể ép MySQL dùng riêng danh sách đó. Dùng Query Builder khi muốn bulk SQL thô hơn; dùng Eloquent Builder nếu cần semantics timestamps/unique IDs theo model. Cả hai đều không phát lifecycle event cho từng model.

> [!NOTE]
> `upsert()` bỏ qua model event/cast lifecycle; audit, cache và search sync phải có đường riêng.

Laravel 13 còn có hai counter API hữu ích:

#### `incrementOrCreate()`

```php
$login = LoginStat::query()->incrementOrCreate(
    ['user_id' => $userId],
    'count',
    1,
);

// Output: incrementOrCreate trả model; counter được tăng hoặc row mới được tạo.
```

**Bản chất.** `incrementOrCreate()` tìm row theo attributes rồi tăng counter hoặc tạo row khi thiếu; kết quả là model có lifecycle của Eloquent.

**Khi dùng.** Dùng cho counter per business key khi schema có unique constraint bảo vệ việc tạo row cạnh tranh.


> [!NOTE]
> Counter không tự chống overflow, số âm hoặc duplicate business key; dùng unique/check constraint và xử lý audit/cache ngoài path này.

#### `incrementEach()`

```php
$affected = User::query()
    ->whereIn('id', $ids)
    ->incrementEach(['login_count' => 1]);
// Output: affected-row count; bulk SQL không hydrate từng User và không phát observer từng model.
```

**Bản chất.** `incrementEach()` cập nhật nhiều cột counter trên các row match trong một bulk operation; nó không phải persistence path của từng instance.

**Khi dùng.** Dùng khi cần tăng nhiều counter cùng lúc và caller không cần model events/casts/accessor từng row.

> [!NOTE]
> Bulk increment vẫn có thể vượt lower/upper bound; dùng predicate/check constraint và kiểm tra affected rows để phát hiện row không match.

## `createOrFail()` — đính chính tên hàm


#### `create()`

```php
$user = User::create(['name' => $name]);
// Output: User đã được persist hoặc exception từ mass-assignment/database lifecycle.
```

**Bản chất.** `create()` mass-assign attributes, instantiate model và gọi save qua Eloquent lifecycle. Kết quả là model đã tồn tại hoặc exception theo nguyên nhân; đây không phải transaction boundary cho các ghi liên quan.

**Khi dùng.** Dùng khi cần tạo một model qua mass-assignment và muốn events/casts/accessors chạy như persistence thông thường; dùng `fill()` + `saveOrFail()` nếu cần biểu đạt rõ failure contract.

> [!NOTE]
> `create()` vẫn chịu mass-assignment, nên attributes ngoài `$fillable` có thể bị discard/throw tùy strictness. Assertion phải kiểm tra cả row được tạo và event/observer side effect nếu workflow phụ thuộc chúng.

#### `createOrFail()` (không có trong Eloquent chuẩn)

```php
// Không có lời gọi Laravel chuẩn tương ứng:
$user = User::createOrFail(['name' => $name]);
// Output: lỗi method not found nếu ứng dụng không tự định nghĩa macro/method này.
```

**Bản chất.** `createOrFail()` không phải API chuẩn của Eloquent Model/Builder trong Laravel 13. Tên này chỉ có ý nghĩa nếu codebase tự định nghĩa macro, trait hoặc wrapper riêng.

**Khi dùng.** Không dùng tên này trong tài liệu/framework contract; nếu project có wrapper, phải dẫn link tới implementation và mô tả transaction/event semantics của wrapper đó, không suy ra từ tên method.

> [!WARNING]
> Một helper tự đặt tên `createOrFail()` có thể mở transaction hoặc nuốt exception khác nhau. Test trực tiếp implementation của project trước khi thay thế bằng `create()` hoặc `saveOrFail()`.

#### `saveOrFail()`, `updateOrFail()`, `deleteOrFail()`

```php
$user->name = $name;
$user->saveOrFail();
// Output: instance được ghi hoặc exception; transaction scope chỉ bao phủ thao tác model này.
```

**Bản chất.** Các method instance này ném exception khi persistence thất bại và cung cấp transaction boundary cho một thao tác model; chúng không biến nhiều ghi liên quan thành atomic workflow.

**Khi dùng.** Dùng khi caller muốn failure hiện rõ thay vì kiểm tra bool; dùng `DB::transaction()` khi cùng use case có nhiều model hoặc side effect sau commit.

> [!NOTE]
> `updateOrFail()` vẫn chịu mass-assignment rules của `update()`. Test lỗi ở child/audit record để chứng minh transaction boundary rộng hơn nếu nghiệp vụ yêu cầu all-or-nothing.

#### `saveOrIgnore()`

```php
$user = new User(['email' => $email, 'name' => $name]);
$inserted = $user->saveOrIgnore();
// Output: true khi insert thành công; false khi unique conflict được bỏ qua.
// Lỗi connection, permission hoặc constraint khác vẫn phải được xử lý.
```

**Bản chất.** `saveOrIgnore()` là insert-ignore ở persistence boundary; nó không update row đã tồn tại và không trả canonical model cho caller.

**Khi dùng.** Dùng khi duplicate là kết quả hợp lệ của best-effort insert; không dùng để che lỗi schema, lỗi kết nối hoặc payload không hợp lệ.

> [!IMPORTANT]
> Unique index phải tồn tại ở database. `false` chỉ cho biết save path không tạo row; event/observer có thể hủy save, vì vậy không suy ra chắc chắn đó là duplicate nếu cần phân biệt nguyên nhân. Nếu cần trả row hiện hữu, dùng flow lookup/create phù hợp.


Nếu cần tìm-or-create, chọn `firstOrCreate`/`createOrFirst` theo version và unique index. Nếu cần validate trước khi tạo, dùng validation/domain rules rõ ràng. Đừng tự đặt method `createOrFail` rồi ngầm định nó có transaction nếu implementation không làm vậy.

## `DB::transaction()`


#### `DB::transaction()`

```php
$order = DB::transaction(function () use ($payload): Order {
    $order = Order::create($payload);
    $order->items()->createMany($payload['items']);
    return $order;
}, attempts: 3);
// Output: commit khi closure thành công; deadlock có thể khiến closure chạy lại.
```

**Bản chất.** Transaction gom các query trên cùng connection thành một đơn vị commit/rollback. Nếu closure ném exception, Laravel rollback rồi ném tiếp; nếu thành công, Laravel commit.

**Khi dùng.** Closure rollback khi ném lỗi; retry có thể chạy lại toàn bộ closure.

> [!WARNING]
> `attempts: 3` có thể chạy lại toàn bộ closure sau deadlock/serialization failure. Không gọi payment, gửi email hoặc ghi file không idempotent bên trong; ghi intent vào DB rồi xử lý sau commit.



Transaction gom các query trên cùng connection thành một đơn vị commit/rollback. Nếu closure ném exception, Laravel rollback rồi ném tiếp; nếu thành công, Laravel commit. `attempts` là tổng số lần chạy transaction tối đa, gồm lần đầu; `attempts: 3` cho tối đa hai lần chạy lại nếu deadlock:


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

#### `DB::afterCommit($callback)`

```php
DB::transaction(function () use ($order): void {
    $order->save();
    DB::afterCommit(fn () => PublishOrderChanged::dispatch($order->getKey()));
});
// Output: callback chỉ được gọi sau commit thành công; rollback thì callback không chạy.
```

**Bản chất.** `afterCommit()` đăng ký callback gắn với transaction hiện hành. Callback chạy sau khi database commit, nên lỗi bên trong callback không thể rollback transaction đã hoàn tất.

**Khi dùng.** Dùng để phát signal/cache invalidation sau commit; dùng outbox khi cần durability/retry độc lập thay vì coi callback là exactly-once delivery.

> [!IMPORTANT]
> Đăng ký callback ngoài transaction không tạo guarantee “sau commit”. Test cả commit và exception/rollback, đồng thời kiểm tra callback không được phát khi transaction bị rollback.

#### `DB::afterRollBack($callback)`

```php
DB::transaction(function (): void {
    DB::afterRollBack(fn () => logger()->notice('transaction rolled back'));
    throw new RuntimeException('abort');
});
// Output: callback rollback được gọi khi transaction thất bại; dữ liệu đã commit trước đó không bị hoàn tác.
```

**Bản chất.** `afterRollBack()` đăng ký cleanup/notification cho transaction scope hiện hành khi rollback xảy ra. Nó không phải compensation cho side effect đã gửi ra ngoài database.

**Khi dùng.** Dùng để dọn state tạm trong process hoặc phát metric rollback; không dùng để “undo” email, HTTP request hoặc file đã ghi.

> [!WARNING]
> Cleanup callback có thể chạy trong failure path và bản thân nó có thể lỗi; giữ callback nhỏ, idempotent và không chứa side effect không thể retry.

> [!NOTE]
> `attempts` chỉ nên xử lý deadlock/serialization failure. Khi kiểm tra, cùng transaction replay không tạo thêm row, event hoặc provider call; side effect phải nằm sau commit/outbox.

### Short-hand điều kiện của Builder


- `when($value, $callback, $default)` chạy nhánh chính khi `$value` truthy; `unless()` chạy khi falsey. Nếu `0`, `'0'` hoặc chuỗi rỗng là input hợp lệ, truyền điều kiện boolean tường minh như `$term !== null` để tránh bỏ mất filter.
- `whereKey($id)`/`whereKey([...])` lọc theo primary key mà model khai báo, hữu ích khi model không dùng cột `id` mặc định. Nó không thay authorization hoặc tenant scope.
- Callback nhận Builder hiện tại và có thể trả Builder để tiếp tục chain. Dùng `when()` cho filter tùy chọn; với điều kiện phức tạp hoặc cần phân nhánh nhiều bước, `if` tường minh thường dễ debug hơn.

#### `when($value, $callback, $default)`

```php
$query = User::query()->when(
    $term !== null,
    fn ($query) => $query->whereLike('name', "%{$term}%"),
);
// Output: callback filter chỉ chạy khi điều kiện boolean là true; Builder vẫn được trả để chain tiếp.
```

**Bản chất.** `when()` chọn callback chính hoặc callback mặc định theo truthiness của `$value`, rồi trả tiếp giá trị do callback trả về. Nó không tự validate input và không biến identifier động thành an toàn.

**Khi dùng.** Dùng cho filter tùy chọn đơn giản; dùng `if` khi nhánh có side effect, nhiều bước hoặc cần kiểm soát kiểu trả về rõ hơn.

> [!NOTE]
> `0`, `'0'` và chuỗi rỗng là falsey. Nếu đó là input hợp lệ, truyền điều kiện tường minh như `$term !== null` và viết test cho cả null/empty/zero.

#### `unless($value, $callback, $default)`

```php
$query = User::query()->unless(
    $includeInactive,
    fn ($query) => $query->where('active', true),
);
// Output: filter active được thêm khi $includeInactive là falsey.
```

**Bản chất.** `unless()` là nhánh ngược của `when()`: callback chính chạy khi value falsey. Semantics truthiness vẫn là của PHP và callback vẫn có thể làm thay đổi kiểu chain.

**Khi dùng.** Dùng khi điều kiện phủ định giúp câu query dễ đọc; dùng `when()` nếu phủ định làm người đọc khó xác định nhánh nào được áp dụng.

> [!NOTE]
> Assertion nên kiểm tra hai giá trị true/false và một giá trị falsey dễ nhầm như `0`; không dùng tên method để suy ra “false” theo strict boolean.

#### `whereKey($id)`

```php
$users = User::query()->whereKey([$firstId, $secondId])->get();
// Output: query dùng primary key do model khai báo, kể cả khi key không tên `id`.
```

**Bản chất.** `whereKey()` xây predicate theo primary key của model và nhận một key hoặc danh sách key. Nó không thêm tenant scope, authorization hoặc uniqueness guarantee.

**Khi dùng.** Dùng khi model có custom primary key hoặc muốn tránh hard-code tên cột; thêm policy/tenant predicate ở cùng query boundary.

> [!WARNING]
> `whereKey()` chỉ chứng minh record khớp primary key. Endpoint vẫn phải authorize từng record và không được coi việc key tồn tại là quyền truy cập.

## Đọc sau khi ghi khi dùng read replica

Trong read/write split, replica có replication lag. Vừa ghi primary rồi đọc replica có thể thấy dữ liệu cũ. Laravel 13 có hai mức xử lý:

#### `usingWritePdo()`

```php
$user = User::query()
    ->whereKey($userId)
    ->usingWritePdo()
    ->first();
// Output: query đọc được gửi qua write PDO của connection; chỉ áp dụng cho query này.
```

**Bản chất.** `usingWritePdo()` buộc Builder dùng write connection thay vì read PDO để tránh stale read trong critical read. Nó không đồng bộ replica và không tạo consistency guarantee cho request khác.

**Khi dùng.** Dùng cho read-after-write nhỏ cần thấy dữ liệu primary; dùng sticky/middleware nếu cần policy rộng theo request/session, nhưng phải chấp nhận tải primary tăng.

> [!IMPORTANT]
> Test phải kiểm tra query thực sự đi qua write connection trong topology read/write split. Gọi method này trên local một connection không chứng minh behavior production.


- `usingWritePdo()` tạm buộc Builder hiện tại đi qua write PDO thay vì read PDO. Dùng cho một critical read nhỏ; nó không tạo consistency guarantee cho request hoặc client khác.
- `PreventStaleDatabaseReads` middleware giữ reads của session trên write connection trong cửa sổ ngắn sau write (mặc định 2 giây); cần chạy sau `StartSession`, chỉ theo dõi default connection/session. Hữu ích cho web UX sau POST, nhưng tăng tải primary.
- `sticky` connection option dính reads sang write connection sau write trong request lifecycle; behavior rộng hơn, cân nhắc worker/session lifecycle.
- Không API nào làm replica tuyến tính nhất quán giữa nhiều request/client; nghiệp vụ cần consistency mạnh vẫn phải đọc primary hoặc thiết kế token/version semantics.


`Connection::withoutAffectingStickiness(fn () => ...)` thực hiện write phụ (ví dụ heartbeat/audit không cần primary read pin) mà không làm sticky state của các read tiếp theo đổi theo write đó.

## Transaction duration và query inspection


#### `DB::whenTransactionRunsLongerThan($ms, $callback)`

```php
DB::whenTransactionRunsLongerThan(500, function ($connection, $event): void {
    logger()->warning('long transaction', ['connection' => $connection->getName()]);
});
// Output: callback chạy khi transaction vượt 500ms; đây là telemetry, không tự rollback.
```

**Bản chất.** API đăng ký hook chẩn đoán transaction duration. Nó không dừng transaction và không rollback thay ứng dụng.

**Khi dùng.** Dùng để cảnh báo transaction giữ lock lâu; callback chỉ quan sát, không thay rollback policy.

> [!NOTE]
> Không dùng callback để thực hiện thêm query hoặc gọi provider; như vậy có thể làm transaction dài hơn.

#### `DB::connection()->totalQueryDuration()`

```php
$before = DB::connection()->totalQueryDuration();
User::query()->where('active', true)->count();
$elapsed = DB::connection()->totalQueryDuration() - $before;
// Output: tổng thời gian query của connection trong lifecycle hiện tại.
```

**Bản chất.** Đây là cumulative telemetry của connection, không phải wall-clock duration của request và không tự chỉ ra query nào chậm.

**Khi dùng.** Kết hợp với request/job context và `DB::listen()` để đo budget; reset/lifecycle phải rõ trong worker lâu sống.

> [!NOTE]
> Không so sánh trực tiếp cumulative query time với latency người dùng nếu chưa trừ network/render.

#### `DB::pretend($callback)`

```php
$queries = DB::pretend(function (): void {
    User::query()->where('active', true)->with('roles')->get();
});
// Output: thu SQL/bindings; database không thực thi nhưng closure PHP vẫn chạy.
```

**Bản chất.** `pretend()` hữu ích để inspect query shape và phát hiện N+1, nhưng không chứng minh query plan, index hoặc behavior của driver thật.

**Khi dùng.** Chỉ truyền callback không có side effect ngoài DB; không dùng nó để “test” email, event, file hoặc provider.

> [!NOTE]
> `pretend()` chỉ cho expected SQL và bindings; nó không chứng minh index, lock hoặc row count. Test performance phải chạy `EXPLAIN`/query thật trên engine và schema mục tiêu, còn `pretend()` chỉ dùng để kiểm tra query shape trước đó.

#### `DB::listen($callback)`

```php
DB::listen(function (QueryExecuted $query): void {
    if ($query->time > 100) {
        logger()->warning('slow query', ['sql' => $query->toRawSql(), 'ms' => $query->time]);
    }
});
// Output: query vượt ngưỡng được ghi telemetry; đăng ký hook một lần lúc boot.
```

**Bản chất.** `DB::listen()` nhận event sau mỗi query trên connection; nó không sửa query và không thay profiler/EXPLAIN.

**Khi dùng.** Dùng để phát hiện slow query/N+1 với sampling; redact bindings và không đăng ký lặp trong long-lived worker.

> [!NOTE]
> Log raw SQL có thể chứa PII; production nên ưu tiên metric và fingerprint query.

| `API` | Ít được dùng để | Cảnh báo |
| `---` | --- | --- |
| `DB::whenTransactionRunsLongerThan($ms, $callback)` | Tìm transaction giữ lock lâu; callback có event commit/rollback và duration | Dùng metric/alert có sampling; không log bindings/PII |
| `DB::connection()->totalQueryDuration()` | Đọc cumulative query time hiện tại | Reset/lifecycle phải đúng request/worker; không nhầm wall-clock request time |
| `DB::pretend($callback)` | Thu SQL được phát trong callback để review | Callback PHP vẫn chạy; không thực thi/không chứng minh query plan hay DDL an toàn |
| `DB::listen($callback)` | Chẩn đoán từng query | Đăng ký một lần lúc boot; không log SQL/raw bindings production mặc định |

## Scalar `OrFail` và callback fallback


#### `firstOr($columns, $callback)`

```php
$user = User::query()->where('email', $email)->firstOr(
    columns: ['id', 'email'],
    callback: fn () => User::make(['email' => $email]),
);
// Output: model từ DB hoặc model mới chưa được save.
```

**Bản chất.** `firstOr()` trả row đầu nếu có; callback chỉ là fallback khi query không có row và model fallback chưa được persist.

**Khi dùng.** Dùng fallback tạo object chưa lưu; dùng firstOrCreate() khi fallback phải persist và được database bảo vệ.

> [!NOTE]
> Callback của `firstOr()` là fallback đọc/tạo object; dùng `firstOrCreate()` nếu nghiệp vụ thực sự cần ghi và cần xử lý race bằng unique constraint.

#### `valueOrFail($column)`

```php
$name = User::query()->whereKey($id)->valueOrFail('name');
// Output: scalar name; thiếu row ném ModelNotFoundException.
```

**Bản chất.** `valueOrFail()` project một scalar từ row đầu và fail khi không có row; duplicate vẫn không bị phát hiện.

**Khi dùng.** Thiếu dữ liệu sẽ ném exception; dùng khi boundary cần fail rõ.

> [!NOTE]
> `valueOrFail()` lấy scalar của row đầu; nó không kiểm tra duplicate như `soleValue()` và không hydrate `User`.

#### `soleValue($column)`

```php
$tokenId = Invite::query()->where('code', $code)->soleValue('id');
// Output: một scalar id; 0 hoặc từ 1 row đều là lỗi cardinality.
```

**Bản chất.** `soleValue()` project scalar nhưng yêu cầu query có đúng một row; thiếu hoặc duplicate đều là lỗi cardinality.

**Khi dùng.** Bắt buộc đúng một kết quả; duplicate cũng là lỗi.

> [!NOTE]
> `soleValue()` phát hiện duplicate ở thời điểm đọc; tính đúng đắn lâu dài vẫn phải được bảo vệ bằng unique index.

## Eager loading và quan hệ


#### `with('author')`

```php
$posts = Post::query()->with('author:id,name')->get(['id', 'author_id', 'title']);
// Output: author đã loaded; không query ngầm khi serializer đọc $post->author.
```

**Bản chất.** `with('author')` eager load author ở query boundary; relation được hydrate theo batch và không nên bị giới hạn cột thiếu khóa ghép.

**Khi dùng.** Dùng khi endpoint luôn trả author; giữ author_id và author.id trong projection để hydration không âm thầm thiếu.

> [!NOTE]
> Khi giới hạn cột relation, phải giữ foreign key (`author_id`) trong model cha và primary key (`id`) của relation để Eloquent ghép đúng.

#### `withCount('comments')`

```php
$posts = Post::query()->withCount('comments')->get(['id', 'title']);
// Output: mỗi model có comments_count; relation comments chưa được hydrate.
```

**Bản chất.** `withCount('comments')` thêm aggregate `comments_count` vào select/subquery; nó không nạp các comment model.

**Khi dùng.** Dùng cho badge/count hoặc sort theo aggregate; dùng constrained count khi chỉ tính subset.

> [!NOTE]
> `withCount()` là aggregate query; nếu cần lọc theo trạng thái, dùng `withCount(['comments as approved_comments_count' => fn ($q) => $q->where('approved', true)])`.

#### `loadMissing('author')`

```php
$post = Post::query()->firstOrFail();
$post->loadMissing('author');
// Output: chỉ load author nếu relation chưa có trong model.
```

**Bản chất.** `loadMissing('author')` mutate model/collection hiện có và chỉ query relation chưa loaded; gọi ở từng item có thể tạo N+1.

**Khi dùng.** Dùng ở boundary nhận model từ nhiều nguồn; kiểm soát batch để serializer không tạo N+1.

> [!NOTE]
> `loadMissing()` hữu ích ở serializer dùng chung, nhưng vẫn cần preload ở query boundary nếu muốn tránh nhiều batch query cho một Collection model.

| `API` | Object / kết quả | Side effect và giới hạn |
| `---` | --- | --- |
| `with('author')` | Eloquent Builder → models có relation loaded | Thường thêm query theo nhóm; dùng để tránh N+1. Không tải mọi quan hệ vô hạn |
| `withCount('comments')` | Eloquent Builder → models có `{relation}_count` | Aggregate trong SQL; không trả collection comments |
| `$user->posts()` | Relation/Builder | Chưa tự tải collection; thêm điều kiện hoặc gọi terminal |
| `$user->posts` | Model property, relation result | Lazy-load nếu chưa loaded; có thể query ngầm |
| `loadMissing('author')` | Model/Collection đã có | Chỉ tải relation chưa loaded; phù hợp sau khi có model |

## Query Builder nâng cao: lateral join, JSON và full-text

Khi quan hệ cần **top-N theo từng parent** hoặc phép tổng hợp phức tạp, lateral subquery có thể diễn đạt việc subquery tham chiếu row hiện tại:


Lateral join được đánh giá cho từng row phía ngoài và có thể tạo tối đa N row kết quả cho mỗi parent; nó khác eager loading (hydrate model graph) và `joinSub` (subquery không tham chiếu row hiện tại). Hỗ trợ cú pháp/hiệu năng phụ thuộc database/version. Kiểm tra grammar/EXPLAIN trên engine production; nếu mục tiêu là model relations, eager loading thường dễ hiểu và ổn định hơn.

Các predicate chuyên dụng giúp tận dụng kiểu dữ liệu/index của engine:


- `whereJsonContains`/`whereJsonDoesntContain` chỉ chạy trên JSON operators mà grammar/driver hỗ trợ; JSON path và array semantics có thể khác engine.
- `whereJsonContainsKey`/`whereJsonDoesntContainKey` kiểm tra path có key; phân biệt key vắng với key có giá trị `null` nếu engine biểu đạt được semantics đó. `whereJsonLength(path, operator, length)` phù hợp kiểm tra số phần tử array, không thay validation/schema cho JSON document.
- `whereFullText`/`orWhereFullText` cần full-text index phù hợp; cú pháp được Laravel chuyển theo database nhưng ranking, stemming, stop words và tokenizer vẫn theo engine.
- Bind parameter bảo vệ **value**, không bind được tên table/column, direction hoặc SQL fragment. Nếu cần dynamic identifier, map input qua allowlist; tránh nối input vào `orderByRaw`, `selectRaw`, `whereRaw`.
- `DB::raw()`/`selectRaw()` hữu ích với expression có bindings; `DB::unprepared()` không bind parameters và đặc biệt nguy hiểm với input không tin cậy. DDL có thể implicit commit trong một số engine dù đang ở transaction.

Đừng chuyển query sang raw SQL chỉ vì ORM không có method đúng tên; trước tiên xác định query plan, driver capability, khả năng test và rủi ro portability.

#### `whereJsonContains()`

```php
$orders = Order::query()
    ->whereJsonContains('metadata->channels', 'mobile')
    ->get();
// Output: chỉ lấy row có giá trị mobile trong JSON path; semantics phụ thuộc grammar/driver.
```

**Bản chất.** `whereJsonContains()` tạo JSON containment predicate ở database, thay vì hydrate toàn bộ JSON rồi lọc bằng PHP. Path, array/object semantics và khả năng dùng index phụ thuộc engine.

**Khi dùng.** Dùng cho JSON field có schema ổn định và query pattern đã được index/benchmark; dùng column chuẩn hóa hoặc full-text/search index nếu filter trở thành access path chính.

> [!IMPORTANT]
> Test riêng scalar, array, missing path và JSON `null`. Hai driver có thể trả kết quả khác cho cùng JSON shape; không coi passing trên SQLite là bằng chứng cho MySQL/PostgreSQL.

#### `whereJsonDoesntContain()`

```php
$orders = Order::query()
    ->whereJsonDoesntContain('metadata->channels', 'mobile')
    ->get();
// Output: loại row JSON chứa mobile; path thiếu và JSON null cần được kiểm tra theo three-valued/driver semantics.
```

**Bản chất.** `whereJsonDoesntContain()` phủ định JSON containment predicate của `whereJsonContains()`. Missing path, `null`, array và object có thể không giống nhau giữa database grammar.

**Khi dùng.** Dùng cho exclusion filter khi đã chốt semantics missing/null; nếu “không có key” là trạng thái hợp lệ riêng, kết hợp predicate key/null tường minh.

> [!NOTE]
> Test tối thiểu phải có row chứa value, row không chứa, path thiếu và JSON `null`; đừng suy ra `NOT contains` đồng nghĩa “mọi row không có key”.

#### `whereJsonContainsKey()` và `whereJsonLength()`

```php
$orders = Order::query()
    ->whereJsonContainsKey('metadata->shipping')
    ->whereJsonLength('metadata->items', '>', 0)
    ->get();
// Output: row có path shipping và mảng items không rỗng; không hydrate JSON vào PHP để kiểm tra.
```

**Bản chất.** `whereJsonContainsKey()` kiểm tra sự tồn tại của path, còn `whereJsonLength()` kiểm tra độ dài JSON array/object theo operator. Cả hai phân biệt “path thiếu” với một số dạng `null` theo khả năng biểu đạt của driver.

**Khi dùng.** Dùng cho predicate cấu trúc trước khi đọc payload; dùng validation/schema riêng nếu cần bảo đảm nhiều field và kiểu lồng nhau.

> [!NOTE]
> Negative case phải bao gồm path thiếu, path có `null`, array rỗng và array có phần tử. Nếu nghiệp vụ cần invariant bền vững, JSON predicate không thay database constraint/domain validation.

#### `whereFullText()`

```php
$articles = Article::query()
    ->whereFullText(['title', 'body'], 'laravel queues')
    ->get(['id', 'title']);
// Output: row match full-text grammar/index của database; ranking/tokenizer không do Eloquent chuẩn hóa.
```

**Bản chất.** `whereFullText()` chuyển truy vấn sang full-text predicate của grammar/engine. Stop words, stemming, tokenizer, ranking và index requirement vẫn thuộc database.

**Khi dùng.** Dùng khi search cần tokenization/full-text index trong database; dùng `whereLike()` cho pattern đơn giản hoặc Scout/search engine khi cần ranking và scale chuyên biệt.

> [!WARNING]
> Không kiểm thử full-text chỉ bằng fixture một từ. Cần kiểm tra stop word, stemming, Unicode, empty query và query plan trên đúng engine production.

#### `whereRaw()` và `selectRaw()`

```php
$orders = Order::query()
    ->whereRaw('total_minor > ?', [$minimum])
    ->selectRaw('status, SUM(total_minor) AS total_minor_sum')
    ->groupBy('status')
    ->get();
// Output: expression raw nhận binding cho value; identifier và SQL fragment vẫn do code kiểm soát.
```

**Bản chất.** `whereRaw()`/`selectRaw()` chèn expression SQL vào Builder và cho phép bindings cho value. PDO không bind tên column/table, direction hoặc fragment SQL.

**Khi dùng.** Dùng khi grammar không biểu đạt được expression cần thiết và query plan đã được review; ưu tiên Builder API khi đủ khả năng để giữ portability.

> [!WARNING]
> Không nối input user vào raw fragment hoặc identifier. Map dynamic column/direction qua allowlist; test SQL injection, null semantics và plan regression riêng.

#### `whereAny`, `whereAll`, `whereNone`: cùng predicate trên nhiều cột

```php
$users = User::query()
    ->where('tenant_id', $tenantId)
    ->whereAny(['name', 'email'], 'like', "%{$term}%")
    ->get();
// Output: tenant predicate AND (name LIKE ... OR email LIKE ...); cột đến từ allowlist.
```

**Bản chất.** `whereAny()` tạo nhóm OR trên các cột, `whereAll()` tạo nhóm AND, còn `whereNone()` phủ định nhóm OR. Đây là query predicate, không phải validation hoặc full-text search.

**Khi dùng.** Dùng khi cùng một giá trị cần dò trên danh sách cột cố định; dùng full-text/search index nếu cần ranking, stemming hoặc scale lớn.


- `whereAny([...], operator, value)` tạo nhóm OR: khớp ít nhất một cột.
- `whereAll([...], operator, value)` tạo nhóm AND: mọi cột đều phải khớp.
- `whereNone([...], operator, value)` phủ định nhóm OR: không cột nào khớp.

Các helper tự nhóm điều kiện cột trong ngoặc; điều kiện tenant/authorization bên ngoài tiếp tục kết hợp bằng AND. Chỉ lấy danh sách cột từ allowlist cố định—PDO bind value chứ không bind identifier. `LIKE` wildcard `%`/`_` có semantics riêng, nên quyết định rõ người dùng được phép wildcard hay phải escape theo database/driver.

`whereNone` cần chú ý SQL three-valued logic: nếu một cột nullable là `NULL`, biểu thức `column LIKE ...` là UNKNOWN; `NOT (A OR B)` có thể cũng thành UNKNOWN và row bị loại khỏi kết quả. Nếu nghiệp vụ muốn coi null là “không match”, biểu đạt policy tường minh (ví dụ `whereNull`/`COALESCE`) và kiểm tra SQL/EXPLAIN trên driver mục tiêu.

> [!WARNING]
> Không nhận danh sách column từ request. Binding chỉ bảo vệ value; dynamic identifier phải đi qua allowlist.

#### `whereNullSafeEquals`: so sánh hai giá trị nullable

```php
$events = Event::query()
    ->whereNullSafeEquals('dedupe_key', $incomingKey)
    ->get();
// Output: NULL khớp NULL; các giá trị non-null dùng semantics equality của driver.
```

**Bản chất.** `whereNullSafeEquals()` biểu đạt equality trong đó hai phía `NULL` được coi là bằng nhau, thay vì để SQL trả UNKNOWN khi một vế null. Đây là semantics của predicate, không phải cast dữ liệu.

**Khi dùng.** Dùng cho dedup/filter nullable khi “cùng không có giá trị” là trạng thái hợp lệ; nếu NULL nghĩa là “bỏ qua filter”, hãy dùng điều kiện query khác.


`whereNullSafeEquals`/`orWhereNullSafeEquals` coi `NULL` bằng `NULL`, khác phép so sánh SQL thông thường vốn cho kết quả UNKNOWN khi một vế null. Hữu ích khi tham số lọc được phép null; vẫn phải validate/authorize ý nghĩa “không có IP”. Cú pháp được grammar chuyển theo driver, nên xác minh trên engine mục tiêu.

> [!NOTE]
> Test cả bốn trường hợp null/non-null; grammar và optimizer của driver có thể tạo SQL khác nhau.

#### `whereVectorSimilarTo()`, `selectVectorDistance()`, `whereVectorDistanceLessThan()`, `orderByVectorDistance()`

```php
$matches = Document::query()
    ->where('tenant_id', $tenantId)
    ->whereVectorSimilarTo('embedding', $queryVector, minSimilarity: 0.82)
    ->limit(10)
    ->get(['id', 'title']);
// Output: document gần vector truy vấn; ACL/tenant filter vẫn do query định nghĩa.
```

**Bản chất.** `whereVectorSimilarTo()` tạo predicate/ranking theo metric vector của driver; `selectVectorDistance()` và `orderByVectorDistance()` làm việc theo distance. Đây là retrieval signal, không phải authorization.

**Khi dùng.** Dùng khi column, dimension, index và embedding provider đã thống nhất; lọc tenant/ACL trước khi rerank và đặt tie-breaker nếu cần pagination ổn định.


`whereVectorSimilarTo()` lọc theo cosine similarity và mặc định sắp xếp gần nhất trước; `minSimilarity` nằm trong `[0.0, 1.0]`, với `1.0` là giống hệt. Có thể truyền `order: false` nếu muốn tự chọn thứ tự khác, nhưng khi đó hãy tự thêm tie-breaker ổn định (`created_at`, khóa chính) nếu phân trang/độ lặp kết quả quan trọng. Query Builder còn có `selectVectorDistance()`, `whereVectorDistanceLessThan()` và `orderByVectorDistance()` để chọn theo **distance** thay vì similarity; không đảo ngưỡng similarity thành distance mà chưa kiểm tra metric/driver.


Laravel hỗ trợ vector column/query trên PostgreSQL với `pgvector` và MariaDB 11.7+. Dimension phải khớp embedding model ở cả ingest/query; vector index mặc định dùng cosine distance. Kiểm tra extension, index operator class/plan và migration trên engine production. Nếu truyền plain text thay vì vector, Laravel có thể gọi Laravel AI SDK để tạo embedding—điều đó thêm provider dependency, latency, chi phí và khả năng gửi nội dung ra ngoài; trong đường request quan trọng, cân nhắc tạo embedding tường minh trước và truyền vector.

Đặt tenant/authorization filters trong cùng query và vẫn authorize record trước khi trả nội dung. Vector similarity chỉ là xếp hạng retrieval, không phải quyền truy cập hay bằng chứng nguồn đúng; cân nhắc lọc ACL trước khi rerank và giới hạn candidate count.

> [!WARNING]
> Không suy ra distance threshold từ similarity threshold bằng phép đảo số học; metric, normalization và driver quyết định semantics thực tế.

#### `whereValueBetween()`, `whereBetweenColumns()`, `whereIntegerInRaw()`, `whereIntegerNotInRaw()`

```php
$orders = Order::query()
    ->whereValueBetween($amount, ['min_amount', 'max_amount'])
    ->whereIntegerInRaw('id', array_map('intval', $ids))
    ->get();
// Output: amount nằm trong khoảng hai cột; id list được đưa vào SQL dưới dạng integer literal.
```

**Bản chất.** `whereValueBetween()` so một value với hai cột của từng row, khác `whereBetween()` so một cột với hai literal. `whereIntegerInRaw()` giảm binding count nhưng vẫn tạo SQL dài.

**Khi dùng.** Dùng khi cột biên nằm trên cùng row hoặc integer list đã được validate; với list lớn, cân nhắc join staging table/subquery và đo plan.


`whereValueBetween(value, [minColumn, maxColumn])`/`whereValueNotBetween` đảo hướng so sánh so với `whereBetween(column, [lower, upper])`; `whereBetweenColumns` so cột bên trái với hai cột trên cùng row. `BETWEEN` bao gồm hai biên; nếu cần biên mở, viết `>`/`<` tường minh. `NOT BETWEEN` với một ngưỡng null không tự thành true; tên cột phải cố định/allowlist.

> [!NOTE]
> Không dùng `*InRaw` với chuỗi chưa validate và không suy ra `NOT BETWEEN` xử lý `NULL` như “ngoài khoảng”; cả hai trường hợp cần assertion riêng trên driver mục tiêu.

#### `whereValueNotBetween()`

```php
$orders = Order::query()
    ->whereValueNotBetween($amount, ['min_amount', 'max_amount'])
    ->get();
// Output: amount nằm ngoài khoảng hai cột; NULL ở một biên có thể làm predicate thành UNKNOWN.
```

**Bản chất.** `whereValueNotBetween()` là phủ định của so sánh value với hai column trên cùng row, khác `whereNotBetween()` vốn so một column với hai literal. `NOT BETWEEN` vẫn chịu SQL three-valued logic.

**Khi dùng.** Dùng để tìm giá trị ngoài range lưu trên row; dùng `>`/`<` tường minh nếu cần kiểm soát biên mở hoặc xử lý NULL theo business rule.

> [!IMPORTANT]
> Assertion phải bao gồm value đúng biên, thấp hơn, cao hơn và row có min/max NULL. Nếu NULL phải được coi là “không giới hạn”, biểu đạt điều kiện đó riêng thay vì dựa vào `NOT BETWEEN`.

`whereIntegerInRaw`/`whereIntegerNotInRaw` giảm memory bindings cho danh sách integer lớn bằng cách đưa integer literals vào SQL thay vì tạo binding cho từng phần tử. Chỉ dùng với input đã được xác thực/chuyển thành integer; không truyền chuỗi tùy ý hoặc giá trị decimal. Nó không làm `IN` list miễn phí: SQL vẫn dài, parse tốn CPU, có giới hạn engine và có thể tạo query plan kém; với danh sách rất lớn, cân nhắc join bảng tạm/values table hoặc subquery.

> [!WARNING]
> Chỉ truyền integer đã validate/cast; không dùng API `*InRaw` để ghép chuỗi input tùy ý vào SQL.

#### `whereLike`: tìm chuỗi mà không tự viết raw SQL

```php
$users = User::query()
    ->whereLike('email', "%{$term}%")
    ->get(['id', 'email']);
// Output: pattern match theo grammar/driver; đây không phải full-text ranking.
```

**Bản chất.** `whereLike()` tạo pattern predicate và có thể nhận `caseSensitive`; collation/grammar của database vẫn quyết định chi tiết. Wildcard `%term%` thường không tận dụng B-tree index như prefix search.

**Khi dùng.** Dùng cho filter text đơn giản với column/sort đã allowlist; dùng full-text index hoặc Scout khi cần ranking, stemming và scale lớn.


`whereLike`/`orWhereLike` và biến thể `whereNotLike`/`orWhereNotLike` cho pattern match qua Query Builder; mặc định không phân biệt hoa thường, có thể yêu cầu `caseSensitive: true`. Case sensitivity vẫn phụ thuộc grammar/collation; Laravel docs hiện ghi tùy chọn này chưa hỗ trợ trên SQL Server. Đây là pattern matching, không phải full-text search: `%term%` thường không tận dụng B-tree index như prefix search, và không có ranking/tokenization. Với truy vấn tìm kiếm lớn, cân nhắc full-text index/Scout theo yêu cầu, đo query plan và kiểm soát wildcard từ input.

> [!NOTE]
> Escape hoặc kiểm soát wildcard từ input theo search contract; không dùng `whereLike()` như cơ chế chống SQL injection thay cho binding.

#### `whereNotLike()`

```php
$users = User::query()
    ->whereNotLike('email', '%@blocked.example')
    ->get(['id', 'email']);
// Output: loại các row match pattern; NULL vẫn chịu SQL three-valued logic và có thể không được trả về.
```

**Bản chất.** `whereNotLike()` phủ định pattern predicate của `whereLike()`. Nó không đồng nghĩa “column không có giá trị match” trong mọi trường hợp vì `NULL NOT LIKE pattern` là UNKNOWN trong SQL.

**Khi dùng.** Dùng cho exclusion filter có pattern cố định; nếu NULL phải được coi là không bị chặn, thêm `whereNull()`/predicate tương ứng một cách tường minh.

> [!IMPORTANT]
> Test riêng giá trị match, non-match và `NULL`. Nếu business muốn giữ row NULL, chỉ dùng `whereNotLike()` sẽ làm mất row đó khỏi kết quả.

## Scalar reads, aggregates và bulk lifecycle


#### `exists()`

```php
$hasActive = User::query()->where('active', true)->exists();
// Output: bool; thường phát sinh SELECT EXISTS thay vì hydrate model.
```

**Bản chất.** `exists()` dừng ở boolean existence check và thường dùng phép kiểm tra tối thiểu ở database; nó không hydrate model, không kiểm tra uniqueness và không giữ lock cho write kế tiếp.

**Khi dùng.** Dùng cho guard/authorization pre-check; không dùng để lấy dữ liệu cần render.

> [!NOTE]
> `exists()` chỉ là read check tại một thời điểm; insert/update ngay sau đó vẫn có race nếu không có constraint hoặc transaction.


#### `doesntExist()`

```php
$none = User::query()->where('active', true)->doesntExist();
// Output: true khi không có row thỏa predicate.
```

**Bản chất.** `doesntExist()` là phủ định của existence check trên snapshot hiện tại. Kết quả `true` không khóa khoảng trống và không biến điều kiện “chưa tồn tại” thành invariant chống race.

**Khi dùng.** Dùng làm negative guard; nếu ngay sau đó có insert/update cạnh tranh, dựa vào constraint/transaction thay vì boolean.

> [!NOTE]
> `doesntExist()` không khóa khoảng trống; concurrent insert có thể làm kết quả boolean stale trước write kế tiếp.


#### `value('column')`

```php
$email = User::query()->whereKey($id)->value('email');
// Output: string|null; chỉ lấy một scalar từ row đầu.
```

**Bản chất.** `value()` chọn một scalar từ hàng đầu tiên của projection. Nó không bảo đảm có đúng một hàng; nếu predicate match nhiều hàng thì thứ tự query quyết định giá trị trả về.

**Khi dùng.** Dùng khi chỉ cần một scalar cho decision; nếu cần nhiều field, select một projection thay vì lặp value.

> [!NOTE]
> `value()` lấy cột của row đầu; nếu nhiều row hợp lệ nhưng thứ tự không rõ, output không deterministic.


#### `pluck('column')`

```php
$ids = User::query()->where('active', true)->pluck('id');
// Output: Collection scalar; không hydrate User.
```

**Bản chất.** `pluck()` chỉ hydrate danh sách scalar/key-value thay vì model đầy đủ, nhưng vẫn materialize toàn bộ result vào Collection trước khi trả về.

**Khi dùng.** Dùng cho danh sách key/value nhỏ hoặc đã chunk; không giữ Collection khổng lồ trong memory.

> [!NOTE]
> `pluck()` không hydrate model nhưng vẫn materialize toàn bộ scalar result; chunk hoặc cursor nếu danh sách rất lớn.


#### `update([...])`

```php
$affected = User::query()->where('disabled', true)->update(['archived_at' => now()]);
// Output: số row bị ảnh hưởng; không phát updating/updated cho từng model.
```

**Bản chất.** Builder `update()` phát một SQL update trên các row match và trả affected-row count. Nó không đi qua dirty checking, accessor/mutator hay event lifecycle của từng model.

**Khi dùng.** Dùng khi predicate đã xác định và không cần hydrate từng model; kiểm tra ảnh hưởng của việc bỏ qua event.

> [!NOTE]
> Builder update bỏ qua model events và có thể bỏ qua cast/accessor; audit/domain side effect phải được xử lý riêng.


#### `delete()`

```php
$affected = User::query()->where('archived_at', '<', now()->subYear())->delete();
// Output: số row bị xóa; soft delete hay hard delete tùy model.
```

**Bản chất.** Builder `delete()` xóa theo predicate ở database và trả affected-row count. Với model dùng `SoftDeletes`, nó thường chuyển thành cập nhật `deleted_at`; nó không tương đương gọi `delete()` trên từng instance.

**Khi dùng.** Dùng cho bulk delete khi retention/policy đã xác định; soft-delete và hard-delete phải được phân biệt rõ.

> [!NOTE]
> Bulk delete có semantics khác soft delete/model delete; kiểm tra retention, event và khả năng khôi phục trước khi chạy.


#### `DB::scalar()`

```php
$count = DB::scalar('select count(*) from users where tenant_id = ?', [$tenantId]);
// Output: scalar count từ database; caller chịu trách nhiệm cast/semantics.
```

**Bản chất.** `DB::scalar()` trả về một giá trị đơn từ SQL trên connection hiện tại, không có Eloquent hydration, cast model hay global scope. Contract kiểu dữ liệu thuộc về câu SQL và caller.

**Khi dùng.** Dùng cho aggregate/raw scalar từ connection; cast và quyền truy cập phải được kiểm soát ở caller.


| `API` | Kết quả | Khi phù hợp / giới hạn |
| `---` | --- | --- |
| `exists()` / `doesntExist()` | `bool` | Chỉ cần biết có hàng; không hydrate Model |
| `value('column')` | scalar hoặc `null` | Đọc một cột của hàng đầu tiên; đặt điều kiện/thứ tự rõ nếu nhiều hàng |
| `pluck('column')` | Collection các giá trị | Chỉ lấy cột cần thiết; không trả Model đầy đủ |
| `count`, `sum`, `avg`, `min`, `max` | scalar aggregate | Tính trong database thay vì tải hết dữ liệu |
| `update([...])` trên Builder | số hàng bị ảnh hưởng | Bulk SQL; không chạy model events cho từng model |
| `delete()` trên Builder | số hàng bị ảnh hưởng | Bulk delete; xem soft delete/global scopes và không trông chờ observer từng model |
| `$model->save()` / `$model->delete()` | Model/bool tùy API | Đi qua lifecycle của instance và model events |

Các API bulk chỉ bảo đảm một statement SQL theo predicate; chúng không tự phát side effect của từng model. Khi invariant phụ thuộc đồng thời, dùng unique/foreign-key constraint hoặc transaction/lock thay vì ghép một pre-check boolean với write kế tiếp.

> [!NOTE]
> `DB::scalar()` trả scalar từ connection hiện tại; binding chỉ dành cho value, không ghép identifier từ input.

### Đọc scalar và nhiều result set ở tầng Connection

Khi truy vấn SQL đặc thù không cần hydrate Model/row object, `DB::scalar()` lấy cột đầu tiên của hàng đầu tiên; dùng binding cho dữ liệu đầu vào:


Nếu stored procedure trả nhiều result set, `DB::selectResultSets()` trả từng tập kết quả theo thứ tự driver cung cấp:


Đây là API cấp Connection, không áp Eloquent scopes/casts/events. Hỗ trợ nhiều result set phụ thuộc PDO driver và cách procedure được viết; kiểm tra production driver, quyền truy cập và xử lý result set rỗng. Không ghép input trực tiếp vào SQL string.

## Bulk write và xử lý nhiều hàng


#### `upsert($rows, $uniqueBy, $update)`

```php
DB::table('prices')->upsert($rows, ['product_id', 'currency'], ['amount_minor']);
// Output: database tự xử lý conflict theo unique key; không có model event.
```

**Bản chất.** Retry có thể chạy closure nhiều lần. Giữ side effects ngoài transaction hoặc đưa qua outbox/idempotent consumer.

**Khi dùng.** Dùng cho batch rows đã chuẩn hóa với uniqueBy rõ; kiểm tra khác biệt driver trước khi coi affected count là số model đã thay đổi.

> [!NOTE]
> `uniqueBy` không tự tạo index và conflict semantics khác giữa driver; kiểm tra schema trước khi coi operation là idempotent.


#### `decrement()`

```php
$affected = Product::query()->whereKey($id)->decrement('stock', $quantity);
// Output: số row cập nhật; biểu thức cộng/trừ chạy trong SQL.
```

**Bản chất.** `decrement()` tạo phép trừ atomic ở SQL; nó không tự đảm bảo giá trị không âm và instance đã load không tự phản ánh database mới.

**Khi dùng.** Dùng cho counter atomic ở SQL; thêm điều kiện giới hạn nếu nghiệp vụ không cho phép tồn kho âm.

> [!NOTE]
> `decrement()` không tự chặn số âm; thêm predicate `where` hoặc constraint nếu counter có lower bound.


#### `save()`

```php
$order->status = 'paid';
$saved = $order->save();
// Output: bool; model events/casts chạy theo lifecycle instance.
```

**Bản chất.** `save()` persist một model instance qua dirty checking, casts và model events; transaction nhiều model vẫn phải do caller mở.

**Khi dùng.** Dùng cho thay đổi một model đã hydrate khi cần casts/events/dirty tracking; bulk update không có cùng lifecycle.

> [!NOTE]
> `save()` chỉ commit instance hiện tại. Nếu use case đổi order và inventory cùng lúc, test lỗi giữa hai lần save phải chứng minh caller đã bọc transaction hoặc chấp nhận partial state.


#### `Model::query()->increment()`

```php
$affected = Product::query()->whereKey($id)->increment('reserved', $quantity);
// Output: số row cập nhật; không hydrate từng Product.
```

**Bản chất.** Builder `increment()` cập nhật trực tiếp các row match bằng SQL; không hydrate và không chạy event từng model.

**Khi dùng.** Dùng cho counter nhiều row hoặc điều kiện query; nếu cần event/cast từng model phải dùng instance path.

> [!NOTE]
> Builder increment không hydrate từng model và không chạy observer; không dùng nếu audit phụ thuộc model event.


#### `chunkById($size, $callback)`

```php
User::query()->where('active', true)->chunkById(500, function ($users): void {
    foreach ($users as $user) $user->updateQuietly(['processed_at' => now()]);
});
// Output: callback nhận từng batch theo key; không phải một snapshot transaction.
```

**Bản chất.** `chunkById()` tạo nhiều query theo key và đưa từng batch vào callback; batch sau không phải snapshot của batch trước.

**Khi dùng.** Dùng cho batch mutation theo primary/key ổn định; không update chính cursor column nếu muốn tránh bỏ sót.

> [!NOTE]
> Callback có thể retry và dataset có thể thay đổi giữa batch; không coi `chunkById()` là snapshot.


#### `lazyById($size)`

```php
User::query()->where('active', true)->lazyById(500)->each($process);
// Output: LazyCollection yield theo key; batch query mở dần khi iterate.
```

**Bản chất.** `lazyById()` bọc keyset batching trong `LazyCollection`; query tiếp theo chỉ chạy khi consumer iterate tới batch mới.

**Khi dùng.** Dùng cho lazy scan có thể kéo dài; consumer phải xử lý duplicate/retry vì đây không phải snapshot.

> [!NOTE]
> Keyset scan tránh offset drift nhưng vẫn có insert/update cạnh tranh; giữ key ổn định và xử lý retry/duplicate.


#### `lockForUpdate()`

```php
DB::transaction(function () use ($id): void {
    $row = Product::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    $row->decrement('stock');
});
// Output: transaction serialize cạnh tranh trên row tùy isolation/driver.
```

**Bản chất.** `lockForUpdate()` yêu cầu database khóa row được đọc cho tới commit/rollback; ngoài transaction lock không tạo bảo vệ lâu dài.

**Khi dùng.** Dùng trong read-modify-write cần serialize; giữ transaction ngắn để không giữ lock qua external I/O.

> [!NOTE]
> Lock phải nằm trong transaction và cần index đúng; nếu fetch quá rộng có thể khóa nhiều row hơn dự kiến.


#### `sharedLock()`

```php
$row = DB::transaction(fn () => Product::query()->whereKey($id)->sharedLock()->first());
// Output: row đọc với shared lock theo database; phải nằm trong transaction để có ý nghĩa.
```

**Bản chất.** `sharedLock()` yêu cầu shared/read lock theo grammar/driver; nó bảo vệ lần đọc trong transaction chứ không biến row thành immutable.

**Khi dùng.** Dùng cho read-then-decide trong transaction khi driver hỗ trợ shared lock. Concurrent writer vẫn có thể block/fail theo isolation; shared lock không thay policy, unique constraint hay immutable snapshot.


| API | Loại | Dùng khi | Cảnh báo |
| --- | --- | --- | --- |
| `upsert($rows, $uniqueBy, $update)` | Eloquent/Query Builder bulk write | Đồng bộ nhiều hàng trong ít statement | Database unique indexes/driver quyết định conflict semantics; không chạy lifecycle từng model |
| `$model->increment()` / `decrement()` | Eloquent Model instance đã tồn tại | Cộng/trừ atomic; cập nhật state instance và phát `updating`/`updated` | Không tương đương `save()` đầy đủ; kiểm tra event/cast và invariant |
| `Model::query()->increment()` / `decrement()` | Eloquent Builder bulk SQL | Cộng/trừ hàng theo điều kiện | Không phát event cho từng model; có thể cập nhật `updated_at` |
| `chunkById($size, $callback)` | Builder iteration | Duyệt rồi cập nhật theo key | Thêm điều kiện key; nhóm các điều kiện `OR`; không tạo snapshot |
| `lazyById($size)` | Builder → LazyCollection | Stream theo key, giảm memory | Tương tự chunk-by-id; dữ liệu thay đổi trong lúc quét có ảnh hưởng |
| `lockForUpdate()` | Query Builder/Eloquent Builder | Khóa row trong transaction khi cần serialize cạnh tranh | SQL/hiệu lực tùy driver, index và isolation; không dùng như lock toàn cục |
| `sharedLock()` | Query Builder/Eloquent Builder | Đọc với shared lock theo driver | Khác biệt driver; không thay validation/constraint |


Retry có thể chạy closure nhiều lần. Giữ side effects ngoài transaction hoặc đưa qua outbox/idempotent consumer. Xem [database concurrency lab](../../examples/database-concurrency/README.md).

Đừng nhầm hai dạng `increment`: gọi trên instance đã hydrate phát `updating` và `updated`, còn gọi trên Builder thực thi bulk update và bỏ qua model events. Nếu observer là nơi ghi audit hoặc đồng bộ domain state, chọn instance operation hoặc phát một sự kiện nghiệp vụ rõ ràng; không dựa vào observer cho bulk SQL.

> [!NOTE]
> Shared lock không ngăn mọi writer ở mọi isolation level; dùng unique/conditional update cho invariant ghi.

## Chọn nhanh


#### `first()`

```php
$user = User::query()->where('active', true)->orderBy('id')->first();
// Output: user active có id nhỏ nhất hoặc null; orderBy làm “first” deterministic.
```

**Bản chất.** `first()` lấy row đầu theo query hiện tại và trả `null` nếu không có. Không có order thì database không bảo đảm row nào là đầu.

**Khi dùng.** Dùng khi nhiều row là hợp lệ và chỉ cần một đại diện; không dùng để che invariant “phải duy nhất”.

> [!NOTE]
> Nếu thứ tự ảnh hưởng nghiệp vụ, luôn khai báo order ổn định, tốt nhất có tie-breaker unique.

## Ví dụ trọng tâm

Ví dụ này minh họa quyết định ghi theo cardinality: `createOrFirst` xử lý cạnh tranh trên unique key, còn `upsert` phù hợp khi cần ghi nhiều dòng và chấp nhận bulk lifecycle.

```php
$product = Product::query()->createOrFirst(
    ['sku' => $sku],
    ['name' => $name, 'price' => $price],
);

Product::query()->upsert(
    $priceRows,
    uniqueBy: ['sku'],
    update: ['price', 'updated_at'],
);
// Output: createOrFirst trả một Product duy nhất; upsert ghi theo batch nhưng không phát event cho từng model.
```


## So sánh API gần nghĩa

| `API` | Khi dùng | Khác biệt cần nhớ |
| `---` | --- | --- |
| `firstOrCreate()` | Một row theo business key, cần trả model và chạy lifecycle | Read-then-create; vẫn cần unique index và conflict policy |
| `createOrFirst()` | Cạnh tranh insert trên unique key, muốn fallback đọc row thắng | Create-first; chỉ bắt conflict phù hợp, không nuốt lỗi index/connection khác |
| `upsert()` | Ghi nhiều row theo unique key | Bulk SQL; không chạy per-model events/casts như `save()` |

## Lưu ý khi sử dụng

> [!WARNING]
> Dùng `firstOrCreate()` khi read-before-create là chấp nhận được; dùng `createOrFirst()` khi unique conflict là đường cạnh tranh dự kiến; dùng `upsert()` khi caller tự chịu trách nhiệm audit, cache và search projection vì bulk path không chạy lifecycle từng model.

## Tham khảo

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

- [Tài liệu Laravel 13 — database](https://laravel.com/docs/13.x/database)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
