# Các API Laravel 13 ít được chú ý

> Đối chiếu Laravel Framework 13.x ngày 29-11-2026. Các API dưới đây có điều kiện sử dụng cụ thể; xác nhận version patch, driver, middleware stack và topology trước khi áp dụng.

## Resolve Eloquent model ngay từ Form Request

`model()`, `modelOrFail()` và `models()` đổi identifier trong input thành Eloquent model. Nếu không truyền class, helper suy ra class từ tên field theo convention; có thể cung cấp closure để scope query trước khi tìm:

```php
$project = $request->modelOrFail(
    'project_id',
    Project::class,
    fn (Builder $query) => $query->where('tenant_id', $request->user()->tenant_id),
);
```

Closure điều kiện được nhóm trước điều kiện ID. `model()` trả `null` khi thiếu/không thấy; `modelOrFail()` ném `ModelNotFoundException`; `models()` trả collection cho danh sách ID. Validate kiểu, kích thước và thứ tự ID trước khi gọi `models()`; helper không thay validation, policy hay database constraint. Tenant scope giúp tránh resolve record ngoài tenant, nhưng vẫn authorize hành động bằng policy. Nếu muốn trả 422 cho ID sai định dạng thay vì 404, validate trước khi resolve.

Typed input helpers gồm `integer()`, `float()`, `boolean()`, `string()`, `date()`, `enum()`/`enums()`, `uuid()`/`ulid()`, `interval()` và `collect()`. Với helper hỗ trợ, `strict: true` trả default khi input không đúng kiểu/giá trị mong đợi; chế độ mặc định có thể cast như `"abc"` thành `0`. Strict parsing vẫn không kiểm tra range, business rule hay tạo validation error; dùng Validator/Form Request khi client cần nhận 422. Một số date/interval parse helper ném `InvalidArgumentException` với giá trị hiện diện nhưng không hợp lệ.

```php
$perPage = $request->integer('per_page', 20, strict: true);
$archived = $request->boolean('archived', default: false, strict: true);
```

## HTTP QUERY route

```php
Route::query('/catalog/search', SearchCatalogController::class)
    ->middleware(['auth', 'throttle:search']);
```

`Route::query()` đăng ký HTTP `QUERY`, phù hợp protocol cho tiêu chí đọc nằm trong request body. Method này chưa được mọi client, proxy, cache và tooling xử lý đồng nhất; payload lớn cũng không tự làm truy vấn nhanh hơn. Web middleware vẫn áp CSRF cho QUERY. `Route::any()` cũng match QUERY nên route rộng cần review. Quyết định method dựa interoperability, cache semantics và API contract, không vì muốn tránh giới hạn GET.

## Markdown content negotiation

```php
if ($request->wantsMarkdown()) {
    return response()->markdown($article->markdown, 200, ['Vary' => 'Accept']);
}

return response()->view('articles.show', ['article' => $article]);
```

`wantsMarkdown()` kiểm tra `text/markdown` là định dạng được ưu tiên nhất; `acceptsMarkdown()` chỉ hỏi định dạng có nằm trong danh sách chấp nhận hay không. Response factory đặt content type `text/markdown` và nhận status/headers. Khi cùng URL trả nhiều representation, `Vary: Accept` giúp cache phân biệt; vẫn cấu hình cache policy đúng với dữ liệu nhạy cảm. Negotiation không cấp quyền. Markdown thô không tự thành HTML an toàn; nếu chuyển đổi sang HTML, sanitize ở đúng boundary.

## JSON:API Resources và model discovery

Laravel 13 có `JsonApiResource` để tạo document theo JSON:API (`application/vnd.api+json`). Tạo resource bằng Artisan:

```shell
php artisan make:resource PostResource --json-api
```

Ví dụ resource khai báo rõ field công khai và relationship:

```php
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class PostResource extends JsonApiResource
{
    public $attributes = ['title', 'body', 'created_at'];

    public $relationships = [
        'author' => UserResource::class,
    ];
}
```

```php
return $post->toResource();
```

`toResource()` và `toResourceCollection()` dò resource theo convention; truyền class tường minh hoặc dùng `#[UseResource]` khi convention không phù hợp. JSON:API hỗ trợ `?include=author,comments`, nested include, sparse fieldsets như `fields[posts]=title,created_at` và resource type/id có thể tùy chỉnh qua `toType()`/`toId()`. Có thể giới hạn độ sâu include bằng `JsonApiResource::maxRelationshipDepth(3)`.

Chỉ đưa relationship vào allowlist khi thực sự muốn client include được; eager-load theo include để tránh N+1 và giới hạn độ sâu để tránh query/response phình lớn. `includePreviouslyLoadedRelationships()` có thể xuất mọi relation đã eager-load bất kể client yêu cầu, nên dùng cẩn trọng. Resource serialization không tự triển khai filter/sort JSON:API, không authorize field/relationship và không thay policy. Hãy kiểm tra schema compatibility như một phần API versioning.

## Gia hạn TTL mà không đọc rồi ghi lại: `Cache::touch`

```php
$extended = Cache::touch('report:42', now()->addMinutes(10));

if (! $extended) {
    // Key không tồn tại hoặc store không gia hạn thành công.
}
```

`touch()` giữ nguyên value và gia hạn expiration; nhận số giây, `DateInterval` hoặc `DateTimeInterface`, trả `true` khi gia hạn thành công và `false` nếu key không tồn tại. Nó không tạo cache entry mới. So với `get()` + `put()`, không cần lấy payload về application rồi ghi lại; so với `remember()`, không tính lại value khi miss. Custom cache store phải triển khai `touch` theo contract Laravel 13; xác minh driver cụ thể trước khi dựa vào TTL semantics.

## Schedule nhiều node: default single-server

```php
Schedule::alwaysOnOneServer();

Schedule::command('billing:reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
```

`alwaysOnOneServer()` áp `onOneServer()` cho scheduled task đủ điều kiện được định nghĩa sau đó; closure không tên không tham gia vì thiếu identity ổn định. Nó tránh nhiều scheduler host cùng enqueue/chạy task, còn `withoutOverlapping()` ngăn cùng task overlap. Cả hai cần shared lock-capable cache; chúng không thay idempotency, retry hoặc recovery của side effect. Đặt default trước các task cần áp dụng và kiểm tra lock expiry khi task có thể chạy lâu.

## OLAP workload trên Vitess/PlanetScale

```php
$totals = DB::connection('mysql')->olap(fn ($connection) =>
    $connection->table('orders')
        ->selectRaw('customer_id, sum(total) as total')
        ->groupBy('customer_id')
        ->get()
);
```

MySQL connection có `isVitess()` để nhận diện Vitess/PlanetScale. `olap()` chuyển workload cho cả read/write connections trong callback rồi khôi phục OLTP kể cả khi callback ném exception; trên MySQL không dùng Vitess callback chạy bình thường và không đổi workload. Đây không phải switch sang replica, không tự tối ưu query, và không làm query phân tích phù hợp với latency của request. Dùng trên connection/topology hỗ trợ, thường đặt báo cáo nặng vào queue hoặc read path riêng.

## Checklist khi đưa API mới vào production

- Xác minh method/namespace tồn tại trong version đã khóa ở `composer.lock`; nhánh docs `13.x` là rolling.
- Với request helper: tách parse/cast, validation, authorization và persistence allowlist.
- Với HTTP/output: ghi method, status, headers, cache, CSRF và content negotiation.
- Với cache/scheduler/database: xác minh driver, atomicity, consistency, lock topology và hành vi khi process chết.
- Với JSON:API: kiểm tra field/relationship exposure, eager loading, include depth và compatibility.
- Viết integration check trên driver/provider mục tiêu; fake không chứng minh production store hoạt động.

## Nguồn chính thức

- [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)
- [Requests](https://laravel.com/docs/13.x/requests)
- [Routing](https://laravel.com/docs/13.x/routing)
- [CSRF protection](https://laravel.com/docs/13.x/csrf)
- [Responses](https://laravel.com/docs/13.x/responses)
- [JSON:API Resources](https://laravel.com/docs/13.x/eloquent-resources)
- [Cache](https://laravel.com/docs/13.x/cache)
- [Database: Vitess OLAP](https://laravel.com/docs/13.x/database#running-analytical-queries-on-vitess)
- [Task Scheduling](https://laravel.com/docs/13.x/scheduling)
