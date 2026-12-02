# Service Container, Service Providers và dependency resolution

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; lifetime và provider behavior phụ thuộc runtime.

> [!IMPORTANT]
> Container resolution không phải authorization, tenant isolation hay transaction boundary. Đó là các contract riêng phải được kiểm tra ở layer tương ứng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Binding và lifetime](#binding-va-lifetime)
- [Contextual binding và service registry](#contextual-binding-va-service-registry)
- [Resolve và invoke](#resolve-va-invoke)
- [Service Provider lifecycle](#service-provider-lifecycle)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| Auto-resolution | Dựng concrete class khi dependency type rõ | Interface/primitive vẫn cần binding tường minh |
| `bind()` | Resolve implementation mới mỗi lần | Không tự đảm bảo isolation bên trong implementation |
| `singleton()` | Một instance trong application process | State leak trên Octane/queue worker |
| `scoped()` | Một instance mỗi request/job lifecycle | Phụ thuộc runtime reset đúng boundary |
| `instance()` | Đưa object đã tạo sẵn vào container | Caller sở hữu lifecycle/cleanup |
| `#[Bind]`, `#[Singleton]`, `#[Scoped]`, `#[BindWhen]` | Khai báo binding bằng attribute | Metadata global không phù hợp policy runtime theo user |
| Contextual attributes/binding | Chọn implementation theo consumer/parameter | Không thay tenant authorization |
| `tag()` / `giveTagged()` | Gom nhiều strategy thành registry | Thứ tự và duplicate policy phải rõ |
| `extend()` | Decorate binding hiện có | Provider order có thể thay đổi graph |
| `app()` / `App::make()` / `makeWith()` | Resolve object/container | Service locator làm dependency bị ẩn |
| `app()->call()` / `Container::call()` | Invoke callable, inject dependency | Named argument/default là một phần contract |
| `resolving()` / `afterResolving()` | Hook trước/sau resolution | Side effect global khó trace, lặp khi resolve nhiều lần |
| `register()` / `boot()` | Đăng ký binding và tích hợp provider | Boot sớm có thể gây I/O lúc cache/deploy |

## Binding và lifetime

#### `app(Concrete::class)` — auto-resolution

```php
final class Checkout
{
    public function __construct(private StripeGateway $gateway) {}
}

$checkout = app(Checkout::class);
// Output: Checkout được dựng nếu toàn bộ constructor dependency là concrete hoặc đã bind.
```

**Bản chất.** Container có thể tự dựng concrete class bằng reflection khi constructor có type rõ và mọi dependency đều resolve được. Interface, primitive config hoặc lựa chọn implementation không tự có đủ thông tin.

**Khi dùng.** Ưu tiên auto-resolution cho class nội bộ có dependency ổn định; thêm binding khi abstract cần implementation, lifetime hoặc factory riêng.

> [!NOTE]
> Test negative case bằng interface chưa bind hoặc primitive thiếu: expected result là resolution exception. Đừng thêm binding dư chỉ để che một constructor graph khó đọc.

#### `bind(Abstract::class, Concrete::class)`

```php
$this->app->bind(PaymentGateway::class, StripeGateway::class);
$first = app(PaymentGateway::class);
$second = app(PaymentGateway::class);
// Output: cả hai là StripeGateway nhưng $first !== $second.
```

**Bản chất.** `bind()` map abstract sang implementation/factory và tạo resolution mới cho mỗi lần gọi. Nó không tự reset static state, connection hoặc external client bên trong implementation.

**Khi dùng.** Dùng cho stateless service, strategy hoặc dependency cần instance mới. Nếu reuse instance là contract, chọn `singleton()` hoặc `scoped()` thay vì tự cache trong class.

> [!WARNING]
> `bind()` không đồng nghĩa isolation. Nếu `StripeGateway` giữ static client hoặc global mutable state, hai instance vẫn có thể chia sẻ state ngoài container.

#### `singleton()`

```php
$this->app->singleton(PaymentGateway::class, fn (Application $app) =>
    new StripeGateway($app['config']['services.stripe.secret'])
);

$a = app(PaymentGateway::class);
$b = app(PaymentGateway::class);
// Output: $a === $b trong cùng application container/process.
```

**Bản chất.** `singleton()` cache instance sau lần resolve đầu tiên trong application container. Instance có thể sống qua nhiều request/job khi runtime là long-lived.

**Khi dùng.** Dùng cho immutable configuration, client process-wide an toàn hoặc registry không chứa user/request state.

> [!WARNING]
> Không giữ authenticated user, tenant, request header hoặc job-specific mutable state trong singleton. Trên Octane/worker, test hai lifecycle liên tiếp để phát hiện state leak.

#### `scoped()`

```php
$this->app->scoped(TenantContext::class, fn () => new TenantContext);

// Middleware sau khi authenticate/authorize nạp context vào instance của lifecycle hiện tại.
$context = app(TenantContext::class);
$context->setTenantId($request->user()->tenant_id);

$one = app(TenantContext::class);
$two = app(TenantContext::class);
// Output: $one === $two trong một request/job; lifecycle sau nhận instance mới và không giữ tenant cũ.
```

**Bản chất.** `scoped()` cache instance trong request hoặc job lifecycle rồi flush ở lifecycle kế tiếp. Đây là lifetime phù hợp cho state cần nhất quán trong một execution nhưng không được rò sang execution khác.

**Khi dùng.** Dùng cho tenant context, per-job accumulator hoặc request-scoped service trong long-lived runtime. Nạp actor/tenant ở middleware hoặc application boundary sau khi authorization đã chạy; binding không nên tự gọi `request()->user()`.

> [!IMPORTANT]
> `scoped()` chỉ an toàn nếu runtime reset scope đúng và mọi execution path (HTTP, queue, CLI) đều khởi tạo context hợp lệ. Integration test phải chạy nhiều request/job trên cùng worker hoặc Octane process; test thêm path không có request để chắc binding không phụ thuộc hidden auth state.

#### `instance(Abstract::class, $object)`

```php
$fake = new FakePaymentGateway;
$this->app->instance(PaymentGateway::class, $fake);
$resolved = app(PaymentGateway::class);
// Output: $resolved === $fake; factory/binding thông thường bị bypass.
```

**Bản chất.** `instance()` đặt object đã tạo sẵn làm binding hiện hành. Container không tạo object và không tự quản lý cleanup tài nguyên của object đó.

**Khi dùng.** Dùng cho test double, bootstrap object hoặc integration override có chủ đích.

> [!WARNING]
> Nếu object giữ file handle, socket hoặc connection, caller phải đóng/reset nó. Đừng đăng ký một instance chứa request state vào container dùng lâu hơn request.

#### `#[Bind]`, `#[Singleton]`, `#[Scoped]` và `#[BindWhen]`

```php
#[Bind(StripeGateway::class)]
#[Bind(FakeGateway::class, environments: ['local', 'testing'])]
#[Singleton]
interface PaymentGateway {}
// Output: metadata khai báo implementation/lifetime theo class/interface và environment.
```

**Bản chất.** Các attribute biến metadata trên class/interface thành binding/lifetime mà container đọc khi resolution. `BindWhen` cho phép điều kiện khai báo, nhưng vẫn là chính sách binding ở application level.

**Khi dùng.** Dùng khi mapping ổn định, gần với type declaration và không cần provider ordering phức tạp. Dùng provider binding khi package cần extension point rõ hoặc nhiều implementation cạnh tranh.

> [!NOTE]
> Attribute không phải policy theo user/tenant runtime. Nếu implementation phụ thuộc request context hoặc feature flag thay đổi liên tục, inject factory/resolver và truyền context tường minh.

## Contextual binding và service registry

#### `#[Storage]`, `#[Cache]` và `#[DB]`

```php
final class ReportExporter
{
    public function __construct(
        #[Storage('private')] Filesystem $files,
        #[Cache('redis')] Repository $cache,
        #[DB('analytics')] Connection $analytics,
    ) {}
}
// Output: từng parameter nhận contextual service theo attribute.
```

**Bản chất.** Contextual attribute chọn binding theo consumer và parameter. Nó định tuyến disk/cache/connection, không kiểm tra quyền truy cập resource và không tự áp tenant scope.

**Khi dùng.** Dùng khi selection ổn định theo class/config. Với tenant hoặc user runtime, inject factory và authorize trước khi chọn resource.

> [!WARNING]
> Attribute chọn đúng service không đồng nghĩa dữ liệu được phép truy cập. Test cả connection/disk không tồn tại và tenant không hợp lệ ở boundary nghiệp vụ.

#### `when()->needs()->give()`

```php
$this->app->when(InvoiceExporter::class)
    ->needs(Filesystem::class)
    ->give(fn (Application $app) => $app['filesystem']->disk('private'));

$this->app->when(PublicAssetPublisher::class)
    ->needs(Filesystem::class)
    ->give(fn (Application $app) => $app['filesystem']->disk('public'));
// Output: cùng contract Filesystem nhưng implementation/context khác theo consumer.
```

**Bản chất.** Contextual binding giải quyết cùng một dependency khác nhau theo class đang consume. Nó phù hợp compile/configuration-time selection hơn là policy runtime theo user.

**Khi dùng.** Dùng khi hai consumer có contract giống nhau nhưng cần disk, gateway hoặc timeout khác nhau. Primitive parameter cũng có thể bind theo tên.

> [!NOTE]
> Nếu điều kiện nằm trong dữ liệu request, đừng nhét user vào closure binding global; inject resolver rồi truyền context đã validate/authorize.

#### `tag()` và `giveTagged()`

```php
$this->app->bind(CardGateway::class);
$this->app->bind(BankGateway::class);
$this->app->tag([CardGateway::class, BankGateway::class], 'payment.gateways');

$this->app->when(GatewayRegistry::class)
    ->needs('$gateways')
    ->giveTagged('payment.gateways');
// Output: GatewayRegistry nhận danh sách các gateway được tag.
```

**Bản chất.** `tag()` gắn nhiều binding vào một group; `giveTagged()` inject các binding trong group cho consumer. Đây là registry composition, không phải tự động chọn gateway theo business rule.

**Khi dùng.** Dùng cho plugin/strategy pipeline có thứ tự và capability contract rõ.

> [!IMPORTANT]
> Quy định thứ tự, duplicate, disabled strategy và failure của một item trong registry. Nếu không, việc thêm provider mới có thể thay đổi behavior production mà không đổi caller.

#### `extend()`

```php
$this->app->extend(PaymentGateway::class, function (PaymentGateway $gateway, Application $app) {
    return new MeteredGateway($gateway, $app->make(Metrics::class));
});

$gateway = app(PaymentGateway::class);
// Output: instance gốc được bọc bởi MeteredGateway khi được resolve.
```

**Bản chất.** `extend()` decorate binding hiện có bằng callback. Extension order và thời điểm binding được đăng ký ảnh hưởng graph resolution.

**Khi dùng.** Dùng cho metrics, tracing hoặc decorator cross-cutting giữ nguyên contract.

> [!WARNING]
> Nhiều provider cùng `extend()` có thể tạo chain khó đoán. Test thứ tự decorator và bảo đảm decorator không nuốt exception hoặc thay đổi transaction/error semantics.

## Resolve và invoke

#### `app()`

```php
$container = app();
$report = app(ReportGenerator::class);
// Output: app() không đối số trả container; app(Foo::class) resolve Foo.
```

**Bản chất.** `app()` lấy application container khi không có argument và ủy quyền `make()` khi có abstract. Hai dạng có contract khác nhau: một dạng lấy container, một dạng lấy service.

**Khi dùng.** Dùng ở bootstrap/integration boundary. Trong domain service, constructor injection làm dependency explicit và dễ test hơn.

> [!NOTE]
> Nếu `app()` xuất hiện sâu trong domain layer, unit test thường phải boot container mới biết dependency nào được dùng; chuyển dependency đó vào constructor để graph và failure lộ ngay khi tạo object.

#### `App::make()` và `makeWith()`

```php
$report = App::make(ReportGenerator::class);
$job = app()->makeWith(GenerateReport::class, ['reportId' => $reportId]);
// Output: App::make tương đương resolve qua facade; makeWith truyền override theo tên constructor parameter.
```

**Bản chất.** `App::make()` là facade syntax cho container resolution. `makeWith()` resolve class nhưng override một phần constructor arguments; dependency còn lại vẫn do container dựng.

**Khi dùng.** Dùng `makeWith()` cho primitive runtime thật sự thuộc constructor contract, không dùng để truyền payload tùy ý vào object.

> [!WARNING]
> Tên và type của override phải khớp signature. Nếu cần nhiều runtime parameter, factory/DTO thường làm contract rõ hơn makeWith rải rác.

#### `app()->call()` và `Container::call()`

```php
$result = app()->call(
    [$service, 'run'],
    ['batchId' => $batchId],
);
$container = app();
$formatted = $container->call(
    fn (?Carbon $date = null, string $format = 'c') => $date?->format($format),
    ['format' => 'Y-m-d'],
);
// Output: facade và container contract dùng cùng invocation semantics; Carbon chưa bind nên `$formatted` là null theo default.
```

**Bản chất.** `app()->call()` là shorthand qua application container; `Container::call()` là contract-level API cho cùng cơ chế invoke callable và inject parameter chưa được override. Callable chạy ngay; không queue, retry hay transaction hóa method. Laravel 13 tôn trọng default `null` của class-typed nullable parameter khi dependency optional và chưa bind.

**Khi dùng.** Dùng ở integration adapter, command/method injection hoặc callback framework cần dependency injection. Chọn `Container::call()` khi code nhận container abstraction; application code đơn giản thường rõ hơn với constructor/method injection trực tiếp.

> [!IMPORTANT]
> `call()` không phải `make()`: một cái invoke callable, một cái resolve object. Test named argument, nullable/default parameter và exception từ callable; nếu dependency optional thì giữ default rõ ràng, còn dependency bắt buộc phải bind hoặc fail rõ.

#### `resolving()`

```php
app()->resolving(ReportGenerator::class, function (ReportGenerator $report): void {
    $report->enableMetrics();
});

$report = app(ReportGenerator::class);
// Output: hook chạy khi ReportGenerator được resolve, trước khi caller nhận object.
```

**Bản chất.** `resolving()` đăng ký lifecycle hook trước khi resolution hoàn tất. Đây không phải domain event và chỉ chạy khi object đi qua container.

**Khi dùng.** Dùng cho instrumentation/decorator nhẹ hoặc cấu hình cross-cutting cần hoàn tất trước caller.

> [!WARNING]
> `new ReportGenerator` bypass hook. Hook global cũng có thể chạy nhiều lần với `bind()`; không đặt side effect nghiệp vụ hoặc request-dependent state vào đây.

#### `afterResolving()`

```php
app()->afterResolving(ReportGenerator::class, function (ReportGenerator $report): void {
    logger()->debug('report generator resolved');
});

$report = app(ReportGenerator::class);
// Output: callback chạy sau khi instance đã được dựng và trước khi caller tiếp tục.
```

**Bản chất.** `afterResolving()` quan sát hoặc thực hiện hậu cấu hình sau resolution. Constructor/factory vẫn phải chịu trách nhiệm invariant bắt buộc.

**Khi dùng.** Dùng cho telemetry hoặc integration đăng ký hậu kỳ.

> [!NOTE]
> Không dùng hook này để phát domain event hoặc gửi email: mỗi resolution lặp lại có thể lặp side effect.

## Service Provider lifecycle

#### `register()`

```php
final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, StripeGateway::class);
    }
}
// Output: binding được đăng ký trong register phase trước boot phase.
```

**Bản chất.** `register()` dành cho container binding và cấu hình tối thiểu để provider khác có thể resolve service. Tránh resolve service cần provider khác đã boot hoặc thực hiện I/O ở đây.

**Khi dùng.** Đăng ký binding, singleton/scoped, config merge và factory lazy.

> [!WARNING]
> Provider cũng được boot khi chạy `route:cache`, worker startup hoặc deploy. Network/DB I/O trong `register()` làm startup và cache command phụ thuộc external service.

#### `boot()`

```php
final class BillingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        Gate::policy(Invoice::class, InvoicePolicy::class);
    }
}
// Output: tích hợp chạy sau register phase, khi bindings của provider đã sẵn sàng.
```

**Bản chất.** `boot()` chạy sau khi tất cả provider đã register, phù hợp route, event, policy, migration/view registration cần dependency đã đăng ký.

**Khi dùng.** Dùng cho framework integration, không dùng cho nghiệp vụ request hay side effect tạo dữ liệu.

> [!IMPORTANT]
> `boot()` không phải “một lần duy nhất trong đời app”. Worker/release command có thể boot nhiều process; mọi registration phải idempotent và lazy nếu có external I/O.

## Flow tham khảo

```php
$this->app->scoped(TenantContext::class, fn () => new TenantContext);

// Middleware đã authenticate/authorize và populate context trước khi resolve exporter.
app(TenantContext::class)->setTenantId($request->user()->tenant_id);

$this->app->when(InvoiceExporter::class)
    ->needs(Filesystem::class)
    ->give(fn (Application $app) => $app['filesystem']->disk('private'));

$exporter = app(InvoiceExporter::class);
// Output: exporter nhận TenantContext theo lifecycle và private disk theo consumer.
```

Flow này tách lifetime, contextual selection và resolution. Nếu `InvoiceExporter` là singleton, không được giữ `TenantContext` bên trong; nếu disk phụ thuộc tenant runtime, contextual binding tĩnh không đủ.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Concrete graph, type rõ | Auto-resolution | Binding dư làm graph khó đọc |
| Instance mới mỗi resolve | `bind()` | `singleton()`/`scoped()` giữ state ngoài ý muốn |
| State process-wide thật sự | `singleton()` | Không phù hợp request/user/job state |
| State theo request/job | `scoped()` | Singleton có nguy cơ leak qua lifecycle |
| Test/bootstrap override | `instance()` | Caller cần tự quản lý lifecycle object |
| Cùng contract, consumer khác nhau | Contextual binding/attribute | Không nhét policy user runtime vào binding global |
| Nhiều strategy/plugin | `tag()` + `giveTagged()` | Registry cần thứ tự và duplicate policy |
| Decorator cross-cutting | `extend()` | Nhiều extension phải kiểm soát thứ tự |
| Resolve ở integration boundary | `app()`/`App::make()` | Domain class nên dùng constructor injection |
| Invoke callback có dependency | `Container::call()` | Không nhầm với resolve object bằng `make()` |
| Cấu hình trước/sau resolution | `resolving()` / `afterResolving()` | Không dùng thay constructor invariant hoặc domain event |
| Đăng ký binding/tích hợp | `register()` / `boot()` | I/O eager trong provider làm startup fragile |

## Giới hạn bằng chứng

- **Static evidence:** contract, sample và boundary được đối chiếu với rule, Laravel docs và các bài liên quan trong repo.
- **Chưa có runtime evidence:** chưa chạy app, Octane, queue worker, provider cache, package discovery hoặc Laravel 13 nullable-call behavior.
- **Khi tích hợp:** test graph binding theo environment, nhiều lifecycle trên worker, provider boot khi cache command, contextual selection và side effect của resolution hooks.

## Tham khảo

- [Service Container Laravel 13](https://laravel.com/docs/13.x/container)
- [Service Providers Laravel 13](https://laravel.com/docs/13.x/providers)
- [Octane](https://laravel.com/docs/13.x/octane)
- [API docs Application/container](https://api.laravel.com/docs/13.x/Illuminate/Foundation/Application.html)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
