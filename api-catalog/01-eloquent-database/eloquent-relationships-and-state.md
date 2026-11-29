# Eloquent: quan hệ, pivot và trạng thái model

> Tham chiếu Laravel 13.x, đối chiếu ngày 29-11-2026. `13.x` là nhánh tài liệu rolling; kiểm tra lại đúng phiên bản trong `composer.lock`. Ví dụ minh họa, chưa chạy trên runtime của repo.

## 1. Relation method và dynamic property

```php
$query = $user->posts(); // HasMany: relation/builder, chưa truy vấn kết quả
$posts = $user->posts;   // Collection: truy vấn nếu relation chưa loaded

$published = $user->posts()->where('status', 'published')->latest()->get();
```

Relation method giữ khả năng thêm điều kiện và aggregate. Dynamic property thuận tiện để đọc dữ liệu đã tải, nhưng có thể phát sinh query ẩn. Trong vòng lặp, property có thể gây N+1; dùng eager loading và kiểm tra bằng strictness/lazy-loading guard.

Khi chain `orWhere` lên relation, nhóm các nhánh OR vào closure. Nếu không, OR có thể thoát khỏi foreign-key constraint của relation và trả record thuộc parent khác:

```php
$user->posts()
    ->where(fn ($query) => $query
        ->where('active', true)
        ->orWhere('votes', '>=', 100))
    ->get();
```

Predicate trên cột con vẫn cần tenant/authorization condition phù hợp; relation constraint chỉ giới hạn khóa liên kết, không tự áp mọi policy nghiệp vụ.

## 2. Truy vấn tồn tại quan hệ và eager load cùng điều kiện

```php
$posts = Post::query()
    ->withWhereHas('comments', fn ($query) => $query->where('approved', true))
    ->withCount(['comments as approved_comments_count' => fn ($query) => $query->where('approved', true)])
    ->withExists(['comments as has_approved_comments' => fn ($query) => $query->where('approved', true)])
    ->get();
```

Ở ví dụ này count/exists đều cùng predicate `approved`; nếu dùng `withCount('comments')` trần thì count sẽ bao gồm cả comments chưa duyệt, dù eager-loaded relation bị giới hạn.

- `whereHas` lọc model cha theo predicate của relation; không tự tải relation.
- `with` tải relation; không lọc model cha.
- `withWhereHas` áp dụng cùng điều kiện cho cả lọc và eager load, giúp tránh khác biệt giữa “cha được chọn” và “con được trả về”.
- `withCount`, `withExists`, `withSum`, `withAvg`, `withMin`, `withMax` tạo attribute aggregate; chúng không materialize toàn bộ relation.
- Đặt alias cho aggregate nếu cần tên khác; nếu gọi `select`, đặt `withCount` sau `select` để không làm mất select list.

Khi cần điều kiện absence, `whereDoesntHave` biểu đạt anti-existence. Với morph relation, `whereHasMorph`/`whereDoesntHaveMorph` nhận một hoặc nhiều loại cụ thể; wildcard `*` có thể cần truy vấn bổ sung để khám phá các loại.

### `whereBelongsTo`, `whereAttachedTo` và relation inference

```php
$posts = Post::query()->whereBelongsTo($author, 'author')->get();
$users = User::query()->whereAttachedTo($role, 'roles')->get();
```

Các helper làm query theo relation rõ ràng hơn `whereIn(foreign_key, ...)`, nhất là khi relation dùng key/naming convention khác. Truyền tên relation tường minh nếu model có nhiều relation cùng loại hoặc tên không suy ra đúng; query vẫn không authorize resource.

### `chaperone()` tránh N+1 ngược

`with('comments')` tải children nhưng không mặc định hydrate parent vào từng child. Nếu trong vòng lặp gọi `$comment->post`, có thể phát sinh query ngược cho mỗi comment. `chaperone()` giữ parent instance trên children:

```php
public function comments(): HasMany
{
    return $this->hasMany(Comment::class)->chaperone();
}

$posts = Post::with('comments')->get();
```

Dùng cho traversal child→parent trong graph vừa eager-load; không thay cho giới hạn kích thước graph/chọn cột. Kiểm tra custom relation behavior và query count trong test.

### Automatic eager loading: tiện lợi nhưng phải giữ query shape trong tầm kiểm soát

Laravel 13 có thể tự eager load relation được truy cập trên các model collection:

```php
$users = User::where('active', true)
    ->get()
    ->withRelationshipAutoloading();

foreach ($users as $user) {
    echo $user->posts->count();
}
```

Hoặc bật `Model::automaticallyEagerLoadRelationships()` trong provider để áp dụng rộng hơn. Khi truy cập một relation trên một model trong collection, framework có thể tải relation cho cả nhóm model, giảm N+1 mà không khai báo `with()` tại query.

Đây là fallback hữu ích cho view/graph traversal nhưng query phát sinh trở nên ít hiển thị tại call site; collection lớn hoặc serializer chạm nhiều relations có thể tăng số row và memory đáng kể. Với endpoint có latency/payload contract rõ, ưu tiên `with()`/`withCount()`/Resource `whenLoaded()` để query graph tường minh. Dùng `withRelationshipAutoloading()` theo collection nếu chỉ cần opt-in cục bộ; theo dõi SQL/query count và không xem nó là thay thế cho kiểm tra N+1.

## 3. Eager loading có điều kiện và morph

Nếu model khai báo `$with` để luôn eager load, query cụ thể có thể bỏ một relation bằng `without()` hoặc thay toàn bộ danh sách mặc định bằng `withOnly()`. Đây là cách hữu ích cho export/list endpoint cần query shape rõ:

```php
$books = Book::query()->without('author')->get(); // giữ các eager load mặc định khác
$books = Book::query()->withOnly('genre')->get(); // chỉ eager load genre
```

`withOnly()` không phải thêm một relation vào `$with`; nó thay danh sách eager load mặc định cho query đó. Dù bỏ nạp relation giúp giảm query và memory, code serialize/view phía sau không nên vô tình truy cập lại dynamic property rồi gây lazy load/N+1.

```php
$posts = Post::with([
    'author:id,name',
    'comments' => fn ($query) => $query->where('approved', true)->latest(),
])->get();

$activities->loadMorph('subject', [
    Post::class => ['author'],
    Video::class => ['channel'],
]);
```

Khi giới hạn cột relation, vẫn phải chọn khóa cần cho việc ghép model (primary/foreign keys phù hợp). `load()` tải lại relation theo yêu cầu; `loadMissing()` chỉ tải khi chưa có trong trạng thái loaded. Với `morphTo`, `loadMorph` cho phép khai báo nested relations theo từng concrete type.

Đừng nhầm relation đã loaded với relation có đầy đủ dữ liệu: constrained eager load có thể chỉ chứa một phần các hàng. Tên relation vẫn được đánh dấu loaded; logic tiếp theo không nên suy ra đó là toàn bộ tập dữ liệu.

## 4. `belongsToMany` và pivot lifecycle

```php
// Trong User:
public function roles(): BelongsToMany
{
    return $this->belongsToMany(Role::class)->withPivot('approved')->withTimestamps();
}

// Bảng role_user có role_id, user_id, approved, created_at, updated_at.
$user->roles()->attach($roleId, ['approved' => true]);
$changes = $user->roles()->syncWithoutDetaching([$roleId => ['approved' => true]]);
$user->roles()->updateExistingPivot($roleId, ['approved' => false]);
$user->roles()->detach($roleId);
```

Trong Laravel 13, nếu chỉ muốn một thao tác pivot commit/rollback độc lập có thể dùng `$user->roles()->syncOrFail($roleIds)`. Nếu cùng transaction còn cập nhật membership/audit rows, dùng transaction ngoài cho toàn use case.

| API | Ý nghĩa | Cảnh báo |
| --- | --- | --- |
| `attach` | Thêm pivot row | Có thể tạo duplicate nếu schema không có unique constraint |
| `detach` | Xóa pivot row theo related key (hoặc toàn bộ nếu bỏ tham số) | Đây là destructive write |
| `sync` | Đồng bộ tập liên kết; mặc định gỡ các ID không có trong input | Input thường phải là toàn bộ trạng thái mong muốn |
| `syncWithoutDetaching` | Thêm/cập nhật các liên kết gửi lên, không gỡ các liên kết khác | Không phải cơ chế idempotency thay cho unique index |
| `toggle` | Đổi trạng thái gắn/bỏ | Retry cùng payload có thể đảo ngược kết quả |
| `updateExistingPivot` | Cập nhật attributes của pivot row | Không thêm row nếu liên kết chưa tồn tại |
| `attachOrFail`, `detachOrFail`, `syncOrFail`, `syncWithoutDetachingOrFail`, `toggleOrFail` | Phiên bản transaction của thao tác pivot | API Laravel 13; kiểm tra exception và behavior đúng connection/driver |

Pivot metadata phải khai báo bằng `withPivot`; timestamps cần `withTimestamps`. Có thể đặt tên accessor khác `pivot` bằng `as`. Nếu pivot có hành vi nghiệp vụ đáng kể (state transitions, authorization, events), cân nhắc custom Pivot model hoặc model thực thể riêng thay vì xem pivot là bảng phụ vô danh.

`sync` thường trả cấu trúc ID được attached/detached/updated để caller quan sát thay đổi. Laravel 13 có các biến thể `OrFail` bao thao tác pivot trong transaction và rollback khi exception; nếu cần atomic cùng các ghi khác, bao toàn use case trong `DB::transaction`. Unique index trên cặp foreign keys vẫn là hàng rào chống cạnh tranh.

### One-of-many: `latestOfMany`, `oldestOfMany`, `ofMany`

```php
public function currentPrice(): HasOne
{
    return $this->hasOne(Price::class)->ofMany(
        ['published_at' => 'max', 'id' => 'max'],
        fn ($query) => $query->where('published_at', '<=', now()),
    );
}
```

One-of-many biểu diễn child được chọn theo aggregate/tie-breaker và predicate (ví dụ giá mới nhất đã hiệu lực). Thêm tie-breaker unique để kết quả xác định khi timestamp trùng. Tạo index theo query plan. Có giới hạn engine/type; PostgreSQL không hỗ trợ `MAX` trên UUID cho one-of-many, nên chọn khóa sortable khác hoặc query design khác.

## 5. `fresh()` và `refresh()`

```php
$freshCopy = $order->fresh(['items']); // Model mới hoặc null nếu row đã mất
$sameObject = $order->refresh();      // nạp lại object hiện tại, trả $this
$lockedObject = $order->refreshForUpdate(); // Laravel 13: reload với update lock
```

`fresh()` không mutate instance ban đầu và eager load relation theo danh sách truyền vào. `refresh()` thay attribute của chính instance từ database và làm mới các relation đã load. `refreshForUpdate()` nạp lại với update lock (gọi trong transaction phù hợp). Chúng không tự khắc phục stale object giữa refresh và lần ghi kế tiếp; concurrency cần optimistic versioning, khóa hoặc constraint tùy invariant.

## 6. Dirty tracking: attribute đã đổi hay đã lưu

```php
$order->status = 'paid';
$dirtyBeforeSave = $order->isDirty('status');
$order->save();

$changedByLastSave = $order->wasChanged('status');
$previous = $order->getOriginal('status');
$current = $order->getAttribute('status');
```

- `isDirty` / `isClean`: so sánh memory state hiện tại với original state của model.
- `getDirty`: map attribute đang khác original.
- `wasChanged` / `getChanges`: kết quả thay đổi của lần save gần nhất; không phải audit log lâu dài.
- `getOriginal`: giá trị original theo snapshot model hiện tại; sau save snapshot có thể đã đồng bộ.
- `getPrevious`: giá trị trước lần save gần nhất; tiện tạo diff/audit payload ngay trong lifecycle, nhưng không thay audit table lâu dài.
- `discardChanges()`: bỏ các thay đổi chưa lưu và phục hồi attributes theo original snapshot. Không dùng để khôi phục sau khi DB commit hay như rollback database.

Dirty tracking không phải optimistic locking. Hai request cùng sửa một hàng vẫn có thể ghi đè nhau nếu không có version column/conditional update/lock.

## 7. `replicate()` và clone bản ghi

```php
$copy = $product->replicate(['sku', 'created_at']);
$copy->name = $product->name.' (bản sao)';
$copy->save();
```

`replicate()` tạo model mới chưa lưu, sao chép attributes được phép và bỏ các khóa/timestamps mặc định theo semantics của framework; có thể truyền danh sách cần loại trừ. Đây không phải deep clone graph: relations không tự nhân bản. Kiểm tra unique fields, tenant ownership, casts/derived state và authorization trước khi lưu bản sao.

## 8. Lưu graph quan hệ: `push()` và transaction boundary

`save()` lưu một model; `push()` đi qua các relation đã nạp trên model graph và lưu chúng đệ quy:

```php
$post->title = 'Bản cập nhật';
$post->comments->each(fn (Comment $comment) => $comment->markAsReviewed());

DB::transaction(fn () => $post->push());
```

`push()` tiện khi đã có graph nhỏ trong memory, nhưng không thay cho `createMany`, bulk update hay thiết kế aggregate rõ ràng. Nó không tự biến việc lưu graph thành một transaction cho toàn use case; bọc `DB::transaction()` nếu yêu cầu all-or-nothing. Chỉ những relation đang nằm trên graph mới được lưu; eager-loading nhầm graph lớn cũng làm tăng query và memory.

`pushQuietly()` lưu graph trong khi tắt model events theo semantics của API; chỉ dùng khi caller chủ động thay thế observer side effects. Không nhầm “quiet” với “atomic”.

## 9. Ghi yên lặng và event semantics

`saveQuietly`, `updateQuietly`, `deleteQuietly` và `Model::withoutEvents(...)` hữu ích cho migration/repair có chủ đích. `forceDeleteQuietly` thuộc SoftDeletes. Chúng bỏ qua model events trong phạm vi tương ứng; do đó observers không đồng bộ search index, audit, cache hay dispatch job. Dùng chỉ khi caller thay thế rõ ràng các side effects bị bỏ qua.

`touchQuietly()` cập nhật timestamp mà không phát event. `Model::withoutTouchingOn([User::class], $callback)` tạm ngừng việc touch các model cha được chỉ định trong callback; hữu ích khi import nhiều child nhưng không muốn tạo timestamp churn trên parent. Cần cân nhắc cache invalidation hoặc logic dựa vào `updated_at` trước khi tắt touch.

Builder bulk update/delete khác với lặp `save()` từng model: callback/event từng model không được phát theo cùng lifecycle. Nếu domain cần side effect cho từng entity, cân nhắc xử lý theo batch có giới hạn hoặc transactional outbox thay vì giả định bulk write tự gọi observer.

## 10. Bảng chọn nhanh

| Nhu cầu | API | Giới hạn chính |
| --- | --- | --- |
| Lọc cha theo con và trả đúng các con đó | `withWhereHas` | Cùng predicate; không thay authorization |
| Chỉ biết có con hay không | `withExists` / `whereHas` | Boolean/exists, không trả relation rows |
| Tổng hợp dữ liệu con | `withCount` / `withSum`... | Aggregate theo SQL; alias/select ordering cần chú ý |
| Thêm quan hệ pivot không gỡ quan hệ khác | `syncWithoutDetaching` | Schema vẫn cần unique key |
| Đặt toàn bộ tập liên kết về trạng thái mới | `sync` | Có thể detach các liên kết bị thiếu |
| Làm mới instance hoặc tạo snapshot mới | `refresh` / `fresh` | Không tự ngăn stale write |
| Kiểm tra attribute vừa đổi | `isDirty` / `wasChanged` | Không phải history hay concurrency control |
| Clone attributes model | `replicate` | Không deep-copy relations |

### `toQuery()` trên Eloquent Collection

Khi đã có một tập model và muốn áp dụng cùng một bulk write cho chính các ID đó, Eloquent Collection cung cấp `toQuery()`:

```php
$orders = Order::query()->whereIn('id', $orderIds)->get();

$affected = $orders->toQuery()->update([
    'reviewed_at' => now(),
]);
```

`toQuery()` tạo builder bị giới hạn bởi primary keys của collection. `update()` vẫn là bulk SQL: model instances đang nằm trong collection không tự được refresh; casts/mutators và per-model events không chạy như gọi `save()` từng model. Với update đồng thời, vẫn cần predicate/invariant phù hợp.

## Nguồn chính thức

- [Laravel 13 Eloquent relationships](https://laravel.com/docs/13.x/eloquent-relationships)
- [Laravel 13 Eloquent](https://laravel.com/docs/13.x/eloquent)
- [API `BelongsToMany`](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/Relations/BelongsToMany.html)
- [API Eloquent Model: dirty state và save helpers](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/Model.html)
