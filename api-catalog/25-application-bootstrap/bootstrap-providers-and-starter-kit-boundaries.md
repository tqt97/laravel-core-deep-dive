# Bootstrap, providers và starter kit boundaries

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Bootstrap là composition root của application. Provider, middleware, exception, config cache và starter-kit generated code có lifecycle khác nhau; không xem chúng là “magic setup” không cần review.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Bootstrap execution model](#bootstrap-execution-model)
- [Application configuration](#application-configuration)
- [Service provider lifecycle](#service-provider-lifecycle)
- [Deferred loading và process boundary](#deferred-loading-va-process-boundary)
- [Starter kit và verification](#starter-kit-va-verification)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `Application::configure()` | Tạo/configure application builder | Chỉ là composition root, chưa phải request lifecycle |
| `withProviders()` | Đăng ký application providers | Provider order/discovery và package version |
| `withMiddleware()` | Cấu hình middleware stack/alias/group | Order ảnh hưởng auth, CSRF, throttling và response |
| `withExceptions()` | Cấu hình exception rendering/reporting | Không nuốt lỗi hoặc lộ internal detail |
| `register()` | Bind config/service vào container | Không resolve request/user hoặc chạy side effect sớm |
| `boot()` | Hook sau khi providers registered | Có thể chạy ở web/CLI/queue; không assume HTTP request |
| `DeferrableProvider::provides()` | Lazy-load provider theo binding | Binding list sai làm service không được register đúng lúc |
| `singleton()` / `scoped()` | Quản lý object lifetime | Scoped/request state phải an toàn với worker/Octane |
| Starter kit generated code | Cung cấp baseline auth/UI/assets | Generated code vẫn là application security surface |

## Bootstrap execution model

```text
bootstrap/app.php -> application builder -> providers register
                  -> providers boot -> middleware/exceptions/routes
                  -> HTTP/CLI/queue/worker execution
# Output: composition root chạy trước execution path; mọi provider phải an toàn cho HTTP, CLI, queue và worker lifecycle.
```

Bootstrap chạy trong nhiều execution path: HTTP request, Artisan command, queue worker, scheduler, tests và Octane. Code assume `request()`, `Auth::user()` hoặc session trong provider boot có thể fail ngoài HTTP hoặc làm state rò trong long-lived process.

> [!WARNING]
> “Chạy được khi mở browser” không chứng minh bootstrap đúng cho CLI, queue, scheduler, worker restart hoặc config/route cache.

## Application configuration

#### `Application::configure()`

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withProviders([
        App\Providers\AppServiceProvider::class,
    ])
    ->create();

// Output: composition root tạo application với routing/provider configuration trước execution lifecycle.
```

**Bản chất.** `Application::configure()` tạo builder cho application bootstrap. Các `with*` call khai báo composition; `create()` hoàn tất application object để framework tiếp tục boot.

**Khi dùng.** Giữ bootstrap declarative, deterministic và không thực hiện database/network side effect. Đường dẫn routes/providers phải cache-compatible và được kiểm tra ở web/CLI/test execution.

> [!WARNING]
> Khi kiểm tra, boot ứng dụng qua HTTP, Artisan và queue phải tạo cùng composition graph cần thiết; `configure()` không được resolve request/user hoặc gọi external service trong bootstrap.

#### `withProviders()`

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        App\Providers\AppServiceProvider::class,
        App\Providers\TelemetryServiceProvider::class,
    ])
    ->create();

// Output: application providers được thêm vào bootstrap list; provider register/boot chạy theo lifecycle framework.
```

**Bản chất.** `withProviders()` khai báo application-level providers ở composition root. Package providers có thể đến từ package discovery; không nên đăng ký cùng provider hai lần nếu package đã discover tự động.

**Khi dùng.** Dùng cho provider app cần explicit registration hoặc cần kiểm soát bootstrap. Kiểm tra order/dependency và behavior khi `config:cache`, `route:cache`, test và queue boot.

> [!NOTE]
> Khi kiểm tra, provider cần thiết phải xuất hiện đúng một lần trong application graph; duplicate discovery/registration phải không tạo double listener, double macro hoặc double side effect.

#### `withMiddleware()`

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => EnsureTenantIsActive::class,
        ]);

        $middleware->appendToGroup('web', SetRequestId::class);
    })
    ->create();

// Output: alias/group middleware được cấu hình trước route execution; thứ tự middleware trở thành request contract.
```

**Bản chất.** `withMiddleware()` điều chỉnh global middleware, groups, aliases và priority theo application bootstrap. Một middleware có thể chạy trước/sau auth, CSRF, throttling hoặc binding tùy vị trí.

**Khi dùng.** Đặt middleware ở đúng scope: global cho mọi request, group cho web/api, alias cho route cụ thể. Test order bằng request thật; alias tồn tại không chứng minh route đã dùng alias.

> [!WARNING]
> Khi kiểm tra, route cần auth/CSRF/throttle phải chạy middleware theo thứ tự đã định; test anonymous, forbidden và valid request để phát hiện alias có nhưng không được gắn hoặc priority bị đổi.

#### `withExceptions()`

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (OrderNotFound $exception, Request $request) {
            return response()->json([
                'code' => 'order_not_found',
                // Middleware đã validate/normalize request_id trước boundary này.
                'request_id' => $request->attributes->get('request_id', 'unavailable'),
            ], 404);
        });
    })
    ->create();

// Output: exception mapping có representation rõ; internal stack/secret không bị lộ ra client.
```

**Bản chất.** `withExceptions()` cấu hình report/render/ignore behavior của exception handler. Rendering là transport contract; reporting/telemetry là operational contract khác.

**Khi dùng.** Map domain exception sang status/code ổn định, giữ correlation ID đã redact và report unexpected exception. Không catch/render mọi exception thành 200 hoặc trả `$exception->getMessage()` cho client.

> [!IMPORTANT]
> Khi kiểm tra, expected domain error phải giữ status/code contract; unexpected error phải được report với correlation ID nhưng response không lộ stack, secret hoặc SQL.

## Service provider lifecycle

#### `register()`

```php
final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/payments.php', 'payments');

        $this->app->singleton(PaymentsClient::class, function (Application $app) {
            return new PaymentsClient(
                (string) $app['config']->get('payments.base_url'),
            );
        });
    }
}

// Output: config/binding được đăng ký; chưa gọi provider network hoặc resolve request-specific user.
```

**Bản chất.** `register()` dành cho container binding và config merge trước khi provider boot. Provider khác có thể chưa register/boot, nên không assume service đã sẵn sàng ngoài dependency contract.

**Khi dùng.** Giữ register side-effect free, lazy và deterministic. Không query DB, gọi HTTP, đọc `Auth::user()` hoặc dispatch job trong register.

> [!WARNING]
> Khi kiểm tra, boot CLI/queue không có request vẫn phải hoàn tất register; test spy phải chứng minh không có DB/HTTP/job side effect trước khi service thực sự được dùng.

#### `boot()`

```php
final class PaymentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/payments.php' => config_path('payments.php'),
        ], 'payments-config');
    }
}

// Output: hook chạy sau provider registration; publish/configuration hook không assume HTTP request.
```

**Bản chất.** `boot()` chạy sau các provider đã register, phù hợp route/macro/event/view/migration/publish registration. Nó vẫn có thể chạy khi app boot cho CLI/queue, không chỉ browser.

**Khi dùng.** Dùng dependency đã biết và giữ boot nhanh. Nếu cần request-specific work, đăng ký middleware/listener/job thay vì chạy một lần ở provider boot.

> [!NOTE]
> Khi kiểm tra, `boot()` phải chạy được trong web, CLI, queue và test bootstrap; code phụ thuộc `request()`/`Auth::user()` phải nằm ở request boundary, không ở provider lifecycle.

#### `DeferrableProvider::provides()`

```php
final class PaymentsServiceProvider extends ServiceProvider implements DeferrableProvider
{
    public function provides(): array
    {
        return [PaymentsClient::class];
    }
}

// Output: provider chỉ được load khi container cần PaymentsClient; provides() phải liệt kê đúng binding.
```

**Bản chất.** Deferred provider trì hoãn provider load cho tới khi một service binding được resolve. `provides()` là index của lazy-loading contract, không phải danh sách class “có thể” được provider dùng.

**Khi dùng.** Dùng cho provider nặng/ít được gọi, bảo đảm mọi binding public đều được liệt kê và test cả resolve/non-resolve path. Không defer provider có boot side effect bắt buộc ở mọi request.

> [!IMPORTANT]
> Khi kiểm tra, resolve từng binding public phải trigger đúng provider; path không resolve provider không được chạy side effect bắt buộc. `provides()` thiếu token phải tạo lỗi rõ tại resolve, không fail ngẫu nhiên ở runtime.

## Deferred loading và process boundary

#### `singleton()` và `scoped()`

```php
$this->app->singleton(PaymentsClient::class, fn (Application $app) => new PaymentsClient(
    config('services.payments.base_url'),
));

$this->app->scoped(RequestMetrics::class, fn () => new RequestMetrics());
// Output: singleton sống theo container; scoped được reset theo lifecycle request/job phù hợp.
```

**Bản chất.** `singleton()` giữ cùng instance trong container lifetime; `scoped()` phù hợp state cần tồn tại trong một request/job lifecycle nhưng không rò sang request/job kế tiếp ở long-lived worker.

**Khi dùng.** Không đặt actor, tenant, request ID hoặc mutable request data vào singleton. Với Octane/queue, test nhiều request/job liên tiếp để phát hiện state leakage và reset hook sai.

> [!WARNING]
> Khi kiểm tra, request/job A không được nhìn thấy tenant, actor hoặc correlation ID của request/job B khi chạy cùng worker; nếu có, lifetime binding đang sai hoặc object giữ mutable state.

## Starter kit và verification

Starter kit có thể generate routes, controllers/actions, views, auth flow và frontend assets. Generated code là code của application: phải review route/middleware/policy, validation, session/CSRF, password/MFA behavior, dependency version và asset build.

#### `Starter kit generated code`

```bash
php artisan route:list --middleware=auth
php artisan config:cache
php artisan route:cache
php artisan test
# Output: route/artifact/test smoke được kiểm tra; vẫn cần browser auth, queue/CLI và provider integration nếu có.
```

**Bản chất.** Starter kit là baseline generated code cho auth/UI/routes/assets, không phải security boundary hay code đã được domain-review. Sau khi generate, các file trở thành application code có lifecycle và contract riêng.

**Khi dùng.** Review route/middleware/policy, validation, session/CSRF, password/MFA, dependency version và asset build trước khi mở production traffic. Giữ diff generated code và test upgrade/regenerate impact.

> [!WARNING]
> Khi kiểm tra, generated route phải có auth/Policy/CSRF contract đúng; thay đổi template hoặc package không được âm thầm làm mất middleware, lộ prop nhạy cảm hoặc tạo asset mismatch trong browser cache.

## Ví dụ trọng tâm

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['tenant' => EnsureTenantIsActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([ExpectedDomainException::class]);
    })
    ->withProviders([AppServiceProvider::class])
    ->create();

// Output: composition root khai báo routing/middleware/exception/provider; request policy vẫn nằm ở route/controller.
```

## So sánh API gần nghĩa

| API/contract | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| `Application::configure()` | Composition root | Không phải request handler |
| `withProviders()` | Explicit provider registration | Không thay package discovery/order |
| `register()` | Bind/config merge | Không chạy request side effect |
| `boot()` | Hook sau registration | Chạy ở web/CLI/queue, không assume user |
| `withMiddleware()` | Stack/group/alias config | Order là security/behavior contract |
| `withExceptions()` | Report/render mapping | Không nuốt lỗi hoặc lộ internal detail |
| `DeferrableProvider` | Lazy provider load | `provides()` sai làm binding missing |
| `singleton()`/`scoped()` | Object lifetime | Long-lived worker state phải isolate |
| Starter kit | Baseline generated app code | Không thay code review/security test |

## Lưu ý khi sử dụng

> [!WARNING]
> Provider boot chạy ở nhiều execution path. Không assume HTTP request, authenticated user, session hoặc database transaction tồn tại trong `register()`/`boot()`.

> [!NOTE]
> Cache/artifact pass chỉ chứng minh bootstrap compile được. Cần smoke web/CLI/queue, route middleware, exception response, worker lifecycle và starter-kit auth flow.

- Giữ provider register side-effect free và dependency order rõ.
- Kiểm tra middleware priority sau khi thêm alias/group; test cả unauthenticated/forbidden paths.
- Không đặt mutable request/tenant state trong singleton; test Octane/queue reuse.
- Generated starter-kit code phải được xem như production code, không phải trusted scaffolding.
- Rebuild config/route/view artifacts theo release và verify đúng runtime/image.

## Tham khảo

- [Tài liệu Laravel 13 — Service Providers](https://laravel.com/docs/13.x/providers)
- [Tài liệu Laravel 13 — Application Structure](https://laravel.com/docs/13.x/structure)
- [Tài liệu Laravel 13 — Middleware](https://laravel.com/docs/13.x/middleware)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
