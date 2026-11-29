# Eloquent: casts, accessors, scopes và query hooks

> Tham chiếu Laravel 13.x, đối chiếu docs chính thức ngày 29-11-2026. Các ví dụ chưa chạy; casts không thay input validation, encryption key management hay database constraints.

## 1. Attribute casts: biểu diễn dữ liệu khi đọc/ghi

```php
protected function casts(): array
{
    return [
        'metadata' => 'array',
        'status' => OrderStatus::class,
        'is_enabled' => 'boolean',
        'secret_note' => 'encrypted',
        'placed_at' => 'immutable_datetime',
    ];
}
```

| Cast | Giá trị trong PHP | Lưu ý |
| --- | --- | --- |
| `array` / `AsArrayObject` | Mảng hoặc object mutable | JSON encode/decode; schema và validation vẫn do app/DB đảm nhiệm |
| `boolean`, `integer`, `decimal:2` | Scalar chuyển kiểu | `decimal` thường trả string để giữ scale; kiểm tra precision tiền tệ |
| `date`, `datetime`, `immutable_datetime` | Carbon date object | Timezone/serialization cần nhất quán; ưu tiên UTC trong storage |
| `Enum::class` | Enum case | DB value phải map đúng backed value; dữ liệu cũ không hợp lệ có thể gây lỗi khi đọc |
| `encrypted` / `encrypted:array` | Plain value sau khi giải mã | Ciphertext dài hơn, không query/sort/index theo plaintext; key rotation cần kế hoạch |
| `AsCollection`, `AsEnumCollection` | Collection / collection enum | Chỉ dùng khi thao tác collection cần thiết; thiết kế JSON schema rõ |
| `hashed` | Hash khi gán | Không thể đọc lại plaintext; password chuyên biệt nên dùng `Hash::make`/`Hash::check` |
| `AsVector::class` (Laravel 13) | Vector DB thành `array<float>`; nhận array/`Arrayable` khi gán | PostgreSQL `pgvector` hoặc MariaDB 11.7+; chiều vector phải khớp column/index/model |

### Nullable JSON casts: JSON `null` và SQL `NULL`

`AsCollection::class` / `AsArrayObject::class` giữ behavior cũ khi gán `null`: có thể lưu JSON document `null`, không phải SQL `NULL`. Laravel 13 cho phép chọn native SQL null bằng factory method:

```php
protected function casts(): array
{
    return [
        'options' => AsCollection::nullable(),
        'metadata' => AsArrayObject::nullable(),
    ];
}
```

Khác biệt quan trọng khi `whereNull()`, unique/partial index và query JSON. Chọn representation nhất quán cho model và kiểm kê dữ liệu cũ trước khi đổi cast; đổi code không tự migrate JSON text `null` thành SQL NULL.

Casts không validate input. Khi bulk update bằng Query Builder, Eloquent casts/mutators không chạy giống gán attribute rồi `save()`. Nếu cast enum/ciphertext phải được áp dụng, dùng model path hoặc tạo payload đã encode tường minh.

### Vector cast `AsVector`

```php
use Illuminate\Database\Eloquent\Casts\AsVector;

protected function casts(): array
{
    return ['embedding' => AsVector::class];
}
```

Cast đọc vector column thành array số thực và chấp nhận array hoặc `Arrayable` khi gán. Nó chỉ chuyển representation; không validate dimension, model embedding, normalize vector hay bảo đảm index/metric phù hợp. Khớp dimension ở migration, embedding provider và query; với MariaDB, dùng framework patch mới để có vector binding semantics đã sửa.

## 2. Accessor và mutator với `Attribute`

```php
use Illuminate\Database\Eloquent\Casts\Attribute;

protected function displayName(): Attribute
{
    return Attribute::make(
        get: fn (string $value) => trim($value),
        set: fn (string $value) => trim($value),
    );
}
```

- Accessor đổi cách đọc attribute; mutator đổi cách gán/lưu.
- Accessor tính từ nhiều cột phải bảo đảm các cột đó đã select; query chỉ lấy `id` có thể làm accessor trả dữ liệu sai.
- Accessor có thể được cache cho object/value object; đừng trả mutable object mà không hiểu cache/sync behavior.
- Đừng thêm query DB trong accessor: serialize nhiều model sẽ biến accessor thành N+1 khó thấy.
- Trường hợp một attribute dẫn xuất không nên persisted, cân nhắc `$appends`/Resource tùy API contract; không expose tự động dữ liệu nhạy cảm.

## 3. Query-time casts

```php
$events = Event::query()
    ->select(['id', 'payload_json'])
    ->withCasts(['payload_json' => 'array'])
    ->get();
```

`withCasts` áp cast tạm trên query result khi schema legacy/cột expression chưa có model cast ổn định. Đây là cách diễn giải giá trị lúc đọc, không đổi database type hay validation write. Dùng model-level cast nếu đó là semantics cố định của field.

## 4. Local scopes và composable query

```php
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

#[Scope]
protected function visibleTo(Builder $query, User $actor): void
{
    $query->where('tenant_id', $actor->tenant_id)
        ->where('status', 'published');
}

$posts = Post::query()->visibleTo($actor)->latest()->paginate(20);
```

Local scope đóng gói predicate có thể compose; scope nên thêm query constraints và tránh thực thi query/side effect. Scope truyền actor rõ ràng giúp tránh phụ thuộc global auth state trong CLI/job. Với Laravel 13, `#[Scope]` đánh dấu method scope; đối chiếu version nếu hỗ trợ Laravel 12.

Scopes không phải authorization hoàn chỉnh. Endpoint vẫn cần policy; query phải áp scope trên mọi list/export/binding path. Tránh `orWhere` không nhóm vì scope/global condition có thể làm thay đổi logic Boolean.

## 5. Global scopes và bỏ scope có kiểm soát

Global scope tự thêm điều kiện vào mọi query của model; soft deletes là ví dụ phổ biến. Có thể bỏ scope:

```php
$allTenants = Post::withoutGlobalScope(TenantScope::class)->get();
$includingTrashed = Post::withTrashed()->get();
```

`withoutGlobalScope(s)` / `withoutGlobalScopes()` là escape hatch nguy hiểm nếu scope giữ tenant/security boundary. Bao trong service có quyền cao, authorize actor và giới hạn điều kiện rõ; đừng dựa global scope duy nhất để bảo vệ dữ liệu giữa tenant.

### Soft delete: restore và force delete

```php
$deleted = Post::onlyTrashed()->whereKey($postId)->firstOrFail();
$deleted->restore();

$deleted->forceDelete(); // xóa hẳn, không thể khôi phục bằng restore()
```

`withTrashed()` gồm cả row đã xóa mềm; `onlyTrashed()` chỉ lấy chúng. `restore()` đưa row về trạng thái active và phát model lifecycle phù hợp. `forceDelete()`/`forceDestroy()` là thao tác destructive; authorize riêng, audit nếu cần và tránh expose qua mass assignment.

Khi cần “tìm hoặc tạo, đồng thời khôi phục nếu đang trashed”, scope cung cấp hai macro trên Eloquent Builder:

```php
$member = Member::query()->restoreOrCreate(
    ['account_id' => $accountId, 'email' => $email],
    ['name' => $name],
);

// Thử insert trước; nếu unique conflict thì truy vấn cả row đã soft-delete rồi restore.
$member = Member::query()->createOrRestore(
    ['account_id' => $accountId, 'email' => $email],
    ['name' => $name],
);
```

`restoreOrCreate()` đi theo hướng đọc trước (`withTrashed` + `firstOrCreate`); `createOrRestore()` thử tạo trước (`createOrFirst`) rồi xử lý unique conflict. Cả hai khôi phục model được tìm thấy. `values` dùng cho nhánh tạo; đừng kỳ vọng nó cập nhật các cột của model đã tồn tại/được restore. Đặt unique index đúng business key, vì macro không tự loại bỏ race hay thay thế chính sách xử lý bản ghi trùng.

`Prunable` gọi `prunable()` để chọn rows và xóa từng model theo lifecycle; `MassPrunable` xóa bulk, nhanh hơn nhưng không hydrate/phát event cho từng model. Scheduled pruning cần runbook, dry-run/retention policy và kiểm soát foreign keys.

## 6. Pending attributes qua relation scope

```php
public function drafts(): HasMany
{
    return $this->hasMany(Post::class)->withAttributes([
        'status' => 'draft',
    ]);
}

$draft = $user->drafts()->create(['title' => 'Bản nháp']);
```

`withAttributes` thêm điều kiện truy vấn tương ứng và điền các giá trị đó vào model tạo qua relation. Khác `where`: condition có thể trở thành default creation attributes. Không dùng như authorization; client vẫn không nên quyết định tenant/status hệ thống.

## 7. Mass assignment và strictness

```php
// Trong provider khi bootstrap (ví dụ strict ở local/test):
Model::shouldBeStrict(! app()->isProduction());

// Trong use case, chỉ đưa validated allowlist vào model:
$post->fill($request->safe()->only(['title', 'body']));
$post->save();
```

`$fillable`/`$guarded` quyết định mass assignment; `forceFill` bỏ qua guard và nên giới hạn ở code tin cậy. Strictness bật các guard như lazy-loading, access attribute thiếu và silently discarded attributes, hữu ích để lộ bug trong dev/test. Không nên bật máy móc trên production nếu exception handling/legacy model chưa sẵn sàng.

## 8. `afterQuery` và bước xử lý hậu truy vấn

Laravel 13 có query builder `afterQuery($callback)` để xử lý kết quả sau khi query trả về; callback nhận result và trả result tiếp. Dùng cho biến đổi kỹ thuật dùng lại, không đặt domain rule/authorization hoặc query bổ sung theo từng model trong hook.

```php
$posts = Post::query()
    ->afterQuery(fn ($posts) => $posts->filter(fn (Post $post) => $post->is_public))
    ->get();
```

Lọc trong `afterQuery` chạy sau query: database vẫn đọc các row bị loại, paginator/count/aggregate có thể không phản ánh collection đã biến đổi, và query semantics khó thấy khi đọc call-site. Ưu tiên `where` SQL cho điều kiện lọc; dùng hook chỉ khi thật sự cần post-processing.

## Chọn nhanh

| Ý định | API | Đừng nhầm với |
| --- | --- | --- |
| Ánh xạ DB scalar thành PHP value | Cast | Input validation hoặc DB constraint |
| Đổi representation khi đọc/gán | `Attribute::make` | Query/authorization |
| Tái sử dụng predicate có tham số | `#[Scope]` | Security boundary duy nhất |
| Áp điều kiện mặc định toàn model | Global scope | Tenant access control không thể bypass |
| Gán giá trị mặc định khi tạo qua relation | `withAttributes` | `where` chỉ lọc |
| Hậu xử lý query result | `afterQuery` | Database filtering/pagination semantics |

## Nguồn chính thức

- [Eloquent Mutators & Casting](https://laravel.com/docs/13.x/eloquent-mutators)
- [Eloquent local/global scopes và after-query callbacks](https://laravel.com/docs/13.x/eloquent#query-scopes)
- [Eloquent Relationships: `withAttributes`](https://laravel.com/docs/13.x/eloquent-relationships)
- [Laravel 13 SoftDeletes API](https://api.laravel.com/docs/13.x/Illuminate/Database/Eloquent/SoftDeletes.html)
