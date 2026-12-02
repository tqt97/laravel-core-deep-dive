# Eloquent: quan hệ, pivot và trạng thái model

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải phân biệt relation method, dynamic property, hydrated Collection và bulk query trước khi suy luận query count, event hoặc authorization.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Relation method và dynamic property](#relation-method-va-dynamic-property)
- [Truy vấn tồn tại quan hệ và eager load cùng điều kiện](#truy-van-ton-tai-quan-he-va-eager-load-cung-dieu-kien)
- [Eager loading có điều kiện và morph](#eager-loading-co-dieu-kien-va-morph)
- [`belongsToMany` và pivot lifecycle](#belongstomany-va-pivot-lifecycle)
- [`fresh()` và `refresh()`](#fresh-va-refresh)
- [Dirty tracking: attribute đã đổi hay đã lưu](#dirty-tracking-attribute-da-doi-hay-da-luu)
- [`replicate()` và clone bản ghi](#replicate-va-clone-ban-ghi)
- [Lưu graph quan hệ: `push()` và transaction boundary](#luu-graph-quan-he-push-va-transaction-boundary)
- [Ghi yên lặng và event semantics](#ghi-yen-lang-va-event-semantics)
- [Bảng chọn nhanh](#bang-chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Vai trò | Rủi ro cần kiểm soát |
| --- | --- | --- |
| without, withOnly | Điều chỉnh with mặc định cho một query | Không nhầm bỏ eager load với authorization hoặc xóa relation khỏi model |
| fresh, refresh | Nạp lại state từ database | fresh trả instance mới; refresh mutate instance hiện tại và không tự tạo row lock |
| replicate | Tạo model chưa lưu từ attributes hiện tại | Loại bỏ identity/unique fields trước khi save bản sao |
| push, save, toQuery | Persistence của model graph hoặc bulk từ collection | Relation chưa loaded không tự được lưu; bulk write có event semantics khác |
| whereBelongsTo, whereAttachedTo | Lọc Builder theo relation hoặc pivot | Custom key/relation inference cần kiểm tra; không tự authorize |
| chaperone, automatic eager loading | Giảm N+1 khi traversal graph | Query shape có thể ẩn khỏi call site; phải đo query count và memory |
| latestOfMany, oldestOfMany, ofMany | Chọn một child đại diện từ one-of-many relation | Aggregate/tie-breaker/index phải deterministic |
| saveQuietly, updateQuietly, deleteQuietly, pushQuietly | Bỏ model events cho một thao tác hoặc graph | Chỉ dùng ở repair/import có audit; không dùng để che side effect |
| touchQuietly, withoutTouchingOn | Kiểm soát timestamp propagation | Cache/index phụ thuộc updated_at có thể không được invalidation |
| Model::withoutEvents | Tắt event trong callback | Scope tắt event phải ngắn và không bao quanh request flow lớn |
## Relation method và dynamic property

```php
$query = $user->posts(); // HasMany: relation/builder, chưa truy vấn kết quả
$posts = $user->posts;   // Collection: truy vấn nếu relation chưa loaded

$published = $user->posts()->where('status', 'published')->latest()->get();
// Output: relation method trả Builder; dynamic property trả Collection và có thể query ẩn khi relation chưa loaded.
```

Relation method giữ khả năng thêm điều kiện và aggregate. Dynamic property thuận tiện để đọc dữ liệu đã tải, nhưng có thể phát sinh query ẩn. Trong vòng lặp, property có thể gây N+1; dùng eager loading và kiểm tra bằng strictness/lazy-loading guard.

Khi chain `orWhere` lên relation, nhóm các nhánh OR vào closure. Nếu không, OR có thể thoát khỏi foreign-key constraint của relation và trả record thuộc parent khác:

```php
$user->posts()
    ->where(fn ($query) => $query
        ->where('active', true)
        ->orWhere('votes', '>=', 100))
    ->get();
// Output: foreign-key constraint của relation vẫn được giữ ngoài nhóm OR.
```

Predicate trên cột con vẫn cần tenant/authorization condition phù hợp; relation constraint chỉ giới hạn khóa liên kết, không tự áp mọi policy nghiệp vụ.

## Truy vấn tồn tại quan hệ và eager load cùng điều kiện

```php
$posts = Post::query()
    ->withWhereHas('comments', fn ($query) => $query->where('approved', true))
    ->withCount(['comments as approved_comments_count' => fn ($query) => $query->where('approved', true)])
    ->withExists(['comments as has_approved_comments' => fn ($query) => $query->where('approved', true)])
    ->get();
// Output: chỉ posts có comment approved được chọn; eager relation, count và exists dùng cùng predicate.
```

Ở ví dụ này count/exists đều cùng predicate `approved`; nếu dùng `withCount('comments')` trần thì count sẽ bao gồm cả comments chưa duyệt, dù eager-loaded relation bị giới hạn.

- `whereHas` lọc model cha theo predicate của relation; không tự tải relation.
- `with` tải relation; không lọc model cha.
- `withWhereHas` áp dụng cùng điều kiện cho cả lọc và eager load, giúp tránh khác biệt giữa “cha được chọn” và “con được trả về”.
- `withCount`, `withExists`, `withSum`, `withAvg`, `withMin`, `withMax` tạo attribute aggregate; chúng không materialize toàn bộ relation.
- Đặt alias cho aggregate nếu cần tên khác; nếu gọi `select`, đặt `withCount` sau `select` để không làm mất select list.

Khi cần điều kiện absence, `whereDoesntHave` biểu đạt anti-existence. Với morph relation, `whereHasMorph`/`whereDoesntHaveMorph` nhận một hoặc nhiều loại cụ thể; wildcard `*` có thể cần truy vấn bổ sung để khám phá các loại.

#### `whereHas()`

```php
$posts = Post::query()
    ->whereHas('comments', fn ($query) => $query->where('approved', true))
    ->get();
// Output: chỉ Post có ít nhất một comment approved; comments chưa được eager load.
```

**Bản chất.** `whereHas()` thêm existence predicate trên relation để lọc model cha. Nó không đưa child rows vào object graph và không ngăn consumer lazy load relation sau đó.

**Khi dùng.** Dùng khi chỉ cần lọc parent theo điều kiện child; ghép `with()` hoặc chọn `withWhereHas()` nếu response cũng cần đúng tập child đã lọc.

> [!NOTE]
> Test phải phân biệt “parent được chọn” với “relation đã loaded”. `whereHas()` thành công không chứng minh `$post->comments` sẽ không tạo query mới.

#### `with()`

```php
$posts = Post::query()
    ->with('comments')
    ->get();
// Output: comments được eager load theo batch; parent không bị lọc vì thiếu comment.
```

**Bản chất.** `with()` khai báo relation graph ở Builder và hydrate child sau query parent. Nó giảm N+1 nhưng không thêm existence filter cho parent.

**Khi dùng.** Dùng khi biết trước graph response cần; dùng `withWhereHas()` nếu điều kiện child phải đồng thời quyết định parent và dữ liệu child trả về.

> [!WARNING]
> Eager loading relation không phải authorization. Thêm tenant/policy predicate và giới hạn columns; graph quá rộng có thể làm tăng row và memory ngoài dự kiến.

#### `withWhereHas()`

```php
$posts = Post::query()
    ->withWhereHas('comments', fn ($query) => $query->where('approved', true))
    ->get();
// Output: chỉ Post có comment approved và relation comments cũng chỉ chứa comment approved.
```

**Bản chất.** `withWhereHas()` dùng cùng closure cho existence filter và eager-load constraint, giảm nguy cơ parent được lọc theo một predicate nhưng response trả child theo predicate khác.

**Khi dùng.** Dùng cho endpoint cần cả điều kiện chọn parent và tập child nhất quán; dùng `whereHas()` riêng nếu không cần load child.

> [!IMPORTANT]
> Nếu count/exists dùng closure khác, payload vẫn có thể lệch với relation. Giữ predicate dùng chung hoặc assertion riêng cho relation, count và exists.

#### `loadMissing()`

```php
$post = Post::query()->firstOrFail();
$post->loadMissing('comments');
// Output: comments chỉ được query nếu relation chưa loaded; model hiện tại được mutate.
```

**Bản chất.** `loadMissing()` eager load bổ sung trên model/collection đã tồn tại nhưng bỏ qua relation đã loaded. Nó là runtime query boundary, không phải preload guarantee của query ban đầu.

**Khi dùng.** Dùng ở serializer/service dùng chung khi không kiểm soát nguồn model; dùng `with()` ở query boundary nếu cần query count và graph deterministic.

> [!NOTE]
> Gọi `loadMissing()` trong vòng lặp từng model vẫn có thể tạo N+1. Test trên cả một model và một collection để kiểm tra số query thực tế.

#### `whereDoesntHave()`

```php
$posts = Post::query()
    ->whereDoesntHave('comments', fn ($query) => $query->where('approved', true))
    ->get();
// Output: chỉ Post không có comment approved; đây là anti-existence query, không phải relation đã loaded.
```

**Bản chất.** `whereDoesntHave()` phủ định existence predicate của relation để lọc parent. `NULL`/soft delete/scope trên relation vẫn ảnh hưởng tập child được xét.

**Khi dùng.** Dùng cho trạng thái “chưa có child thỏa điều kiện”; dùng unique constraint hoặc lock nếu kết quả được dùng để quyết định tạo child cạnh tranh.

> [!WARNING]
> Hai request cùng thấy “doesntHave” có thể cùng insert child. Anti-existence check không thay thế unique index hoặc transaction/lock phù hợp.

#### `whereHasMorph()` và `whereDoesntHaveMorph()`

```php
$activities = Activity::query()
    ->whereHasMorph('subject', [Post::class, Video::class], fn ($query) =>
        $query->where('published', true)
    )
    ->get();
// Output: chỉ subject thuộc các morph type allowlist và match predicate.
```

**Bản chất.** Các method morph giới hạn existence query theo một hoặc nhiều concrete morph type. Wildcard `*` có thể cần discovery query thêm type; mỗi type có thể có column/scope khác nhau.

**Khi dùng.** Dùng khi type đến từ allowlist domain; dùng type cụ thể nếu authorization hoặc query plan khác nhau theo từng morph model.

> [!IMPORTANT]
> Không nhận morph type tùy ý từ request. Test type không hỗ trợ, wildcard và tenant predicate ở từng concrete table; morph filter không tự authorize subject.

#### `whereBelongsTo`

```php
$posts = Post::query()->whereBelongsTo($author, 'author')->get();
// Output: chỉ trả Post có foreign key trỏ tới $author; relation chưa được eager load.
```

**Bản chất.** `whereBelongsTo()` suy ra foreign key từ một quan hệ `belongsTo` và thêm predicate vào Builder. Nó không load relation và không kiểm tra policy.

**Khi dùng.** Dùng thay cho hard-code foreign key khi muốn query giữ ngữ nghĩa domain relation; truyền tên relation tường minh nếu model có nhiều relation cùng kiểu.

> [!NOTE]
> Với custom key hoặc nhiều relation cùng loại, assertion phải kiểm tra SQL/predicate dùng đúng relation; helper này chỉ lọc dữ liệu, không authorize resource.

#### `whereAttachedTo`

```php
$users = User::query()->whereAttachedTo($role, 'roles')->get();
// Output: chỉ trả User có liên kết role qua pivot; pivot không được hydrate thành relation.
```

**Bản chất.** `whereAttachedTo()` lọc model qua pivot của quan hệ many-to-many. Nó biểu đạt existence trong pivot thay vì nhận trực tiếp một foreign key trên bảng chính.

**Khi dùng.** Dùng khi cần tìm model đang gắn với một model liên quan; dùng `whereBelongsTo()` cho quan hệ `belongsTo`, không dùng helper này để thay cho `sync` hay kiểm tra quyền.

> [!WARNING]
> Pivot có thể chứa tenant, trạng thái hoặc thời hạn; nếu các cột đó là một phần invariant, thêm predicate pivot tương ứng thay vì coi “attached” là đủ điều kiện.

> [!NOTE]
> Với custom key hoặc nhiều relation cùng loại, truyền tên relation tường minh và test predicate để tránh suy luận nhầm.

#### `chaperone()`

```php
public function comments(): HasMany
{
    return $this->hasMany(Comment::class)->chaperone();
}

$posts = Post::with('comments')->get();
// Output: comments đã loaded và mỗi comment có parent chaperone khi truy cập inverse relation.
```

**Bản chất.** `chaperone()` gắn parent đã có vào child trong quá trình eager loading, nhờ đó truy cập inverse relation không phát sinh query cho từng child. Nó không preload toàn bộ graph.

**Khi dùng.** Dùng khi vòng lặp đi child → parent sau khi đã load parent → children; vẫn giới hạn columns và kích thước graph.

> [!WARNING]
> `chaperone()` không chữa mọi N+1 ngoài inverse relation tương ứng; đo query count với serializer thật.

#### `withRelationshipAutoloading()`

```php
$users = User::where('active', true)
    ->get()
    ->withRelationshipAutoloading();

foreach ($users as $user) {
    echo $user->posts->count();
}
// Output: relation posts được autoload theo collection khi consumer truy cập.
```

**Bản chất.** `withRelationshipAutoloading()` opt-in autoload theo collection hiện tại; query bổ sung được phát sinh khi consumer chạm tới relation chưa tải.

**Khi dùng.** Dùng cho collection dùng chung giữa nhiều consumer khi khó khai báo graph trước; endpoint ổn định nên ưu tiên `with()` để query plan tường minh.

> [!NOTE]
> Automatic loading có thể làm tăng query, row và memory ngoài call site; đo query count với serializer thực tế thay vì chỉ kiểm tra số query trong controller.

#### `Model::automaticallyEagerLoadRelationships()`

```php
User::automaticallyEagerLoadRelationships();
$users = User::query()->where('active', true)->get();
// Output: collection/model behavior tự động eager load relation khi được truy cập theo cấu hình toàn cục của model.
```

**Bản chất.** `Model::automaticallyEagerLoadRelationships()` bật automatic eager loading ở phạm vi model lifecycle rộng hơn việc opt-in trên một collection. Call site sau đó không còn thể hiện đầy đủ query graph.

**Khi dùng.** Chỉ bật sau khi đo workload và chấp nhận query shape động; với API contract ổn định, khai báo `with()` tại query boundary thường dễ kiểm soát hơn.

> [!WARNING]
> Đây là behavior có phạm vi rộng: một serializer mới có thể làm thay đổi số query mà không đổi query ban đầu. Ghi nhận query budget theo endpoint trước khi bật global behavior.

## Eager loading có điều kiện và morph


#### `without()`

```php
$books = Book::query()->without('author')->get();
// Output: author không được eager load; các relation mặc định khác vẫn giữ nguyên.
```

**Bản chất.** `without()` bỏ relation cụ thể khỏi danh sách `$with` mặc định của Builder; nó không xóa relation đã loaded trên instance.

**Khi dùng.** Dùng để bỏ một eager load mặc định gây tốn query ở một use case; không dùng để né policy hay lazy-loading guard.

> [!NOTE]
> Sau `without('posts')`, relation `posts` không nằm trong eager-load plan nhưng truy cập `$model->posts` vẫn có thể lazy load nếu policy cho phép. Đây không phải cơ chế tắt lazy loading hoặc bỏ authorization.


#### `withOnly()`

```php
$books = Book::query()->withOnly('genre')->get();
// Output: chỉ genre được eager load; các relation trong $with bị loại bỏ.
```

**Bản chất.** `withOnly()` thay toàn bộ eager-load mặc định bằng danh sách được chỉ định; relation ngoài danh sách sẽ không được preload.

**Khi dùng.** Dùng khi muốn whitelist relation cho query; kiểm tra serializer không truy cập relation ngoài danh sách.


Nếu model khai báo `$with` để luôn eager load, query cụ thể có thể bỏ một relation bằng `without()` hoặc thay toàn bộ danh sách mặc định bằng `withOnly()`. Đây là cách hữu ích cho export/list endpoint cần query shape rõ:


Dù `withOnly()` giúp query shape rõ và giảm memory, serializer/view phía sau không nên truy cập dynamic property ngoài allowlist rồi gây lazy load/N+1.


Khi giới hạn cột relation, vẫn phải chọn khóa cần cho việc ghép model (primary/foreign keys phù hợp). `load()` tải lại relation theo yêu cầu; `loadMissing()` chỉ tải khi chưa có trong trạng thái loaded. Với `morphTo`, `loadMorph` cho phép khai báo nested relations theo từng concrete type.

Đừng nhầm relation đã loaded với relation có đầy đủ dữ liệu: constrained eager load có thể chỉ chứa một phần các hàng. Tên relation vẫn được đánh dấu loaded; logic tiếp theo không nên suy ra đó là toàn bộ tập dữ liệu.

> [!NOTE]
> `withOnly()` thay toàn bộ `$with`; relation mà resource ngầm truy cập sẽ gây lazy load hoặc strictness violation.

## `belongsToMany` và pivot lifecycle


Trong Laravel 13, nếu chỉ muốn một thao tác pivot commit/rollback độc lập có thể dùng `$user->roles()->syncOrFail($roleIds)`. Nếu cùng transaction còn cập nhật membership/audit rows, dùng transaction ngoài cho toàn use case.

| `API` | Ý nghĩa | Cảnh báo |
| `---` | --- | --- |
| `attach` | Thêm pivot row | Có thể tạo duplicate nếu schema không có unique constraint |
| `detach` | Xóa pivot row theo related key (hoặc toàn bộ nếu bỏ tham số) | Đây là destructive write |
| `sync` | Đồng bộ tập liên kết; mặc định gỡ các ID không có trong input | Input thường phải là toàn bộ trạng thái mong muốn |
| `syncWithoutDetaching` | Thêm/cập nhật các liên kết gửi lên, không gỡ các liên kết khác | Không phải cơ chế idempotency thay cho unique index |
| `toggle` | Đổi trạng thái gắn/bỏ | Retry cùng payload có thể đảo ngược kết quả |
| `updateExistingPivot` | Cập nhật attributes của pivot row | Không thêm row nếu liên kết chưa tồn tại |
| `attachOrFail`, `detachOrFail`, `syncOrFail`, `syncWithoutDetachingOrFail`, `toggleOrFail` | Phiên bản transaction của thao tác pivot | API Laravel 13; kiểm tra exception và behavior đúng connection/driver |

Pivot metadata phải khai báo bằng `withPivot`; timestamps cần `withTimestamps`. Có thể đặt tên accessor khác `pivot` bằng `as`. Nếu pivot có hành vi nghiệp vụ đáng kể (state transitions, authorization, events), cân nhắc custom Pivot model hoặc model thực thể riêng thay vì xem pivot là bảng phụ vô danh.

`sync` thường trả cấu trúc ID được attached/detached/updated để caller quan sát thay đổi. Laravel 13 có các biến thể `OrFail` bao thao tác pivot trong transaction và rollback khi exception; nếu cần atomic cùng các ghi khác, bao toàn use case trong `DB::transaction`. Unique index trên cặp foreign keys vẫn là hàng rào chống cạnh tranh.

#### `latestOfMany()`, `oldestOfMany()`, `ofMany()`

```php
public function latestPrice(): HasOne
{
    return $this->hasOne(Price::class)->latestOfMany('published_at');
}

$price = Product::query()->with('latestPrice')->findOrFail($productId);
// Output: mỗi product nhận một Price đại diện theo aggregate/order đã chọn.
```

**Bản chất.** `latestOfMany()`/`oldestOfMany()` chọn một child đại diện trong relation; `ofMany()` cho phép chỉ định aggregate và tie-breaker. Đây là relation query, không phải `latest()` trên toàn bộ collection sau khi hydrate.

**Khi dùng.** Dùng cho current price/latest status hoặc one-of-many snapshot; tạo index theo foreign key + cột aggregate và định nghĩa tie-breaker khi timestamp trùng.

> [!NOTE]
> Nếu nhiều child có cùng giá trị aggregate, thiếu tie-breaker có thể làm bản ghi đại diện không deterministic; kiểm tra SQL/index trên driver mục tiêu.


One-of-many biểu diễn child được chọn theo aggregate/tie-breaker và predicate (ví dụ giá mới nhất đã hiệu lực). Thêm tie-breaker unique để kết quả xác định khi timestamp trùng. Tạo index theo query plan. Có giới hạn engine/type; PostgreSQL không hỗ trợ `MAX` trên UUID cho one-of-many, nên chọn khóa sortable khác hoặc query design khác.

## `fresh()` và `refresh()`


#### `fresh()`

```php
$fresh = $order->fresh(['items']);
// Output: instance mới từ database hoặc null nếu row đã bị xóa; object cũ không đổi.
```

**Bản chất.** `fresh()` query lại database và trả một instance mới; object cũ, dirty state và reference của caller vẫn giữ nguyên.

**Khi dùng.** Dùng khi cần snapshot độc lập để so sánh before/after hoặc serialize lại state; không xem instance mới là bản sao an toàn để insert nếu chưa loại bỏ identity, unique key và foreign key phù hợp.

> [!NOTE]
> Nếu các caller đang giữ cùng instance, dùng `refresh()` hoặc truyền object mới rõ ràng; `fresh()` không cập nhật reference cũ.


#### `refresh()`

```php
$order->refresh();
// Output: chính instance được hydrate lại; dirty attributes và relation đã load được thay thế.
```

**Bản chất.** `refresh()` query lại rồi mutate chính instance; dirty attribute chưa save có thể bị ghi đè và relation đã loaded được nạp lại.

**Khi dùng.** Dùng khi caller đang giữ reference tới chính model và cần thay state tại chỗ; mọi thay đổi chưa save sẽ bị mất.

> [!WARNING]
> `refresh()` có thể xóa dirty state trong memory; nếu object được dùng lại ở nhiều caller, phải xác định rõ caller nào được phép nhận state mới trước khi refresh.

#### `lockForUpdate()` cho read-modify-write

```php
DB::transaction(function () use ($orderId): void {
    $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
    $order->status = 'processing';
    $order->save();
});
// Output: row được đọc dưới update lock trong transaction rồi mới ghi; refresh() không tự tạo lock.
```

**Bản chất.** `lockForUpdate()` yêu cầu database khóa row được chọn cho tới khi transaction kết thúc; đây là query lock, không phải method làm mới instance hiện có.

**Khi dùng.** Dùng khi cần serialize read-modify-write trên cùng row; nếu chỉ cần làm mới object PHP thì dùng `refresh()` và chấp nhận không có lock.

> [!WARNING]
> Nếu query nằm ngoài transaction hoặc dùng sai connection, lock không bảo vệ workflow; kiểm tra index, timeout, isolation và deadlock policy trên engine thật.



`fresh()` không mutate instance ban đầu và eager load relation theo danh sách truyền vào. `refresh()` thay attribute của chính instance từ database và làm mới các relation đã load. Nếu cần khóa khi đọc để chuẩn bị ghi cạnh tranh, query lại bằng `lockForUpdate()` trong transaction; `refresh()` tự nó không tạo row lock.

> [!NOTE]
> Sau `fresh()`, thay reference trong collection/service nếu caller cần state mới; object cũ vẫn giữ dữ liệu cũ.

## Dirty tracking: attribute đã đổi hay đã lưu


- `isDirty` / `isClean`: so sánh memory state hiện tại với original state của model.
- `getDirty`: map attribute đang khác original.
- `wasChanged` / `getChanges`: kết quả thay đổi của lần save gần nhất; không phải audit log lâu dài.
- `getOriginal`: giá trị original theo snapshot model hiện tại; sau save snapshot có thể đã đồng bộ.
- `getPrevious`: giá trị trước lần save gần nhất; tiện tạo diff/audit payload ngay trong lifecycle, nhưng không thay audit table lâu dài.
- `discardChanges()`: bỏ các thay đổi chưa lưu và phục hồi attributes theo original snapshot. Không dùng để khôi phục sau khi DB commit hay như rollback database.

#### `isDirty($attributes = null)`

```php
$order->status = 'paid';
$changed = $order->isDirty('status');
// Output: true trước save khi status khác original snapshot; không phải bằng chứng DB đã ghi.
```

**Bản chất.** `isDirty()` so sánh state hiện tại trong memory với original snapshot của model. Nó không query database và không phải optimistic lock.

**Khi dùng.** Dùng để quyết định có cần save hoặc tạo audit payload trước persistence; dùng version/conditional update/lock nếu cần chống lost update giữa request cạnh tranh.

> [!WARNING]
> `true` chỉ nói object PHP đang khác snapshot đã hydrate. Một process khác có thể đã ghi DB; không dùng `isDirty()` làm concurrency guarantee.

#### `wasChanged($attributes = null)`

```php
$order->status = 'paid';
$order->save();
$changed = $order->wasChanged('status');
// Output: true nếu lần save gần nhất thực sự thay status; không phải audit history của mọi lần save.
```

**Bản chất.** `wasChanged()` đọc change set của lần save gần nhất sau khi Eloquent đồng bộ model state. Nó phản ánh lifecycle hiện tại, không lưu lịch sử lâu dài và không chứng minh transaction đã commit ở connection khác.

**Khi dùng.** Dùng trong observer/after-save để quyết định side effect theo field thật sự đổi; dùng audit/event log nếu cần truy vấn lịch sử.

> [!NOTE]
> Gọi sau một lần save khác có thể thay đổi kết quả. Assertion phải đặt ngay sau persistence event cần quan sát, không dùng giá trị này ở request khác.

#### `getPrevious($key = null)`

```php
$order->status = 'paid';
$order->save();
$previous = $order->getPrevious('status');
// Output: giá trị status ngay trước lần save gần nhất; không phải lịch sử thay đổi lâu dài.
```

**Bản chất.** `getPrevious()` đọc snapshot attribute trước lần save gần nhất sau khi Eloquent cập nhật dirty/original state. Nó phục vụ so sánh lifecycle ngắn hạn trong memory.

**Khi dùng.** Dùng trong observer để tạo diff hoặc quyết định transition; dùng audit table/event log nếu cần truy vấn lịch sử sau request.

> [!NOTE]
> Gọi sau một lần save khác có thể cho snapshot khác. Test observer ngay tại lifecycle cần dùng và không serialize `getPrevious()` như một audit record bền vững.

#### `discardChanges()`

```php
$order->status = 'cancelled';
$order->discardChanges();
// Output: status trở về original snapshot chưa lưu; database không bị ghi và không rollback commit cũ.
```

**Bản chất.** `discardChanges()` phục hồi các attribute chưa lưu theo original snapshot của model hiện tại. Nó chỉ thao tác object PHP, không mở transaction và không đọc lại database.

**Khi dùng.** Dùng để hủy form edit hoặc bỏ mutation trước khi save; dùng `refresh()`/`fresh()` nếu cần lấy lại state database sau khi có thay đổi từ process khác.

> [!WARNING]
> Sau khi transaction đã commit, `discardChanges()` không thể undo dữ liệu. Đừng dùng nó thay optimistic locking, transaction rollback hoặc compensation workflow.

Dirty tracking không phải optimistic locking. Hai request cùng sửa một hàng vẫn có thể ghi đè nhau nếu không có version column/conditional update/lock.

## `replicate()` và clone bản ghi


#### `replicate()`

```php
$copy = $product->replicate(['sku', 'created_at']);
$copy->name .= ' (copy)';
$copy->save();
// Output: row mới không chứa primary key/fields bị except.
```

**Bản chất.** `replicate()` tạo model mới chưa lưu, sao chép attributes được phép và bỏ các khóa/timestamps mặc định theo semantics của framework; có thể truyền danh sách cần loại trừ. Đây không phải deep clone graph: relations không tự nhân bản.

**Khi dùng.** Dùng để clone draft/template; loại identity, unique key và foreign key không nên sao chép mù trước khi save.



> [!NOTE]
> Clone có thể mang theo business key/foreign key; danh sách except phải được review cùng unique constraint.

## Lưu graph quan hệ: `push()` và transaction boundary


#### `push()`

```php
$post->comments->each(fn (Comment $comment) => $comment->markAsReviewed());
$post->push();
// Output: model và relation đã load được lưu đệ quy; relation chưa load không tự xuất hiện.
```

**Bản chất.** `push()` save model gốc và các relation đã được load trong graph; nó không tự phát hiện mọi relation chưa load và không phải bulk writer.

**Khi dùng.** Dùng cho graph nhỏ đã load đầy đủ và bọc transaction; không dùng như bulk persistence cho collection lớn.

> [!NOTE]
> `push()` chỉ đi qua graph relation đã load; không dùng để chứng minh toàn bộ aggregate đã được persist atomic.


#### `save()`

```php
$post->title = 'Bản cập nhật';
$saved = $post->save();
// Output: bool; chỉ instance này được lưu, không tự save graph relation.
```

**Bản chất.** `save()` chỉ persist instance hiện tại; relation child thay đổi phải được save riêng hoặc dùng graph path có transaction.

**Khi dùng.** Dùng khi chỉ model cha cần persist; nếu relation cũng thay đổi, save() không thay thế push() hoặc explicit child save.

`save()` lưu một model; `push()` đi qua các relation đã nạp trên model graph và lưu chúng đệ quy. Chỉ những relation đang nằm trên graph mới được lưu; eager-loading nhầm graph lớn làm tăng query và memory.

`pushQuietly()` lưu graph trong khi tắt model events theo semantics của API; chỉ dùng khi caller chủ động thay thế observer side effects. Không nhầm “quiet” với “atomic”.

> [!NOTE]
> `save()` chỉ persist instance hiện tại trong graph. Nếu parent và children phải all-or-nothing, test lỗi giữa các lần ghi phải chứng minh transaction boundary ở service; event ngoài DB vẫn cần outbox.

## Ghi yên lặng và event semantics

#### `saveQuietly()`, `updateQuietly()`, `deleteQuietly()`, `pushQuietly()`

```php
$user->saveQuietly();
$user->updateQuietly(['last_seen_at' => now()]);
$post->pushQuietly();
// Output: persistence vẫn xảy ra nhưng model events/observers bị bỏ qua trong từng operation.
```

**Bản chất.** Các method `*Quietly()` tắt model event dispatcher trong scope thao tác; `pushQuietly()` áp dụng cùng ý tưởng cho graph đã load. Chúng không rollback và không làm write atomic.

**Khi dùng.** Dùng cho repair/import đã có audit hoặc cơ chế bù side effect; không dùng để né observer trong request nghiệp vụ bình thường.

> [!NOTE]
> Nếu search index, cache hoặc audit phụ thuộc observer, test phải chứng minh replacement path đã chạy; “quiet” không đồng nghĩa với “đã đồng bộ”.


#### `Model::withoutEvents(...)`

```php
$user = Model::withoutEvents(fn () => User::create($attributes));
// Output: callback chạy và model được lưu; model events trong scope không được phát.
```

**Bản chất.** `withoutEvents()` tắt dispatcher model event trong callback, không rollback, không khóa transaction và không bypass mass-assignment.

**Khi dùng.** Dùng cho repair/import đã có audit hoặc index sync riêng; không dùng trong request thông thường để né observer.

> [!NOTE]
> `withoutEvents()` tắt cả observer side effect trong callback; nếu audit, search hoặc cache phụ thuộc event, phải chạy cơ chế bù hoặc ghi rõ đây là repair path.

#### `touchQuietly()`

```php
$comment->touchQuietly();
// Output: timestamps của model được cập nhật mà không phát model events.
```

**Bản chất.** `touchQuietly()` chỉ quiet việc cập nhật timestamp; nó không quiet các thao tác khác và không làm write atomic.

**Khi dùng.** Dùng cho heartbeat/freshness metadata khi đã có replacement invalidation. `touchQuietly()` đổi timestamp nhưng không phát observer; cache/search phụ thuộc `updated_at` phải được cập nhật bằng path riêng.

> [!NOTE]
> `touchQuietly()` chỉ đổi timestamp; dùng nó để che domain mutation sẽ bỏ qua observer audit/cache/index mà hệ thống có thể đang phụ thuộc.

#### `Model::withoutTouchingOn([User::class], $callback)`

```php
Model::withoutTouchingOn([User::class], function () use ($comment): void {
    $comment->save();
});
// Output: quan hệ touch tới User bị tắt trong callback; child vẫn được save.
```

**Bản chất.** API giới hạn việc tự động cập nhật timestamp của parent model trong một scope cụ thể; nó không tắt toàn bộ model event.

**Khi dùng.** Dùng cho import/batch khi parent timestamp churn không mang ý nghĩa; phải có chiến lược cache invalidation riêng nếu cần.

> [!NOTE]
> Scope chỉ có hiệu lực trong callback; không giả định nó ảnh hưởng request/worker khác.

## Bảng chọn nhanh


#### `toQuery()`

```php
$orders = Order::query()->whereIn('id', $orderIds)->get();
$affected = $orders->toQuery()->update(['reviewed_at' => now()]);
// Output: số row update theo điều kiện của collection; bulk update không phát event từng model.
```

**Bản chất.** `toQuery()` dựng Builder từ key của Eloquent Collection hiện tại; thao tác sau đó là bulk query và không đồng bộ state object đang giữ.

**Khi dùng.** Dùng để bulk update chính tập model đã chọn; nhớ rằng query mới không đồng bộ state của các instance đang nằm trong memory.


| `Nhu cầu` | API | Giới hạn chính |
| `---` | --- | --- |
| `Lọc cha theo con và trả đúng các con đó` | `withWhereHas` | Cùng predicate; không thay authorization |
| `Chỉ biết có con hay không` | `withExists` / `whereHas` | Boolean/exists, không trả relation rows |
| `Tổng hợp dữ liệu con` | `withCount` / `withSum`... | Aggregate theo SQL; alias/select ordering cần chú ý |
| `Thêm quan hệ pivot không gỡ quan hệ khác` | `syncWithoutDetaching` | Schema vẫn cần unique key |
| `Đặt toàn bộ tập liên kết về trạng thái mới` | `sync` | Có thể detach các liên kết bị thiếu |
| `Làm mới instance hoặc tạo snapshot mới` | `refresh` / `fresh` | Không tự ngăn stale write |
| `Kiểm tra attribute vừa đổi` | `isDirty` / `wasChanged` | Không phải history hay concurrency control |
| `Clone attributes model` | `replicate` | Không deep-copy relations |

> [!NOTE]
> Bulk update từ `toQuery()` không đồng bộ các instance đã hydrate và không chạy event như instance save.

### Chi tiết semantics của Eloquent Collection bulk update

Khi đã có một tập model và muốn áp dụng cùng một bulk write cho chính các ID đó, Eloquent Collection cung cấp `toQuery()`. Query mới chỉ giữ primary-key scope của collection; nếu update đồng thời với request khác, predicate hoặc constraint vẫn phải bảo vệ invariant.

## Ví dụ trọng tâm

Ví dụ này minh họa ba boundary khác nhau: tải graph bằng eager loading, làm mới state của instance và bulk write từ tập model.

```php
$posts = Post::query()->withWhereHas(
    'comments',
    fn ($query) => $query->where('approved', true),
)->get();

$posts->toQuery()->update(['archived_at' => now()]);
// Output: chỉ post có comment approved được eager-load; bulk update không refresh các instance đang giữ trong $posts.
```


## So sánh API gần nghĩa

| `API` | Khi dùng | Khác biệt cần nhớ |
| `---` | --- | --- |
| `with()` / `withWhereHas()` | Chuẩn bị graph ở query boundary | `with()` chỉ tải relation; `withWhereHas()` vừa lọc parent vừa giới hạn relation |
| `load()` / `loadMissing()` | Bổ sung relation sau khi model đã có | Có thể phát sinh query tại runtime; phải kiểm soát N+1 |
| `push()` / `toQuery()->update()` | Persist graph hoặc bulk update | `push()` đi qua instance graph; `toQuery()` là bulk SQL, không refresh instance/event từng model |

## Lưu ý khi sử dụng

> [!WARNING]
> Chọn eager loading ở query boundary nếu response biết trước graph; dùng `loadMissing()` chỉ khi model đã có và query phát sinh được kiểm soát; dùng `toQuery()` cho bulk write khi chấp nhận bỏ qua instance events/casts.

## Tham khảo

- [Laravel 13 Eloquent relationships](https://laravel.com/docs/13.x/eloquent-relationships)
- [Laravel 13 Eloquent](https://laravel.com/docs/13.x/eloquent)
- [API `BelongsToMany`](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/Relations/BelongsToMany.html)
- [API Eloquent Model: dirty state và save helpers](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/Model.html)

- [Tài liệu Laravel 13 — database](https://laravel.com/docs/13.x/database)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
