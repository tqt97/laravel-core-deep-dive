# Authorization, route middleware và request limits

> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · Ví dụ chưa chạy trong ứng dụng của repo. Authentication xác định principal; authorization quyết định quyền trên ability/resource.

## Gate và Policy

| API | Kết quả | Khi nào dùng |
| --- | --- | --- |
| `Gate::allows($ability, $arguments)` | Boolean | Hiển thị/ẩn UI hoặc nhánh không ném exception |
| `Gate::denies(...)` | Boolean ngược | Nhánh từ chối tường minh |
| `Gate::authorize(...)` | Tiếp tục hoặc ném `AuthorizationException` → HTTP 403 | Boundary phải chặn thao tác |
| `Gate::inspect(...)` | `Illuminate\Auth\Access\Response` | Cần message/status chi tiết từ policy/gate |
| `Gate::any([...], $arguments)` | True nếu một ability được phép | Quyền tổng hợp; cân nhắc không làm rule khó hiểu |
| `Gate::allowIf()` / `denyIf()` | Inline check, ném khi thất bại | Check cục bộ đơn giản; không chạy `before`/`after` hooks |
| `Gate::forUser($user)` | Gate gắn với principal cụ thể | CLI/job/admin tool cần authorize actor tường minh |
| `$user->can(...)` / `cannot(...)` | Boolean | Dùng trong app/presentation; vẫn cần chặn server-side |
| `Response::denyAsNotFound()` | Deny với status 404 | Che sự tồn tại của resource khi chính sách yêu cầu |
| `Response::denyWithStatus($status)` | Deny với status tùy chỉnh | Dùng có chủ đích; status không nên thay semantics chuẩn tùy tiện |

Policy gom quyền theo model/resource; Gate phù hợp ability không gắn một model. `Gate::allows()` chỉ trả boolean; muốn message/status hoặc exception dùng `inspect()`/`authorize()`. Policy `before()` có thể mở quyền rộng và không phải lúc nào cũng chạy nếu method ability không tồn tại.

```php
Gate::authorize('update', [$post, $tenant]);
```

Trong policy, kiểm tra owner/tenant, trạng thái hiện tại và hành động cụ thể. Scope truy vấn theo tenant cũng cần thiết để list/show không rò resource; authorization ở một nút không bảo vệ endpoint khác tự động.

## Route middleware và Laravel 13 attributes

| API | Tác dụng | Giới hạn |
| --- | --- | --- |
| `->middleware('auth')` | Yêu cầu principal đã xác thực | Không có resource-level authorization |
| `->middleware('can:update,post')` / `->can('update', 'post')` | Gọi ability/policy trước controller | Route param/binding phải đúng tên và scope |
| `->middleware('throttle:uploads')` | Áp named rate limiter | Driver/cache phải hợp topology |
| `->middleware('signed')` | Xác nhận chữ ký URL | Không chứng minh quyền hiện tại hoặc chặn replay tự động |
| `#[Middleware('auth')]` | Khai báo middleware trên controller/action (Laravel 13) | Xác minh thứ tự, alias/exclusion và hỗ trợ version |
| `#[Authorize('update', 'post')]` | Gắn policy authorization vào action (Laravel 13) | Không thay policy và tenant scope đúng |

Laravel 13 attributes giảm cấu hình rời rạc nhưng route vẫn là public contract; rà middleware đã resolve bằng route:list/HTTP tests.

### Cấu hình middleware trong `bootstrap/app.php`

Laravel 11+ skeleton cấu hình HTTP pipeline qua `withMiddleware()`; đây là API thường cần khi thêm cross-cutting policy hoặc tích hợp package:

```php
use App\Http\Middleware\AddRequestId;
use App\Http\Middleware\EnsureTenantIsResolved;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->append(AddRequestId::class); // global stack, chạy mọi request

    $middleware->alias([
        'tenant.ready' => EnsureTenantIsResolved::class,
    ]);

    $middleware->appendToGroup('api', EnsureTenantIsResolved::class);

    $middleware->prependToPriorityList(
        before: SubstituteBindings::class,
        prepend: EnsureTenantIsResolved::class,
    );
})
```

- `append`/`prepend`/`insertBefore`/`insertAfter` thay đổi **global middleware stack**; không dùng global chỉ vì tiện nếu concern chỉ áp cho một nhóm route.
- `alias` đặt tên ngắn cho class để route gắn middleware; tham số middleware (`role:editor,moderator`) tới sau `$next` trong `handle`.
- `appendToGroup`/`prependToGroup`/`removeFromGroup` hoặc `web([...])`/`api([...])` chỉnh group mặc định mà không phải khai báo lại toàn bộ route.
- Middleware được liệt kê trên route/group có thứ tự khai báo, nhưng **priority list** có thể sắp lại. Ưu tiên `prependToPriorityList`/`appendToPriorityList` tương đối với class framework cụ thể; tránh `priority([...])` nếu không cần thay cả danh sách mặc định.
- `Route::withoutMiddleware()` chỉ bỏ route middleware; không thể vô hiệu hóa global middleware. Exclusion của auth/CSRF là security-sensitive, phải có lý do rõ và test route đó thực sự không còn bảo vệ nào cần thiết.

Thứ tự có nghĩa nghiệp vụ: middleware chuẩn bị locale/default route values có thể phải chạy trước `SubstituteBindings`; authorization theo model thường cần binding hoàn tất. Không sửa priority để “fix” một case mà chưa trace thứ tự cuối cùng.

### Terminable middleware và ranh giới sau response

Middleware có thể có `terminate(Request $request, Response $response)` để làm công việc sau khi response đã được gửi (trong môi trường FastCGI). Laravel có thể resolve **instance mới** khi gọi `terminate`; đừng dựa vào property được gán trong `handle()` để truyền state, trừ khi lifecycle/instance được thiết kế rõ. Dùng queue/outbox cho công việc cần retry/durability; terminable middleware không phải job queue và không chạy sau khi process chết.

Closure middleware và controller middleware attributes tiện cho logic ngắn, nhưng class middleware dễ cấu hình alias, priority, test và tái sử dụng hơn. Với resource controller, `middlewareFor()`/`withoutMiddlewareFor()` có thể áp dụng theo action; vẫn xác minh danh sách route sau khi expand resource.

Laravel 13 cũng hỗ trợ HTTP `QUERY`:

```php
Route::query('/products/search', SearchProductsController::class)
    ->middleware(['auth', 'throttle:search']);
```

`QUERY` có thể mang tiêu chí đọc trong body khi query string không phù hợp; middleware web vẫn áp CSRF verification. Kiểm tra khả năng của reverse proxy, CDN, client và OpenAPI tooling trước khi chọn method này; không dùng nó để né caching, CSRF hoặc rate limit. `Route::any()` cũng khớp `QUERY`, nên review các route rộng.

### Route metadata trên Laravel 13

`Route::metadata([...])` lưu metadata có cấu trúc trên route; metadata group được merge đệ quy vào route con, route con có thể override key cụ thể, và metadata tương thích route cache:

```php
Route::metadata(['ui' => ['section' => 'reports'], 'audit' => true])
    ->prefix('admin')
    ->group(function () {
        Route::get('/reports', ReportController::class)
            ->metadata(['ui' => ['icon' => 'chart']]);
    });

$metadata = $request->route()?->metadata();
```

Dùng cho metadata mô tả/tooling như UI, SEO hoặc feature annotation. Nó không tự enforce middleware, authorization hay tenant scope; tuyệt đối không xem `metadata['permission']` là access control nếu không có code thực thi riêng. Đặt giá trị tĩnh/cache-safe, không lưu request-specific state hoặc secret.

## Signed URLs

| API | Ý nghĩa |
| --- | --- |
| `URL::signedRoute($name, $parameters)` | Tạo URL có chữ ký, thường không hết hạn |
| `URL::temporarySignedRoute($name, $expiration, $parameters)` | Chữ ký có hạn sử dụng |
| Middleware `signed` | Từ chối URL có signature không hợp lệ |
| `$request->hasValidSignature()` | Kiểm tra chữ ký ở code |
| `$request->hasValidSignatureWhileIgnoring([...])` | Bỏ qua query keys có thể thay đổi theo quy định |

Signed URL bảo vệ integrity của URL, không ẩn URL khỏi người nhận, không tự authorize user và có thể bị chuyển tiếp cho người khác trước khi hết hạn. Dùng expiry ngắn, HTTPS, scope resource rõ và thiết kế chống replay nếu hành động có side effect.

Chỉ dùng `hasValidSignatureWhileIgnoring()` cho query key không ảnh hưởng quyền/hành động (ví dụ analytics metadata). Các key bị bỏ qua không được bảo vệ bởi chữ ký; tuyệt đối không ignore `redirect`, resource ID, amount, action hay bất kỳ input nào làm thay đổi đích/hệ quả nghiệp vụ.

Chữ ký không bao phủ form/JSON body. Nếu endpoint signed đọc giá trị như email/recipient từ URL, lấy bằng `$request->query('email')`; `input()`, `all()` hoặc dynamic property có thể nhận giá trị body chưa ký và cho body ghi đè query. Tốt nhất signed action dùng route params/query đã ký làm nguồn duy nhất cho các tham số quyết định hành động.

```php
Gate::authorize('download', $document);

$url = URL::temporarySignedRoute(
    'documents.download',
    now()->addMinutes(5),
    ['document' => $document->getKey()],
);
```

Route đích vẫn nên bind/scope lại document và áp rule cần thiết nếu link không phải bearer capability. Với signed download chủ ý cho guest, coi URL là credential tạm thời: expiry ngắn, không log query string và tránh cho endpoint sửa/xóa dữ liệu chỉ nhờ chữ ký.

### `Uri` API cho URL có cấu trúc

Laravel 13 có `Illuminate\Support\Uri` immutable để đọc/sửa component và query string mà không tự nối chuỗi:

```php
use Illuminate\Support\Uri;

$uri = Uri::of('https://catalog.example.test/search?sort=price')
    ->withQuery(['page' => 2]) // merge query hiện có
    ->pushOntoQuery('tag', 'laravel')
    ->withoutQuery('debug');

$url = (string) $uri;
```

`withQuery()` merge mặc định; `withQueryIfMissing()` chỉ thêm key còn thiếu; `replaceQuery()` thay toàn bộ query; `withoutQuery()` xóa key; `pushOntoQuery()` thêm phần tử vào query value dạng list. Mỗi method trả URI mới, nên gán lại kết quả. URI builder chỉ giải quyết encode/compose; nếu host/scheme đến từ user input, vẫn cần allowlist để chặn open redirect/SSRF. Signed URL phải được tạo sau cùng vì đổi path/query sau khi ký sẽ làm signature invalid.

## Rate limiter HTTP

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('password-reset', function (Request $request) {
    $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

    return [
        Limit::perMinute(5)->by('actor:'.$key),
        Limit::perHour(20)->by('destination:'.strtolower((string) $request->input('email'))),
    ];
});
```

Gắn `throttle:password-reset` vào route. Nhiều Limit trong array đều phải được thỏa mãn. Tạo key tránh PII thô trong cache/log (hash email nếu cần); IP có thể sai sau proxy nếu trusted proxy không cấu hình. Store phải shared/atomic cho nhiều node nếu cần giới hạn toàn cụm.

Chỉ trust proxy IP/range thực tế đang đứng trước app và bảo đảm edge proxy ghi đè forwarded headers từ client; nếu Laravel tin header do client tự gửi, key limiter theo `$request->ip()` có thể bị xoay/giả mạo để né quota. Không dùng `trustProxies(at: '*')` nếu đường vào app cho phép bypass proxy hoặc header không được chuẩn hóa ở edge.

| API | Khi nào hữu ích | Lưu ý |
| --- | --- | --- |
| `Limit::perSecond/perMinute/perHour/perDay($n)` | Fixed window theo khoảng thời gian | Hiểu boundary/reset semantics và quota |
| `->by($key)` | Tách bucket theo actor/resource/IP | Key phải ổn định và không lộ secret |
| `->response($callback)` | Tùy response khi vượt quota | Giữ 429 contract và `Retry-After` nếu client cần |
| `->after($callback)` | Chỉ tính một số response theo kết quả | Dùng cho abuse metric như 404 enumeration; cẩn thận policy |
| `RateLimiter::tooManyAttempts`, `increment`, `availableIn` | Dùng limiter ngoài middleware | Với concurrent hits, ưu tiên atomic `increment` store và tránh check-then-increment race |

Rate limiting không thay captcha, fraud detection, password policy hay quota business. Kết hợp per-actor/per-IP/per-destination và downstream budget theo rủi ro.

Với bearer API, IP-only quota dễ chặn nhầm NAT/shared office và dễ bị xoay qua proxy/botnet. Dùng nhiều bucket đồng thời: per authenticated user/client, per token hoặc credential record, và per IP cho abuse signal; issuance/login/reset vẫn cần per-IP và per-destination. Key theo token record ID hoặc HMAC/hash ổn định, không lưu raw bearer token vào cache key/log. Token abilities giới hạn **phạm vi hành động**, rate limit giới hạn **tốc độ sử dụng** — cần cả hai khi endpoint tốn tài nguyên.

## Route binding, scope và 404/403

- Implicit binding giải route parameter thành model; missing thường là 404 trước controller.
- Scoped nested binding giới hạn child resource theo parent; vẫn kiểm tra tenant/authorization policy.
- Soft-deleted models và custom route key làm lookup khác mặc định.
- `denyAsNotFound()` có thể che existence, nhưng log/audit nội bộ vẫn cần lý do denial mà không lộ cho caller.
- `Route::whereNumber()`/`whereUuid()` giới hạn syntax, không phải quyền.

Khi cần ép scope ngay cả khi route key không khai báo rõ, dùng `scopeBindings()`:

```php
Route::get('/accounts/{account}/invoices/{invoice}', [InvoiceController::class, 'show'])
    ->scopeBindings()
    ->middleware(['auth', 'can:view,invoice']);
```

Laravel sẽ resolve invoice qua quan hệ child tương ứng của account, tránh chấp nhận ID invoice thuộc account khác. Quan hệ cần theo đúng convention hoặc tùy biến child binding; policy vẫn phải kiểm tra actor/tenant và quyền xem.

Implicit binding mặc định bỏ qua soft-deleted model. Với chức năng khôi phục, bật `withTrashed()` trên đúng route và vẫn authorize ability `restore`:

```php
Route::patch('/posts/{post}/restore', [PostController::class, 'restore'])
    ->withTrashed()
    ->middleware(['auth', 'can:restore,post']);
```

Tránh bật `withTrashed()` trên cả resource registration nếu chỉ action restore cần truy cập row đã xóa; binding thành công chỉ chứng minh row được tìm thấy, không cấp quyền xem/khôi phục.

## Mẫu kiểm thử

- Guest, authenticated non-owner, owner, tenant khác và admin; test cả show/list/update/delete/export.
- Signed URL hợp lệ, hết hạn, signature bị sửa và query key được ignore.
- Rate limiter: key isolation, 429, bucket tenant/user/client/token/IP phù hợp và shared cache configuration; không log raw credential.
- Controller attributes: xác minh middleware/authorize trước handler; không chỉ assert class metadata.

## Tài liệu tham khảo

- [Authorization](https://laravel.com/docs/13.x/authorization) · [Routing](https://laravel.com/docs/13.x/routing) · [Middleware](https://laravel.com/docs/13.x/middleware) · [Controller middleware](https://laravel.com/docs/13.x/controllers#middleware)
- [URL generation và signed URLs](https://laravel.com/docs/13.x/urls#signed-urls) · [Rate limiting](https://laravel.com/docs/13.x/rate-limiting)
- [Signed URL và giá trị body không được ký](https://laravel.com/docs/13.x/urls#validating-signed-route-requests) · [Scoped route bindings](https://laravel.com/docs/13.x/routing#custom-keys-and-scoping)
- [Implicit binding và soft-deleted models](https://laravel.com/docs/13.x/routing#soft-deleted-models)
- [Laravel URI API](https://laravel.com/docs/13.x/urls#fluent-uri-objects)
- [Route metadata, group merge và route cache](https://laravel.com/framework/docs/changelog?page=4)
- Mã nguồn: `Illuminate\Auth\Access\Gate`, `Illuminate\Auth\Access\Response`, `Illuminate\Routing\Middleware\ValidateSignature`, `Illuminate\Routing\Middleware\ThrottleRequests`.
