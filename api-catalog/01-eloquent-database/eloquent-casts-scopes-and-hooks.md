# Eloquent: casts, accessors, scopes và query hooks

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Mỗi card phân biệt rõ model cast, query cast, Eloquent scope và query hook. Các ví dụ cần được kiểm tra lại với PHP, composer.lock, database driver và schema thật trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Attribute casts](#attribute-casts)
- [Accessor và mutator](#accessor-va-mutator)
- [Query-time casts](#query-time-casts)
- [Local scope](#local-scope)
- [Global scope](#global-scope)
- [Soft delete](#soft-delete)
- [withAttributes](#withattributes)
- [Mass assignment và strictness](#mass-assignment-va-strictness)
- [afterQuery](#afterquery)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Vai trò | Không nên dùng khi |
| --- | --- | --- |
| `array`, `AsArrayObject` | Chuyển JSON attribute thành cấu trúc PHP | Cần schema/domain validation nhiều field |
| `AsCollection`, `AsEnumCollection` | Hydrate JSON thành Collection hoặc enum collection | Dữ liệu legacy chưa đảm bảo backed value |
| `AsVector` | Map vector column với PHP representation | Database/index chưa hỗ trợ vector hoặc dimension chưa ổn định |
| `hashed` | Hash một chiều khi ghi attribute | Cần decrypt hoặc gửi lại plaintext |
| `Attribute::make` | Get/set representation của model attribute | Cần query, authorization hoặc I/O |
| `withCasts` | Cast tạm cho expression/legacy column | Field luôn cần cùng cast lâu dài |
| `#[Scope]` | Compose predicate trên Eloquent Builder | Muốn thay policy/authorization |
| `withoutGlobalScope(s)` | Bypass default query constraint trong flow được authorize | Endpoint tenant thông thường |
| SoftDeletes APIs | Mở row deleted, restore hoặc force delete | Chưa có retention, policy và audit |
| `withAttributes` | Vừa lọc relation vừa đặt default khi create | Chỉ muốn lọc query, không muốn đổi payload tạo |
| `fill`, `forceFill`, `shouldBeStrict` | Kiểm soát mass assignment và lỗi programming | Tin tưởng payload client hoặc bật strictness không có rollout |
| `afterQuery` | Post-process result sau query | Cần filter, pagination hoặc invariant chạy trong SQL |

## Attribute casts

#### `array`

```php
protected function casts(): array
{
    return [
        'metadata' => 'array',
    ];
}

$order->metadata = ['source' => 'import'];
$order->save();
// Output: metadata đọc về array và được serialize lại thành JSON khi lưu.
```

**Bản chất.** Cast `array` giải mã JSON thành array PHP và serialize array về JSON khi ghi. Nó không biến nested mutation thành một object có API mutable riêng.

**Khi dùng.** Chọn `array` cho payload đọc/ghi đơn giản và khi có thể gán lại toàn bộ attribute sau khi biến đổi.

> [!NOTE]
> Nếu code mutate nested value trực tiếp, hãy kiểm tra dirty state sau đó; với invariant SQL `NULL`, JSON `null` và key không tồn tại, cần assertion riêng cho từng trạng thái.

> [!WARNING]
> JSON `null` và SQL `NULL` không luôn có cùng semantics. Chốt representation trước khi dùng `whereNull`, unique index hoặc partial index.

#### `AsArrayObject`

```php
protected function casts(): array
{
    return ['options' => AsArrayObject::class];
}

$order->options['priority'] = 'high';
$order->save();
// Output: options được hydrate thành ArrayObject; nested mutation được Eloquent theo dõi để serialize khi lưu.
```

**Bản chất.** `AsArrayObject` bọc JSON array trong object mutable, phù hợp với thao tác thay đổi từng key mà không cần tạo lại toàn bộ array. Nó vẫn lưu dữ liệu theo JSON, không phải một value object domain tự validate.

**Khi dùng.** Dùng khi cần cú pháp mutation trực tiếp và dirty tracking cho nested value; dùng `array` nếu muốn boundary dữ liệu thuần PHP rõ ràng hơn.

> [!NOTE]
> Sau `$model->options['key'] = $value`, cần kiểm tra cả `isDirty('options')` trước save và JSON đọc lại sau save; nếu không cần mutation trực tiếp, `array` ít gây nhầm hơn.

#### `AsCollection`

```php
protected function casts(): array
{
    return ['tags' => AsCollection::class];
}

$order->tags = collect(['vip', 'priority']);
$order->save();
// Output: tags được serialize thành JSON và hydrate lại thành Collection.
```

**Bản chất.** `AsCollection` chuyển JSON array thành `Collection` khi hydrate và serialize Collection về JSON khi ghi; item bên trong vẫn là scalar/array theo dữ liệu nguồn.

**Khi dùng.** Dùng khi muốn API Collection (`map`, `filter`, `unique`) trên attribute JSON nhưng không cần enum validation cho từng item; dùng `array` nếu boundary cần cấu trúc PHP đơn giản hơn.

> [!NOTE]
> Mutation nested phải được serialize đúng sau `save()`; nếu item có schema/domain invariant, validate từng item trước khi ghi vì `AsCollection` không tự biến payload thành enum/value object.

#### `AsEnumCollection`

```php
protected function casts(): array
{
    return ['states' => AsEnumCollection::of(OrderState::class)];
}

$order->states = collect([OrderState::Paid]);
$order->save();
// Output: states hydrate thành Collection<OrderState>; backed value lạ có thể fail khi đọc.
```

**Bản chất.** `AsEnumCollection` map từng phần tử JSON qua backed enum khi hydrate và ghi lại enum value khi serialize; nó tạo coupling giữa dữ liệu lưu trữ và tập enum.

**Khi dùng.** Dùng khi mọi state hợp lệ phải nằm trong enum và migration dữ liệu có kế hoạch; không dùng cho JSON metadata tự do hoặc dữ liệu legacy chưa kiểm kê.

> [!WARNING]
> Trước khi rollout, phải kiểm kê backed value cũ. Một value lạ có thể làm query hydrate thất bại; policy phải chọn fail, quarantine hoặc migrate rõ ràng.

#### `AsVector`

```php
use Illuminate\Database\Eloquent\Casts\AsVector;

protected function casts(): array
{
    return ['embedding' => AsVector::class];
}

$document->embedding = [0.12, -0.04, 0.88];
$document->save();
// Output: vector được ghi/đọc theo vector representation; dimension phải khớp column/index.
```

**Bản chất.** `AsVector` chỉ chuyển representation giữa PHP và vector column. Nó không tạo embedding, normalize vector hay quyết định metric similarity.

**Khi dùng.** Dùng khi database và index đã hỗ trợ vector, dimension là invariant của domain và query layer đã thống nhất metric.

> [!IMPORTANT]
> Kiểm tra đồng thời dimension của embedding provider, column, index và query. Array hợp lệ về PHP vẫn có thể bị database từ chối hoặc cho similarity sai.

#### `hashed`

```php
protected function casts(): array
{
    return ['invite_code' => 'hashed'];
}

$user->invite_code = 'one-time-code';
$user->save();
// Output: database lưu hash; đọc lại không thể khôi phục invite_code plaintext.
```

**Bản chất.** `hashed` là chuyển đổi một chiều khi ghi. Nó phù hợp với giá trị chỉ cần verify, không phù hợp với secret cần gửi lại hoặc decrypt.

**Khi dùng.** Dùng cho one-way secret; dùng `Hash` cho password và `Crypt`/encrypted cast cho dữ liệu cần khôi phục.

> [!WARNING]
> Không dùng `hashed` cho token OAuth, API key hoặc dữ liệu cần gửi lại provider.

## Accessor và mutator

#### `Attribute::make`

```php
use Illuminate\Database\Eloquent\Casts\Attribute;

protected function displayName(): Attribute
{
    return Attribute::make(
        get: fn (?string $value) => trim((string) $value),
        set: fn (string $value) => ['display_name' => trim($value)],
    );
}

$user->display_name = '  Linh  ';
$user->save();
// Output: giá trị lưu đã trim; đọc attribute trả về representation đã chuẩn hóa.
```

**Bản chất.** `Attribute::make` định nghĩa get/set ở model boundary. Accessor có thể chạy khi serialize, còn mutator có thể chạy trong mass assignment.

**Khi dùng.** Dùng cho representation hoặc normalization cục bộ; đưa validation nhiều field, authorization, query và external I/O ra use case/service.

> [!NOTE]
> Accessor chạy hàng nghìn lần trong list/serializer có thể tạo chi phí lớn; không gọi service hoặc query ẩn trong accessor.

## Query-time casts

#### `withCasts`

```php
$events = Event::query()
    ->select(['id', 'payload_json'])
    ->withCasts(['payload_json' => 'array'])
    ->get();
// Output: payload_json chỉ được cast cho result của query này; model cast cố định không đổi.
```

**Bản chất.** `withCasts` thay cách hydrate expression, alias hoặc legacy column trong query hiện tại. Nó không đổi schema và không tự áp dụng cho write path.

**Khi dùng.** Dùng cho computed select hoặc migration chuyển tiếp; nếu field luôn cần cast, chuẩn hóa ở model hoặc scope có tên.

> [!NOTE]
> Cast chỉ sống trên query hiện tại; cùng column được đọc bằng query khác sẽ trở lại representation của model. Nếu serializer/phần ghi đều cần cast đó, test hai query path và chuyển contract về model cast thay vì phụ thuộc `withCasts()`.

## Local scope

#### `#[Scope]`

```php
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

#[Scope]
protected function visibleTo(Builder $query, User $actor): void
{
    $query->where('tenant_id', $actor->tenant_id)
        ->where('status', 'published');
}

$posts = Post::query()->visibleTo($actor)->latest()->get();
// Output: Builder được compose tenant/status predicate; query chỉ chạy ở get().
```

**Bản chất.** `#[Scope]` đăng ký method compose predicate trên Eloquent Builder. Scope không execute query và không phải authorization.

**Khi dùng.** Dùng cho điều kiện tái sử dụng có input rõ như tenant/status; policy vẫn phải kiểm tra actor ở boundary.

> [!WARNING]
> Scope không tự bảo vệ mọi path. Binding, export và raw query phải áp cùng tenant invariant nếu đó là yêu cầu bảo mật.

#### `orWhere` trong scope

```php
$posts = Post::query()
    ->visibleTo($actor)
    ->where(fn ($query) =>
        $query->where('featured', true)
            ->orWhere('author_id', $actor->id)
    )
    ->get();
// Output: OR được group; predicate tenant/status của scope vẫn áp dụng bên ngoài group.
```

**Bản chất.** `orWhere` không tự biết ranh giới của global/local scope. Nếu không group, nhánh OR có thể nới lỏng điều kiện tenant hoặc trạng thái.

**Khi dùng.** Luôn group OR trong closure và viết test cross-tenant cho cả nhánh true/false.

> [!IMPORTANT]
> Kiểm tra SQL grouping bằng test có nhiều tenant; lỗi này thường trả dữ liệu sai mà happy-path một tenant không phát hiện.

## Global scope

#### `withoutGlobalScope`

```php
$allTenants = Post::withoutGlobalScope(TenantScope::class)
    ->whereKey($postId)
    ->firstOrFail();
// Output: query bypass TenantScope; caller chịu trách nhiệm authorization và tenant boundary.
```

**Bản chất.** API loại bỏ một global scope được chỉ định khỏi Builder hiện tại. Nó không xóa scope khỏi model và không khôi phục authorization.

**Khi dùng.** Dùng khi chỉ cần bỏ một constraint cụ thể, ví dụ đọc row qua `TenantScope`; giữ các global scope khác còn hiệu lực.

> [!WARNING]
> Đây là escape hatch bảo mật. Không expose tên scope trực tiếp qua request parameter; assertion phải chứng minh tenant/policy được kiểm tra ở lớp use case.

#### `withoutGlobalScopes`

```php
$records = Post::withoutGlobalScopes()
    ->where('status', 'archived')
    ->get();
// Output: mọi global scope của Post bị bỏ trong Builder này; không thay đổi định nghĩa model.
```

**Bản chất.** `withoutGlobalScopes()` tạo query bỏ toàn bộ global scope; biến thể nhận danh sách scope cho phép bỏ một tập scope cụ thể. Đây là khác biệt về phạm vi bypass, không chỉ là alias của `withoutGlobalScope()`.

**Khi dùng.** Chỉ dùng cho maintenance/reconciliation đã authorize khi cần nhìn toàn bộ dữ liệu; nếu chỉ bypass một scope, ưu tiên `withoutGlobalScope()` để giảm blast radius.

> [!WARNING]
> Nếu kết quả đi vào response hoặc bulk write, phải log reason và tenant/policy context; query thành công không chứng minh record được phép lộ ra ngoài.

## Soft delete

#### `withTrashed()`

```php
$posts = Post::withTrashed()->whereKey($postId)->get();
// Output: query có thể trả cả row active và row soft-deleted.
```

**Bản chất.** `withTrashed()` bỏ global soft-delete filter trong query hiện tại; nó không restore row và không bypass authorization.

**Khi dùng.** Dùng cho admin/audit/reconciliation cần nhìn cả active và deleted row; giữ tenant/policy scope riêng.

> [!WARNING]
> Nếu serialize kết quả của `withTrashed()`, phải phân biệt deleted state để không đưa row đã xóa mềm vào response bình thường.

#### `onlyTrashed()`

```php
$deleted = Post::onlyTrashed()->whereKey($postId)->firstOrFail();
// Output: chỉ row có deleted_at khác NULL được chọn; row active không match.
```

**Bản chất.** `onlyTrashed()` thay soft-delete scope bằng điều kiện chỉ lấy row đã xóa mềm.

**Khi dùng.** Dùng cho restore queue, recycle bin hoặc retention report; authorization vẫn phải kiểm tra riêng.

> [!NOTE]
> Nếu row không match, `firstOrFail()` trả not-found dù row active có thể tồn tại; chọn `withTrashed()` nếu UI cần phân biệt hai trạng thái.

#### `restore()`

```php
$deleted = Post::onlyTrashed()->whereKey($postId)->firstOrFail();
$restored = $deleted->restore();
// Output: deleted_at được đưa về NULL và restore lifecycle/event có thể chạy; bool cho biết persistence result.
```

**Bản chất.** `restore()` chuyển một model soft-deleted về active state; nó không khôi phục object storage hoặc side effect ngoài DB.

**Khi dùng.** Dùng cho workflow restore có policy, audit và conflict handling rõ ràng.

> [!WARNING]
> Restore có thể va vào unique constraint hoặc business state hiện tại; xử lý conflict và rebuild search/cache thay vì coi `true` là toàn bộ workflow đã hoàn tất.

#### `forceDelete()`

```php
$deleted = Post::onlyTrashed()->whereKey($postId)->firstOrFail();
$deleted->forceDelete();
// Output: row bị xóa vật lý; soft-delete restore không thể khôi phục nữa.
```

**Bản chất.** `forceDelete()` bỏ qua soft-delete và xóa row khỏi database theo delete lifecycle của model.

**Khi dùng.** Chỉ dùng sau retention/policy check và khi đã có kế hoạch xử lý child rows, object storage, search index và audit.

> [!WARNING]
> `forceDelete()` không rollback side effect ngoài DB; cần cleanup/outbox và test orphan nếu domain có dữ liệu liên kết.

#### `restoreOrCreate()`

```php
$member = Member::query()->restoreOrCreate(
    ['account_id' => $accountId, 'email' => $email],
    ['name' => $name],
);
// Output: row active được tìm hoặc row soft-deleted được restore.

```

**Bản chất.** `restoreOrCreate()` dùng read/restore trước khi tạo row mới theo attributes; nó phụ thuộc soft-delete scope và unique key.

**Khi dùng.** Dùng khi row soft-deleted phải được phục hồi nếu business key đã tồn tại; không coi values là update đầy đủ cho row active.

> [!NOTE]
> Unique index phải bao phủ business key thực tế; nếu soft-deleted row vẫn tham gia uniqueness, kiểm tra partial/index strategy của database.

#### `createOrRestore()`

```php
$member = Member::query()->createOrRestore(
    ['account_id' => $accountId, 'email' => $email],
    ['name' => $name],
);
// Output: thử insert trước; unique conflict mới tìm và restore row soft-deleted phù hợp.
```

**Bản chất.** `createOrRestore()` ưu tiên create-first rồi xử lý unique conflict bằng cách tìm/restore row đã xóa mềm; conflict từ constraint khác không được coi là duplicate hợp lệ.

**Khi dùng.** Dùng khi concurrent insert là đường bình thường và database có unique index đúng business key.

> [!WARNING]
> Nếu conflict đến từ unique index khác hoặc scope che row cũ, fallback restore có thể không tìm được canonical record; log/propagate lỗi thay vì nuốt mọi `QueryException`.

## `withAttributes`

#### `withAttributes`

```php
public function drafts(): HasMany
{
    return $this->hasMany(Post::class)
        ->withAttributes(['status' => 'draft']);
}

$draft = $user->drafts()->create(['title' => 'Bản nháp']);
// Output: relation lọc status=draft và model mới nhận status=draft khi tạo.
```

**Bản chất.** `withAttributes` vừa thêm điều kiện query relation vừa dùng attributes đó làm default khi tạo qua relation; nó khác `where` chỉ lọc.

**Khi dùng.** Dùng cho relation có invariant mặc định như draft; không dùng khi filter không nên ảnh hưởng payload tạo.

> [!NOTE]
> `withAttributes` không phải authorization. Tenant/status nhạy cảm vẫn phải được đặt ở server-side use case.

## Mass assignment và strictness

#### `fill()`

```php
Model::shouldBeStrict(! app()->isProduction());

$post->fill($request->safe()->only(['title', 'body']));
$post->save();
// Output: chỉ allowlist đã validate được gán; strict mode có thể lộ discarded/missing/lazy attribute.
```

**Bản chất.** `fill()` mass-assign attributes nhưng tôn trọng `$fillable`/`$guarded`; nó không tự validate format, authorization hoặc business invariant.

**Khi dùng.** Dùng với `$request->safe()` hoặc DTO allowlist; sau đó vẫn cần policy/constraint trước khi save.

> [!WARNING]
> Field bị discard có thể làm caller tưởng đã ghi thành công; bật strictness trong test và assertion trên attributes trước khi persist.

#### `forceFill()`

```php
$post->forceFill(['system_flag' => true])->save();
// Output: field được gán dù bị mass-assignment guard; chỉ server-controlled code được gọi path này.
```

**Bản chất.** `forceFill()` bypass `$fillable`/`$guarded` trong lần gán hiện tại; nó không bypass database constraint hay authorization policy.

**Khi dùng.** Dùng cho field hệ thống trong service nội bộ; không truyền attributes trực tiếp từ request.

> [!WARNING]
> Nếu input client chạm tới `forceFill()`, mass-assignment có thể thành privilege escalation; giữ method trong boundary trusted và test field allowlist.

#### `Model::shouldBeStrict()`

```php
Model::shouldBeStrict(! app()->isProduction());
// Output: local/test có thể throw hoặc report khi discarded attribute, lazy loading hay missing attribute xảy ra.
```

**Bản chất.** `shouldBeStrict()` bật các guard phát hiện lỗi programming theo cấu hình môi trường; nó không tự sửa dữ liệu hoặc validation.

**Khi dùng.** Bật ở test/local để phát hiện contract sai trước production; chọn handler production không làm hỏng response ngoài ý muốn.

> [!NOTE]
> Strictness thay đổi failure behavior theo environment; test cả path production nếu ứng dụng có handler khác cho violation.

## `afterQuery`

#### `afterQuery`

```php
$posts = Post::query()
    ->afterQuery(fn ($posts) =>
        $posts->filter(fn (Post $post) => $post->is_public)
    )
    ->get();
// Output: filter chạy sau database; row private vẫn đã được đọc/hydrate.
```

**Bản chất.** `afterQuery` chạy sau query/hydration trên result path. Nó không thay `where`, count, pagination hoặc invariant cần thực thi trong SQL.

**Khi dùng.** Dùng cho post-processing kỹ thuật dùng lại; không authorize, mutate domain state hoặc query thêm theo từng model trong callback.

> [!WARNING]
> Nếu filter có thể biểu đạt bằng SQL, đặt nó trước terminal query. `afterQuery` có thể làm pagination/count và memory cost sai với kỳ vọng.

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `array` / `AsArrayObject` | JSON map cần đọc/ghi theo key | `AsArrayObject` hỗ trợ nested mutation rõ hơn; SQL `NULL`, JSON `null` và missing key vẫn là ba trạng thái cần chốt |
| `Attribute::make` | Accessor/mutator gắn với model representation | Chạy khi attribute được đọc/ghi; không thay validation hoặc query projection |
| `withCasts()` | Cast chỉ cho một query/report | Scope theo query, không tạo contract cast ổn định cho mọi caller |
| `#[Scope]` / global scope | Tái sử dụng predicate hoặc filter mặc định | Scope không tự authorize; global scope có thể làm query admin/maintenance thiếu dữ liệu |
| `afterQuery()` | Post-process result sau hydration | Không thay `where`; row đã được đọc và có thể phá semantics count/pagination |

## Tham khảo

- [Eloquent mutators và casts](https://laravel.com/docs/13.x/eloquent-mutators)
- [Eloquent relationships và withAttributes](https://laravel.com/docs/13.x/eloquent-relationships)
- [Eloquent scopes](https://laravel.com/docs/13.x/eloquent#query-scopes)
- [Eloquent Model API](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/Model.html)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
