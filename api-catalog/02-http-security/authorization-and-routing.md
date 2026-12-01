# Authorization, route middleware và request limits

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Authorization phải được review theo chuỗi middleware → binding/scope → policy/gate → query/write; UUID hoặc signed URL không tự cấp quyền.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Gate và Policy](#gate-va-policy)
- [Route middleware và Laravel 13 attributes](#route-middleware-va-laravel-13-attributes)
- [Signed URLs](#signed-urls)
- [Rate limiter HTTP](#rate-limiter-http)
- [Route binding, scope và 404/403](#route-binding-scope-va-404403)
- [Mẫu kiểm thử](#mau-kiem-thu)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Gate::allows()` / `denies()` | Kiểm tra ability và trả boolean | Phù hợp nhánh UI; không tự ném 403 |
| `Gate::authorize()` / `inspect()` | Chặn request hoặc lấy lý do deny | `authorize()` ném `AuthorizationException`; `inspect()` giữ response detail |
| `Gate::forUser($user)` | Authorize actor tường minh | Hữu ích cho job/CLI/admin tool |
| `Policy` / `$user->can()` | Quyền gắn với model/resource | Vẫn cần scope query theo tenant |
| `->middleware('auth')` | Yêu cầu principal đăng nhập | Không kiểm tra quyền trên resource |
| `->middleware('can:update,post')` / `->can()` | Authorize route param trước controller | Binding và tên parameter phải khớp |
| `->middleware('signed')` | Xác nhận URL không bị sửa | Không ẩn URL, không tự cấp quyền, không chống replay |
| `URL::signedRoute()` / `temporarySignedRoute()` | Tạo URL có chữ ký | Temporary expiry là TTL, không thay resource authorization |
| `scopeBindings()` | Nested binding theo parent | Ngăn resolve child ngoài parent scope |
| `RateLimiter::for()` / `throttle:` | Giới hạn request theo key | Store phải atomic và phù hợp nhiều node |
| `Response::denyAsNotFound()` | Trả 404 thay vì 403 để ẩn existence | Chỉ dùng khi threat model yêu cầu resource không thể đoán |
| `Route::whereNumber()` / `whereUuid()` | Giới hạn format route parameter | Không thay binding, authorization hoặc existence policy |

## Gate và Policy


#### `Gate::allows($ability, $arguments)`

```php
$allowed = Gate::allows('update', [$post, $tenant]);
// Output: true/false; không ném exception và không giữ policy message.
```

**Bản chất.** `Gate::allows()` trả boolean và bỏ qua message/code của `Response`; nó vẫn chạy ability/policy nhưng không tạo exception hay HTTP response. `false` không cho biết resource không tồn tại, bị cấm hay policy cố ý che bằng 404.

**Khi dùng.** Dùng khi cần boolean để chọn nhánh nhẹ; nếu cần message/code từ policy, dùng `inspect()` hoặc `authorize()` thay vì tự suy diễn từ false.

> [!NOTE]
> Dùng `allows()` cho quyết định nội bộ không cần lý do. Ở HTTP boundary, test riêng allowed/denied và status mong muốn; nếu caller cần message/code thì dùng `inspect()` thay vì tự map mọi `false` thành 403.

#### `Gate::denies(...)`

```php
$denied = Gate::denies('update', [$post, $tenant]);
// Output: true khi ability bị từ chối; là phép phủ định của allows().
```

**Bản chất.** `Gate::denies()` trả `true` khi ability bị từ chối và `false` khi được phép; nó không ném exception và không tự tạo HTTP response.

**Khi dùng.** Dùng khi flow có nhánh fallback rõ ràng, chẳng hạn bỏ qua một nút UI hoặc chọn provider khác. Không dùng `denies()` như một phép kiểm tra resource tồn tại; giữ response mapping ở controller/policy boundary.

> [!NOTE]
> `denies()` không phân biệt 403, 404 hay policy message. Nếu kết quả denial ảnh hưởng audit hoặc response contract, giữ `Response` bằng `inspect()` và ghi decision nội bộ thay vì chỉ lưu boolean.

#### `Gate::authorize(...)`

```php
Gate::authorize('update', [$post, $tenant]);
// Output: tiếp tục khi được phép; ném AuthorizationException khi bị từ chối.
```

**Bản chất.** `Gate::authorize()` ném `AuthorizationException` ngay khi ability bị từ chối; exception handler mới quyết định 403/JSON envelope. Nó không filter collection, khóa transaction hay thay thế tenant scope trong query.

**Khi dùng.** Dùng ở boundary phải chặn thao tác ngay; để exception handler giữ semantics 403 thay vì tự bắt mọi denial.

> [!NOTE]
> Gọi trước mutation hoặc serialize resource. Nếu bắt exception để trả response riêng, giữ nguyên audit/status contract; không biến mọi denial thành 404 chỉ để che lỗi mà không có policy chủ đích.

#### `Gate::inspect(...)`

```php
$decision = Gate::inspect('update', [$post, $tenant]);
$message = $decision->message();
// Output: Response chứa allowed/message/code để caller quyết định cách render.
```

**Bản chất.** `Gate::inspect()` trả `Illuminate\Auth\Access\Response`, giữ allowed/message/code từ policy mà không ném exception. Caller có thể dùng cùng decision cho UI, audit hoặc HTTP mapping.

**Khi dùng.** Dùng khi cần phân biệt `denyAsNotFound()`, status custom hoặc reason có thể hiển thị; message từ policy vẫn phải được xem là public-safe trước khi trả ra ngoài.

> [!NOTE]
> Test cả `allowed()`, `message()` và `status()`/code nếu policy dùng chúng. Đừng mặc định message nội bộ an toàn để đưa vào production response.

#### `Gate::any([...], $arguments)`

```php
$canManage = Gate::any(['update', 'delete'], [$post, $tenant]);
// Output: true nếu ít nhất một ability pass; false khi tất cả đều deny.
```

**Bản chất.** `Gate::any()` pass nếu ít nhất một ability pass; danh sách rộng có thể mở quyền ngoài dự kiến.

**Khi dùng.** Dùng cho quyền OR giữa vài ability độc lập, ví dụ `view-own` hoặc `view-admin`. Với resource list, `any()` chỉ quyết định actor có một quyền; query vẫn phải scope từng row/tenant.

> [!NOTE]
> `any()` dừng ở boolean OR và không cho biết ability nào đã pass. Nếu cần audit lý do hoặc cần scope theo từng ability, gọi policy/service riêng thay vì dùng một ability rộng.

#### `Gate::allowIf()`

```php
Gate::allowIf(fn (User $user): bool => $user->is_admin);
// Output: closure đúng thì tiếp tục; closure sai thì ném AuthorizationException.
```

**Bản chất.** `Gate::allowIf()` đánh giá closure inline và ném khi false; không phải policy method tái sử dụng.

**Khi dùng.** Dùng cho precondition đơn giản, local và không cần message/domain policy. Nếu điều kiện có tenant, ownership hoặc được dùng ở nhiều endpoint, chuyển thành Policy để tránh drift giữa các closure.

> [!NOTE]
> Closure inline khó được discover và dễ thiếu test context. Kiểm tra actor hiện tại, guard và side effect trước khi gọi; không nhét query hoặc mutation vào closure authorization.

#### `denyIf()`

```php
Gate::denyIf(fn (User $user): bool => ! $user->is_admin);
// Output: closure đúng thì ném AuthorizationException; false thì tiếp tục.
```

**Bản chất.** `denyIf()` là fail-fast guard: closure đúng sẽ ném `AuthorizationException`; không phải API lấy reason code.

**Khi dùng.** Dùng cho invariant cấm tuyệt đối ở boundary, như actor bị khóa hoặc route không được chạy. Nếu UI cần liệt kê lý do hoặc cho phép fallback, dùng `inspect()`/Policy thay vì ném ngay.

> [!NOTE]
> Khi closure trả `true`, `denyIf()` ném exception ngay và mọi dòng sau đó không được chạy; đặt nó trước query tốn phí hoặc mutation. Assert exception/status ở HTTP layer và test closure `false` vẫn cho flow hợp lệ đi tiếp.

#### `Gate::forUser($user)`

```php
$adminGate = Gate::forUser($admin);
$adminGate->authorize('view-admin-report', [$report]);
// Output: ability được đánh giá với $admin, không phải user hiện tại.
```

**Bản chất.** `Gate::forUser($user)` bind gate vào actor chỉ định; resource và tenant scope vẫn phải truyền riêng.

**Khi dùng.** Dùng trong job/CLI/admin tool khi actor cần được truyền tường minh thay vì lấy user hiện tại. Actor phải được resolve từ command authorization hoặc service identity, không nhận raw user ID từ payload rồi tin ngay.


> [!NOTE]
> `forUser()` chỉ đổi principal của Gate instance. Vẫn truyền đúng tenant/resource, và test tránh dùng `forUser()` để bỏ qua guard/policy của request hiện tại.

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

#### `$user->can()` và `cannot()`

```php
$canUpdate = $user->can('update', [$post, $tenant]);
$cannotDelete = $user->cannot('delete', [$post, $tenant]);
// Output: boolean theo actor được gọi; không tự tạo HTTP response hoặc scope collection query.
```

**Bản chất.** `$user->can()`/`cannot()` là proxy tới Gate cho actor cụ thể, tiện trong service/view nhưng vẫn là boolean decision. Nó không tự throw, không đổi query và không đảm bảo caller đang dùng đúng tenant/resource instance.

**Khi dùng.** Dùng để branch trong application/presentation khi đã có model và actor server-trusted. Ở mutation boundary cần fail-fast có thể dùng `authorize()`; với collection phải scope query trước rồi mới dùng policy cho action phù hợp.

> [!NOTE]
> Test `can`/`cannot` với actor khác tenant, model missing và policy `before()`. Không dùng boolean này để quyết định quyền duy nhất ở client-side hoặc để thay middleware trên endpoint.

Gate/policy vẫn cần giữ ở server boundary. Trong policy, kiểm tra owner/tenant, trạng thái hiện tại và hành động cụ thể. Scope truy vấn theo tenant cũng cần thiết để list/show không rò resource; authorization ở một nút không bảo vệ endpoint khác tự động.

Trong policy, kiểm tra owner/tenant, trạng thái hiện tại và hành động cụ thể. Scope truy vấn theo tenant cũng cần thiết để list/show không rò resource; authorization ở một nút không bảo vệ endpoint khác tự động.

## Route middleware và Laravel 13 attributes

Thứ tự middleware là một phần của contract: middleware chuẩn bị tenant/locale/default route values có thể phải chạy trước `SubstituteBindings`; authorization theo model thường cần binding hoàn tất. Hãy test thứ tự thực tế thay vì suy ra từ danh sách khai báo.



#### `->middleware('auth')`

```php
Route::get('/dashboard', DashboardController::class)
    ->middleware('auth');
// Output: guest bị challenge/redirect; authenticated request đi tiếp.
```

**Bản chất.** `auth` gọi guard đã cấu hình để resolve principal và dừng guest request; nó không kiểm tra ability, ownership, tenant hay trạng thái resource. Guard sai có thể làm route “đã có auth” nhưng xác thực bằng trust model khác dự kiến.


**Khi dùng.** Dùng làm lớp đầu tiên cho route cần đăng nhập. Chọn guard tường minh khi app có nhiều auth mode, rồi thêm `can`/Policy và query scope cho resource; test guest, wrong guard và authenticated-but-forbidden.

> [!NOTE]
> `auth` chỉ tạo authenticated boundary. Test tiếp resource không tồn tại, khác tenant và user hợp lệ nhưng bị cấm; nếu chỉ test guest, IDOR vẫn có thể lọt qua.

#### `->middleware('can:update,post')`

```php
Route::put('/posts/{post}', [PostController::class, 'update'])
    ->middleware(['auth', 'can:update,post']);
// Output: route binding post xong mới authorize update; deny dừng trước controller.
```

**Bản chất.** `can:update,post` lấy parameter `post` từ route sau binding rồi gọi policy/ability trước controller. Nếu binding không resolve đúng class hoặc tên parameter lệch, authorization có thể fail sai hoặc đánh giá nhầm object.


**Khi dùng.** Dùng cho mutation/resource action có một model route rõ ràng. Với collection, batch hoặc tenant query, vẫn authorize từng operation ở service/policy và không coi middleware này là query scope.

> [!NOTE]
> Test parameter name, custom key, missing model và cross-tenant model. `can` đúng vẫn không ngăn controller tự query thêm record ngoài scope.

#### `->can('update', 'post')`

```php
Route::put('/posts/{post}', [PostController::class, 'update'])
    ->can('update', 'post');
// Output: route metadata gọi ability update với route parameter post.
```

**Bản chất.** `Route::can()` khai báo authorization middleware/metadata cạnh route declaration; nó vẫn cần route binding và policy resolution, không tự thêm `where tenant_id` vào query collection.


**Khi dùng.** Dùng khi action có contract quyền ổn định và muốn route tự mô tả ability. Dùng middleware class/Policy trực tiếp khi cần điều kiện động, nhiều resource hoặc error mapping đặc thù.

> [!NOTE]
> `can()` không nhìn vào toàn bộ collection. Test cả route model và danh sách nhiều tenant; authorization của endpoint không tự bảo vệ các query phát sinh bên trong controller.

#### `->middleware('throttle:uploads')`

```php
Route::post('/uploads', UploadController::class)
    ->middleware('throttle:uploads');
// Output: vượt named limiter trả 429; request trong quota đi tiếp.
```

**Bản chất.** `throttle` chạy named rate limiter đã đăng ký, thường dựa trên key động và cache store. Nó giới hạn admission theo request nhưng không tự giới hạn chi phí của một request đã được chấp nhận.


**Khi dùng.** Dùng cho upload, login, export hoặc endpoint tốn tài nguyên; thiết kế key theo user/IP/tenant, chọn shared atomic store cho nhiều node và trả `Retry-After`/headers nhất quán.

> [!NOTE]
> Test burst đồng thời, guest/authenticated key, tenant isolation và cache outage. Rate limit không thay payload limit, timeout, authorization hay queue backpressure.

#### `->middleware('signed')`

```php
Route::get('/invoices/{invoice}/download', DownloadController::class)
    ->middleware('signed');
// Output: URL sai/hết hạn bị từ chối trước action; URL hợp lệ mới đi tiếp.
```

**Bản chất.** `signed` xác minh signature trên route/parameters và, nếu có, expiry; nó không bind URL với actor, không chống dùng lại và không ký body POST.


**Khi dùng.** Dùng cho download/verification link có thể chia sẻ trong thời gian ngắn. Với side effect hoặc resource riêng tư, thêm ownership check, nonce/consumption state và authorization ở action.

> [!NOTE]
> Test sửa query, sai host/scheme, hết hạn và replay cùng một URL. URL hợp lệ chỉ chứng minh integrity, không chứng minh người gọi hiện tại được quyền dùng resource.

#### `#[Middleware('auth')]`

```php
#[Middleware('auth')]
final class DashboardController
{
    public function __invoke(): Response
    {
        return response('dashboard');
    }
}
// Output: auth middleware được gắn bằng attribute lên handler.
```

**Bản chất.** `#[Middleware('auth')]` đưa alias middleware vào metadata của controller/action; route discovery phải nạp attribute và alias phải resolve đúng guard. Nó không tự thay middleware group hoặc policy của resource.


**Khi dùng.** Dùng khi auth requirement thuộc riêng handler và muốn đọc contract gần code. Test route sau discovery, guard name, group middleware và exclusion để biết thứ tự cuối cùng.

> [!NOTE]
> Attribute làm auth requirement gần handler nhưng có thể khó truy thứ tự với group middleware; kiểm tra `route:list`/HTTP test thay vì giả định annotation tự được áp.

#### `#[Authorize('update', 'post')]`

```php
#[Authorize('update', 'post')]
final class UpdatePostController
{
    public function __invoke(Post $post): Response
    {
        $post->update(['title' => 'Updated']);
        return response()->noContent();
    }
}
// Output: ability update được authorize trước khi action thực hiện.
```

**Bản chất.** `#[Authorize('update', 'post')]` mô tả ability và route parameter để framework gọi authorization; nó vẫn phụ thuộc binding `post`, policy method và actor guard. Attribute không tự thêm tenant predicate vào query.


**Khi dùng.** Dùng cho action có model parameter ổn định và muốn đặt authorization gần controller. Với nhiều model, condition động hoặc batch, dùng Policy/service explicit để dễ audit.

> [!NOTE]
> Test parameter name, custom binding, cross-tenant object và policy deny. Attribute pass chỉ chứng minh ability pass trên object đã resolve, không chứng minh collection/query an toàn.

#### `withMiddleware()`

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'tenant.ready' => EnsureTenantIsResolved::class,
    ]);
    $middleware->appendToGroup('api', EnsureTenantIsResolved::class);
});
// Output: alias/group được đăng ký trong bootstrap; phạm vi ảnh hưởng toàn app.
```

**Bản chất.** `withMiddleware()` cấu hình alias/group/priority ở bootstrap; phạm vi có thể là toàn ứng dụng.


**Khi dùng.** Dùng ở bootstrap để cấu hình alias/group/priority; review blast radius vì thay đổi có thể ảnh hưởng toàn app.

> [!NOTE]
> `withMiddleware()` tác động lúc bootstrap nên có thể đổi cả route không nằm trong feature đang sửa. Sau khi thêm alias/group/priority, kiểm tra `route:list`, guest/authenticated flow và thứ tự binding → authorization trên ít nhất một route đại diện mỗi group.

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
// Output: middleware được thêm vào global stack, alias/group và priority theo cấu hình ứng dụng.
```

**Bản chất.** `withMiddleware()` cấu hình HTTP pipeline ở cấp ứng dụng: global stack, alias, group và priority. Đây không phải nơi thay thế policy hoặc quyết định quyền cho từng resource; nó quyết định middleware nào có cơ hội thực thi và theo thứ tự nào.

**Khi dùng.** Dùng để đăng ký concern xuyên suốt như request ID, tenant resolution hoặc alias ổn định cho route. Khi thay đổi group/priority, kiểm tra lại binding, CSRF, authentication và các route cũ vì blast radius là toàn ứng dụng.

> [!WARNING]
> Một thay đổi priority có thể làm authorization chạy trước khi model binding hoàn tất hoặc làm tenant context bị thiếu. Kiểm thử thứ tự middleware thực tế bằng `route:list` và HTTP tests, không chỉ đọc cấu hình.

- `append`/`prepend`/`insertBefore`/`insertAfter` thay đổi **global middleware stack**; không dùng global chỉ vì tiện nếu concern chỉ áp cho một nhóm route.
- `alias` đặt tên ngắn cho class để route gắn middleware; tham số middleware (`role:editor,moderator`) tới sau `$next` trong `handle`.
- `appendToGroup`/`prependToGroup`/`removeFromGroup` hoặc `web([...])`/`api([...])` chỉnh group mặc định mà không phải khai báo lại toàn bộ route.
- Middleware được liệt kê trên route/group có thứ tự khai báo, nhưng **priority list** có thể sắp lại. Ưu tiên `prependToPriorityList`/`appendToPriorityList` tương đối với class framework cụ thể; tránh `priority([...])` nếu không cần thay cả danh sách mặc định.
- `Route::withoutMiddleware()` chỉ bỏ route middleware; không thể vô hiệu hóa global middleware. Exclusion của auth/CSRF là security-sensitive, phải có lý do rõ và test route đó thực sự không còn bảo vệ nào cần thiết.

Thứ tự có nghĩa nghiệp vụ: middleware chuẩn bị locale/default route values có thể phải chạy trước `SubstituteBindings`; authorization theo model thường cần binding hoàn tất. Không sửa priority để “fix” một case mà chưa trace thứ tự cuối cùng.

### Terminable middleware và ranh giới sau response

Middleware có thể có `terminate(Request $request, Response $response)` để làm công việc sau khi response đã được gửi (trong môi trường FastCGI). Laravel có thể resolve **instance mới** khi gọi `terminate`; đừng dựa vào property được gán trong `handle()` để truyền state, trừ khi lifecycle/instance được thiết kế rõ. Dùng queue/outbox cho công việc cần retry/durability; terminable middleware không phải job queue và không chạy sau khi process chết.

Closure middleware và controller middleware attributes tiện cho logic ngắn, nhưng class middleware dễ cấu hình alias, priority, test và tái sử dụng hơn. Với resource controller, `middlewareFor()`/`withoutMiddlewareFor()` có thể áp dụng theo action; vẫn xác minh danh sách route sau khi expand resource.

**Bản chất.** `terminate()` chạy sau khi response đã được gửi trong lifecycle của cùng process; đây là hook hậu response, không phải durable queue. Laravel có thể resolve instance mới, nên state gán trong `handle()` không phải contract truyền state an toàn.

**Khi dùng.** Dùng cho telemetry, cleanup nhẹ hoặc best-effort work không làm thay đổi kết quả nghiệp vụ. Payment, email bắt buộc, audit cần lưu bền vững và mọi side effect phải retry thì dùng queue/outbox.

> [!IMPORTANT]
> Process crash, worker restart hoặc deploy có thể làm việc trong `terminate()` bị mất. Nếu không chấp nhận mất dữ liệu, hãy ghi event/outbox trước khi response kết thúc rồi xử lý bất đồng bộ.

Laravel 13 cũng hỗ trợ HTTP `QUERY`:

```php
Route::query('/products/search', SearchProductsController::class)
    ->middleware(['auth', 'throttle:search']);
// Output: route nhận HTTP QUERY, đi qua auth và named rate limiter trước controller.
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
// Output: metadata gồm ui.section=reports, ui.icon=chart và audit=true sau merge.
```

**Bản chất.** `Route::metadata()` gắn dữ liệu mô tả vào route để code/tooling đọc; nó không tự chạy middleware, policy hoặc tenant check. Metadata route cache-safe vẫn chỉ là metadata nếu không có consumer thực thi.

**Khi dùng.** Dùng cho UI navigation, SEO, audit annotation hoặc generator cần đọc route contract. Nếu cần permission, hãy để middleware/policy enforce rồi chỉ dùng metadata để mô tả hoặc hiển thị.

> [!WARNING]
> Không coi `metadata['permission']` là access control. Test đường thực thi thật của middleware/policy; metadata không được chứa secret hoặc request-specific state vì route có thể được cache và chia sẻ.

Dùng cho metadata mô tả/tooling như UI, SEO hoặc feature annotation. Nó không tự enforce middleware, authorization hay tenant scope; tuyệt đối không xem `metadata['permission']` là access control nếu không có code thực thi riêng. Đặt giá trị tĩnh/cache-safe, không lưu request-specific state hoặc secret.

## Signed URLs


#### `URL::signedRoute($name, $parameters)`

```php
Gate::authorize('download', $document);

$url = URL::signedRoute(
    'documents.download',
    ['document' => $document->getKey()],
);
// Output: trả URL đã ký; thay đổi parameter làm signature không còn hợp lệ.
```

**Bản chất.** `signedRoute()` tạo URL có `signature` dựa trên route name/parameters và app key; nó bảo vệ integrity của URL nhưng không chứa session, actor hay one-time state.

**Khi dùng.** Dùng cho link bất biến như xác nhận/download khi không cần expiry hoặc muốn tự quản lý expiry. Resource riêng tư vẫn phải authorize sau middleware; nếu cần thời hạn dùng `temporarySignedRoute()`.

> [!NOTE]
> Signature bảo vệ integrity của URL chứ không che secret: query/route có thể nằm trong history, referrer và access log. Test copy URL sang tab khác, replay sau khi actor bị revoke và leak qua referrer; credential/PII không được đặt vào parameter.

#### `URL::temporarySignedRoute($name, $expiration, $parameters)`

```php
Gate::authorize('download', $document);

$url = URL::temporarySignedRoute(
    'documents.download',
    now()->addMinutes(5),
    ['document' => $document->getKey()],
);
// Output: policy pass tạo URL có expiry; route đích vẫn phải kiểm tra signature và resource policy.
// Output: trả URL có expiry; sau thời điểm đó signed middleware từ chối.
```

**Bản chất.** `temporarySignedRoute()` đưa thời điểm hết hạn vào signature để `signed` middleware kiểm tra; nó không lưu trạng thái đã dùng và không tự revoke một URL cụ thể.

**Khi dùng.** Dùng cho email verification, passwordless link hoặc download ngắn hạn. Nếu click phải dùng một lần, lưu nonce/consumed-at và invalidate ở domain layer sau khi signature hợp lệ.

> [!NOTE]
> Test đúng thời điểm `expires - 1s`, `expires` và `expires + 1s` với clock của app/proxy đồng bộ. TTL chỉ giới hạn thời gian dùng URL; nó không revoke URL đã phát và không thay rotation/revocation của credential.

#### `hasValidSignatureWhileIgnoring()`

```php
$isValid = $request->hasValidSignatureWhileIgnoring([
    'utm_source',
    'utm_campaign',
]);

abort_unless($isValid, 403);
// Output: true nếu chữ ký hợp lệ sau khi loại đúng hai key tracking khỏi phép kiểm.
```

**Bản chất.** `hasValidSignatureWhileIgnoring()` loại một số query key khỏi integrity proof; mọi key bị ignore đều có thể bị caller sửa mà signature vẫn hợp lệ.

**Khi dùng.** Chỉ ignore tracking metadata như `utm_*` hoặc analytics token. Nếu key ảnh hưởng resource, số tiền, action, tenant hoặc redirect, hãy để nó nằm trong chữ ký và validate server-side.

> [!NOTE]
> Viết regression test đổi từng key bị ignore và từng key được ký. Một danh sách ignore quá rộng biến signed URL thành allowlist giả.

#### `input()`

```php
$sort = $request->input('sort', 'created_at');
// Output: đọc value từ input bag hợp nhất; default `created_at` dùng khi key không tồn tại.
```

**Bản chất.** `input()` đọc từ input bag hợp nhất nên body/query có thể che khuất giả định về nguồn dữ liệu; nó không cho biết field đến từ route, JSON body hay query string.

**Khi dùng.** Dùng cho field client tùy chọn sau khi đã xác định source và validate. Với resource identity hoặc signed action, dùng `route()`/binding/query đã ký để body không thể đổi đối tượng được authorize.

> [!NOTE]
> Trong signed action, đừng để body/query key cùng tên ghi đè route parameter đã được ký. Đọc resource identity từ `route()` hoặc binding server-side, rồi mới dùng `input()` cho các option không quyết định đối tượng hay quyền.

#### `all()`

```php
$raw = $request->all();
// Output: raw merged input được trả về; mọi key client gửi đều có thể xuất hiện và chưa qua allowlist.
```

**Bản chất.** `all()` trả toàn bộ input đã merge, có thể gồm field không dự kiến, nested payload và key do client thêm. Nó không chạy validation, authorization hay mass-assignment filtering.

**Khi dùng.** Chỉ dùng để debug có kiểm soát hoặc đưa vào validator/factory đã định nghĩa schema. Khi ghi model, dùng `validated()`/`safe()` hoặc DTO allowlist và không log raw payload chứa secret.

> [!NOTE]
> `all()` có thể trộn query string, body và file theo input contract của request. Trước `update()` hãy dùng `safe()->only()`/DTO allowlist và test field dư như `is_admin`, `tenant_id`, nested key và file upload; raw array không phải authorization decision.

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
// Output: policy pass tạo URL có expiry; route đích vẫn phải kiểm tra signature và resource policy.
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
// Output: https://catalog.example.test/search?sort=price&page=2&tag=laravel
```

**Bản chất.** `Uri` là immutable URL value object; mỗi `withQuery()`/`replaceQuery()` trả instance mới và chỉ giải quyết compose/encode, không kiểm tra host an toàn hay authorization.

**Khi dùng.** Dùng khi cần compose query/path immutable thay vì nối chuỗi; allowlist scheme/host trước khi nhận URL từ user và ký URL sau cùng.

> [!NOTE]
> Sau khi ký, thay path/query phải làm verification fail; `Uri` chỉ giúp parse/build URL, không validate host trust. Test host lạ, scheme `file://`, redirect ngoài allowlist và URL có userinfo trước khi dùng value từ client.

`withQuery()` merge mặc định; `withQueryIfMissing()` chỉ thêm key còn thiếu; `replaceQuery()` thay toàn bộ query; `withoutQuery()` xóa key; `pushOntoQuery()` thêm phần tử vào query value dạng list. Mỗi method trả URI mới, nên gán lại kết quả. URI builder chỉ giải quyết encode/compose; nếu host/scheme đến từ user input, vẫn cần allowlist để chặn open redirect/SSRF. Signed URL phải được tạo sau cùng vì đổi path/query sau khi ký sẽ làm signature invalid.

## Rate limiter HTTP

#### `RateLimiter::for()` và `throttle:`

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
// Output: route dùng throttle:password-reset phải vượt cả bucket actor và destination mới nhận 429.
```

**Bản chất.** `RateLimiter::for()` đăng ký named limiter; mỗi `Limit` tạo một bucket riêng và nhiều bucket trong mảng được kiểm tra đồng thời. Middleware `throttle:name` biến kết quả đó thành admission decision/429, không phải business quota durable.

**Khi dùng.** Dùng bucket kết hợp actor, IP, tenant hoặc destination tùy abuse model; dùng shared atomic cache store khi chạy nhiều node. Với giới hạn theo nghiệp vụ dài hạn, ghi usage ở domain store riêng thay vì dựa duy nhất vào rate limiter.

> [!NOTE]
> Test boundary reset, concurrent hit, guest/authenticated key, proxy IP và `Retry-After`. Key phải ổn định nhưng không chứa raw email/token/PII nếu cache hoặc log có thể bị đọc.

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

Scoped nested binding resolve child qua quan hệ của parent để tránh nhận invoice thuộc account khác; relation convention/custom key phải đúng, và Policy vẫn phải kiểm tra actor/tenant.


#### `denyAsNotFound()`

```php
use Illuminate\Auth\Access\Response;

$decision = $invoice->account_id === $account->getKey()
    ? Response::allow()
    : Response::denyAsNotFound('Invoice is not visible.');
// Output: invoice không thuộc account được biểu diễn thành 404 thay vì 403.
```

**Bản chất.** `denyAsNotFound()` tạo authorization denial có status 404, giúp policy che sự tồn tại resource. Nó không biến record missing thành policy decision và không thay audit nội bộ.


**Khi dùng.** Dùng cho resource mà 403 sẽ tiết lộ ownership/existence, như invoice riêng tư. Giữ semantics nhất quán ở show/update/delete và xác định log nội bộ tương ứng.

> [!NOTE]
> 404 masking giảm enumeration nhưng có thể che bug policy nếu lạm dụng. Test missing record, wrong tenant, authenticated deny và audit event để phân biệt nội bộ.

#### `Route::whereNumber()`

```php
Route::get('/accounts/{account}/invoices/{invoice}', [InvoiceController::class, 'show'])
    ->whereNumber('invoice')
    ->scopeBindings()
    ->middleware(['auth', 'can:view,invoice']);
// Output: invoice chỉ được bind trong account scope rồi mới chạy authorization; child ở account khác không lọt vào controller.
// Output: invoice chỉ được bind trong account scope rồi mới chạy authorization.
// Output: route chỉ match khi segment invoice là số; binding/policy vẫn chạy sau đó.
```

**Bản chất.** `whereNumber()` chỉ giới hạn route segment theo numeric pattern trước binding/controller; nó không convert type, query database hay authorize actor.


**Khi dùng.** Dùng để loại input sai format sớm và tránh route collision. Sau đó vẫn resolve record, scope tenant và chạy Policy.

> [!NOTE]
> Test `/invoices/0012`, số âm, giá trị vượt giới hạn và route cạnh tranh để biết constraint nào match. `whereNumber()` chỉ lọc format segment; binding/existence và policy vẫn phải quyết định record có tồn tại và actor có quyền.

#### `whereUuid()`

```php
Route::get('/accounts/{account}/invoices/{invoice}', [InvoiceController::class, 'show'])
    ->whereUuid('invoice')
    ->scopeBindings()
    ->middleware(['auth', 'can:view,invoice']);
// Output: route chỉ match khi segment invoice đúng UUID format; UUID hợp lệ vẫn cần scope/policy.
```

**Bản chất.** `whereUuid()` kiểm tra syntax UUID trên URL segment; nó không kiểm tra version/ownership theo nghiệp vụ nếu route chỉ cần UUID tổng quát.


**Khi dùng.** Dùng để reject input sai trước implicit binding. Nếu UUID v4/v7 có ý nghĩa riêng, validate thêm domain constraint và vẫn scope theo parent/tenant.

> [!NOTE]
> Test uppercase/lowercase, malformed UUID, UUID hợp lệ khác tenant và binding missing. UUID khó đoán không phải authorization.

#### `scopeBindings()`

```php
Route::get('/accounts/{account}/invoices/{invoice}', [InvoiceController::class, 'show'])
    ->scopeBindings()
    ->middleware(['auth', 'can:view,invoice']);
// Output: child route được resolve trong parent scope; mismatch không chạy controller.
// Output: invoice chỉ được resolve trong account scope; child mismatch trở thành binding failure trước controller.
// Output: invoice chỉ được resolve trong account scope; child mismatch trở thành binding failure trước controller.
// Output: invoice chỉ được bind trong account scope rồi mới chạy authorization; child ở account khác không lọt vào controller.
// Output: child binding chỉ resolve trong relation của parent; mismatch thành 404.
```

**Bản chất.** `scopeBindings()` khiến implicit child binding tìm qua quan hệ của parent thay vì query child toàn cục; relation/key convention sai có thể biến request hợp lệ thành 404.


**Khi dùng.** Dùng cho nested resource có ownership parent-child rõ. Đảm bảo relation dùng đúng tenant scope, test custom key/soft delete và vẫn chạy Policy cho actor/action.

> [!NOTE]
> Scoped binding giảm IDOR ở parent-child lookup nhưng không thay authorization. Test child thuộc parent khác, parent khác tenant, custom key và route cache.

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
// Output: invoice chỉ được resolve trong account scope; child mismatch trở thành binding failure trước controller.
```


Implicit binding mặc định bỏ qua soft-deleted model. Với chức năng khôi phục, bật `withTrashed()` trên đúng route và vẫn authorize ability `restore`:

```php
Route::patch('/posts/{post}/restore', [PostController::class, 'restore'])
    ->withTrashed()
    ->middleware(['auth', 'can:restore,post']);
// Output: soft-deleted post được bind; user thiếu quyền bị chặn trước controller.
```

Tránh bật `withTrashed()` trên cả resource registration nếu chỉ action restore cần truy cập row đã xóa; binding thành công chỉ chứng minh row được tìm thấy, không cấp quyền xem/khôi phục.

## Mẫu kiểm thử

- Guest, authenticated non-owner, owner, tenant khác và admin; test cả show/list/update/delete/export.
- Signed URL hợp lệ, hết hạn, signature bị sửa và query key được ignore.
- Rate limiter: key isolation, 429, bucket tenant/user/client/token/IP phù hợp và shared cache configuration; không log raw credential.
- Controller attributes: xác minh middleware/authorize trước handler; không chỉ assert class metadata.

## Ví dụ trọng tâm

API này minh họa resource authorization trước serialization và tenant scope.

```php
$this->authorize('update', [$order, $tenant]);
return OrderResource::make($order);
// Output: policy pass mới cho phép serialize order; deny dừng trước khi lộ representation.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Gate::allows()` / `denies()` | Boolean branch | Mất message/status của policy response |
| `Gate::authorize()` | Fail-fast action boundary | Ném `AuthorizationException` khi deny |
| `Gate::inspect()` | Cần reason/status từ policy | Trả `Response`, caller tự render |
| `signed` / `scopeBindings()` | Integrity và parent-child lookup | Không API nào tự thay ownership/tenant policy |

## Lưu ý khi sử dụng

> [!WARNING]
> Review authorization theo chuỗi `middleware → binding/scope → policy/gate → query/write`. Bỏ qua một mắt xích có thể vẫn để lộ resource khác tenant dù route đã có `auth`, UUID hoặc signed URL.

## Tham khảo

- [Authorization](https://laravel.com/docs/13.x/authorization) · [Routing](https://laravel.com/docs/13.x/routing) · [Middleware](https://laravel.com/docs/13.x/middleware) · [Controller middleware](https://laravel.com/docs/13.x/controllers#middleware)
- [URL generation và signed URLs](https://laravel.com/docs/13.x/urls#signed-urls) · [Rate limiting](https://laravel.com/docs/13.x/rate-limiting)
- [Signed URL và giá trị body không được ký](https://laravel.com/docs/13.x/urls#validating-signed-route-requests) · [Scoped route bindings](https://laravel.com/docs/13.x/routing#custom-keys-and-scoping)
- [Implicit binding và soft-deleted models](https://laravel.com/docs/13.x/routing#soft-deleted-models)
- [Laravel URI API](https://laravel.com/docs/13.x/urls#fluent-uri-objects)
- [Route metadata, group merge và route cache](https://laravel.com/framework/docs/changelog?page=4)
- Mã nguồn: `Illuminate\Auth\Access\Gate`, `Illuminate\Auth\Access\Response`, `Illuminate\Routing\Middleware\ValidateSignature`, `Illuminate\Routing\Middleware\ThrottleRequests`.

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
