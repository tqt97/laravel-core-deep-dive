# Vòng đời request: từ entrypoint đến response

> Laravel 13.44.1 · PHP 8.3+ · Đối chiếu docs/source nhánh `13.x` ngày 29-11-2026 · Chưa chạy ứng dụng mẫu trong repo.

## Câu hỏi cần trả lời

Khi một request tới `public/index.php`, lúc nào application được tạo, lúc nào providers được đăng ký/boot, router chạy ở đâu, response đi ngược qua middleware ra sao, và việc gì xảy ra sau khi response được gửi?

Phân biệt ba lớp thời gian:

1. **Khởi tạo process/application**: nạp Composer, tạo application/container, cấu hình bootstrap.
2. **Xử lý request/command**: tạo request, bootstrap kernel nếu cần, dispatch middleware/router hoặc console command.
3. **Kết thúc lượt xử lý**: gửi response và gọi termination hooks; với worker sống lâu, process có thể tiếp tục nhận request/job khác.

## Luồng HTTP trên skeleton Laravel 13

```mermaid
sequenceDiagram
    participant W as Web server
    participant I as public/index.php
    participant C as Composer autoloader
    participant A as bootstrap/app.php
    participant App as Illuminate\Foundation\Application
    participant K as HTTP Kernel
    participant M as Middleware pipeline
    participant R as Router
    participant H as Route/controller
    W->>I: chuyển HTTP request
    I->>C: require vendor/autoload.php
    I->>A: require bootstrap/app.php
    A->>App: configure(...)->create()
    I->>App: handleRequest(Request::capture())
    App->>K: resolve HttpKernel contract
    K->>K: bootstrap environment/config/errors/providers
    K->>M: đưa Request vào pipeline
    M->>R: middleware gọi next(request)
    R->>H: match route, resolve destination
    H-->>R: response/value
    R-->>M: chuẩn hóa thành Response
    M-->>K: unwind response qua middleware
    K-->>App: trả Response
    App->>W: response.send()
    App->>K: terminate(request, response)
```

Đây là bản đồ khái niệm, không khẳng định mọi bước chỉ chạy đúng một lần trên mọi runtime. Kernel/application có thể được tái sử dụng trong process dài hạn; middleware có thể short-circuit; exception có thể phát sinh ở nhiều đoạn; route cache thay đường nạp routes nhưng không thay contract HTTP.

## Các bước và trách nhiệm

### 1. Web server và `public/index.php`

Web server thường rewrite request không trỏ tới file tĩnh về front controller. `public/index.php` nạp Composer autoloader, lấy application từ `bootstrap/app.php`, rồi chuyển request đã capture cho application. Tập tin entrypoint nên mỏng: cấu hình hạ tầng web thuộc web server, còn chính sách ứng dụng ở bootstrap/config.

Không phải request nào cũng vào Laravel: file tĩnh có thể được web server phục vụ trực tiếp; reverse proxy/CDN có thể trả response trước ứng dụng.

### 2. Tạo application và cấu hình bootstrap

`Application::configure()` dựng application builder. Skeleton 13.x khai báo routing, middleware và exception behavior trong `bootstrap/app.php`, sau đó `create()` trả application. Application kế thừa container, vì vậy đây cũng là composition root cấp framework.

Đừng đồng nhất `bootstrap/app.php` với toàn bộ quá trình boot. File này khai báo cách cấu hình; HTTP kernel thực thi các bootstrapper khi xử lý request.

### 3. Bootstrap kernel và service provider

Application giải quyết `Illuminate\Contracts\Http\Kernel`, gọi `handle()`, rồi kernel bootstrap các concern như environment, configuration, exception handling, logging và providers. Các service providers đăng ký bindings trước; sau khi registrations cần thiết hoàn tất, giai đoạn `boot` cho phép cấu hình dựa trên bindings đã đăng ký.

Provider không phải middleware và `register()` không phải nơi chạy logic theo từng request. Tránh truy vấn dữ liệu người dùng/request trong provider boot: cấu hình này có thể chạy trước khi route được dispatch và có thể chạy trong console.

### 4. Pipeline request, định tuyến và đích xử lý

Global middleware bọc router; route middleware áp cho route/group tương ứng. Middleware có thể:

- từ chối hoặc trả response sớm mà không gọi `$next`;
- chỉnh request trước khi gọi `$next`;
- nhận response từ `$next` rồi thêm header/logging hoặc biến đổi response.

Router match method + URI, giải route parameters, áp binding và gọi controller/closure. Giá trị trả về được chuyển thành HTTP response; exception đi qua exception handling. Với Laravel 11+, skeleton mặc định cấu hình middleware trong `bootstrap/app.php`; ứng dụng nâng cấp có thể giữ cấu hình cũ.

### 5. Gửi response và kết thúc request

`Application::handleRequest()` lấy HTTP kernel, gọi `handle($request)`, gửi response qua `send()` rồi gọi `terminate($request, $response)`. Vì vậy “response đã gửi” và “process đã kết thúc” là hai mốc khác nhau. Middleware terminable và termination callbacks phù hợp cho công việc hậu-response có giới hạn; không dùng chúng thay queue cho tác vụ dài, cần retry hoặc cần bảo đảm giao nhận.

## HTTP khác console ở đâu?

```mermaid
flowchart LR
    A[public/index.php] --> B[Application]
    B --> C[HttpKernel.handleRequest]
    C --> D[Request + middleware + router]
    D --> E[Response.send]
    E --> F[HttpKernel.terminate]
    G[artisan] --> H[Application]
    H --> I[ConsoleKernel.handleCommand]
    I --> J[Artisan command]
    J --> K[ConsoleKernel.terminate]
```

Hai entrypoint dùng chung application/container và provider system, nhưng không có HTTP request/middleware/router trong luồng command thông thường. Khi một command gọi HTTP client hoặc dispatch job, đó là hoạt động do command khởi phát chứ không biến command thành HTTP request.

## Bản đồ source để tự trace

Các path dưới đây thuộc source `laravel/framework` 13.x; xác nhận lại tag/commit trong ứng dụng trước khi kết luận.

| Bước | File/class | Điểm cần đọc |
|---|---|---|
| Entry HTTP | `laravel/laravel` `public/index.php` | autoload, require app, capture request, handoff |
| Cấu hình skeleton | `laravel/laravel` `bootstrap/app.php` | `Application::configure`, routing, middleware, exceptions |
| Application | `Illuminate\Foundation\Application` | `configure`, `handleRequest`, `handleCommand`, `bootstrapWith` |
| Kernel | `Illuminate\Foundation\Http\Kernel` | bootstrapper list, `sendRequestThroughRouter`, `terminate` |
| Pipeline | `Illuminate\Pipeline\Pipeline` | cách carry passable và unwind response |
| Router | `Illuminate\Routing\Router` | dispatch, route match, middleware, response preparation |
| Exception rendering | `Illuminate\Foundation\Exceptions\Handler` | report/render và chuyển exception thành response |

Lần lượt mở `public/index.php` → `bootstrap/app.php` → `Application::handleRequest()` → `Http\Kernel::handle()` → router dispatch. Theo dõi cùng một request/response thay vì đọc toàn bộ class. Xem thêm [phương pháp trace source](../../docs/SOURCE_CODE_STUDY_METHOD.md) và [routing/middleware](../04-routing-middleware/README.md).

## Ví dụ: đo thời gian toàn request

Middleware sau minh họa vị trí đo tổng thời gian từ trước tới sau pipeline. Chỉ số này không tự phân biệt thời gian database, external HTTP hay queue; muốn tìm nguyên nhân cần instrument từng dependency và gắn request/correlation ID.

```php
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class MeasureRequestDuration
{
    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);

        try {
            return $next($request);
        } finally {
            Log::info('http.request.completed', [
                'method' => $request->method(),
                'route' => $request->route()?->getName(),
                'duration_ms' => (hrtime(true) - $startedAt) / 1_000_000,
            ]);
        }
    }
}
```

Ví dụ cố ý không ghi URL đầy đủ, query string, body, cookie hay authorization header vì có thể chứa dữ liệu nhạy cảm. Nếu exception thoát khỏi `$next`, `finally` vẫn chạy; thông điệp `completed` ở đây nghĩa là pipeline đã thoát, không đảm bảo response thành công.

## Lỗi thường gặp và điểm gỡ lỗi

| Triệu chứng | Vùng cần kiểm tra | Câu hỏi chẩn đoán |
|---|---|---|
| 404 trước controller | server rewrite, route cache, route match, binding | request có tới `public/index.php` không; route list/cache có khớp không? |
| 419 hoặc session rỗng | web middleware group, cookie domain, session driver, proxy HTTPS | request có đi qua middleware session/CSRF phù hợp không? |
| Provider boot lỗi ở cả HTTP lẫn Artisan | provider `register/boot`, config cache, binding | có side effect/request-specific logic trong bootstrap không? |
| Header/CORS không xuất hiện trên lỗi | middleware order và exception rendering | response lỗi được tạo bên trong hay ngoài middleware đang chỉnh? |
| Log duration không thấy exception | logging channel/level và vị trí exception | exception có bị process/runtime kết thúc trước khi flush log không? |
| Dữ liệu request trước lẫn sang request sau | static state, singleton mutable, long-lived worker | service có giữ user/request data ngoài scope của request không? |

## Worker sống lâu và trạng thái dùng chung

Trong PHP-FPM kiểu request truyền thống, process thường phục vụ request qua cơ chế worker của FPM; không nên dựa vào giả định object PHP sẽ luôn bị hủy ngay sau response. Với Octane/worker dài hạn, application và một số service sống qua nhiều lượt xử lý. Tránh lưu state theo user/request trong static property hoặc singleton có thể tái sử dụng; ưu tiên truyền dữ liệu tường minh, scope phù hợp và API reset state do runtime hỗ trợ. Kiểm tra behavior cụ thể theo runtime và phiên bản Octane đang dùng.

Phân biệt **bootstrap state** (route/config/provider, thường dùng chung) với **request state** (principal, locale, tenant, correlation ID). Không gán request state vào thuộc tính singleton, facade-backed service hoặc static cache. Nếu package giữ global mutable state, kiểm tra Octane listeners/resetters và viết test tuần tự hai request trong cùng process với hai tenant/user khác nhau; mỗi request chạy process mới sẽ không bắt được rò state.

`terminate()`/deferred work chạy sau khi response đã gửi ở một số runtime nhưng không phải durable queue: process có thể bị dừng hoặc deploy thay thế. Chỉ dùng cho công việc best-effort, ngắn và có thể mất; email, thanh toán, tác vụ cần retry/quan sát phải qua queue/outbox.

## Bài thực hành và câu hỏi

Làm theo [lab trace lifecycle](../../examples/labs/request-lifecycle/README.md): ghi timestamp ở entry, middleware trước/sau `$next`, controller và termination; đối chiếu response thường, response sớm và exception. Lab đưa ra các bước cùng expected observations nhưng chưa được thực thi trong checkout.

1. Vì sao `register()` của provider nên khai báo binding thay vì query database?
2. Nếu middleware không gọi `$next`, route/controller có chạy không? Response được gửi theo nhánh nào?
3. Tại sao không nên dispatch công việc cần retry từ terminable middleware?
4. Kernel gọi `terminate` sau `send`; client đã nhận đủ response có nghĩa mọi công việc sau response đã hoàn tất chưa?
5. Nêu một loại state gây rò dữ liệu giữa hai request trong long-lived worker.

## Nguồn tham khảo

- [Laravel 13 Request Lifecycle](https://laravel.com/docs/13.x/lifecycle)
- [Laravel 13 application skeleton: `bootstrap/app.php`](https://github.com/laravel/laravel/blob/13.x/bootstrap/app.php)
- [Laravel Framework `Application`](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Application.php)
- [Laravel Framework HTTP Kernel](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Http/Kernel.php)
- [Pipeline helper](https://laravel.com/docs/13.x/helpers#pipeline) · [Middleware](https://laravel.com/docs/13.x/middleware) · [Deployment](https://laravel.com/docs/13.x/deployment)
- [Laravel Octane: dependency injection và state](https://laravel.com/docs/13.x/octane#dependency-injection-and-octane) · [Queues](https://laravel.com/docs/13.x/queues)
