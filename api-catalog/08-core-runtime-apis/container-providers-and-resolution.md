# Service Container, Service Providers và dependency resolution

> Laravel 13.x · Đối chiếu tài liệu chính thức ngày 29-11-2026. Đây là catalog các API container/provider; bài [Design patterns](../../topics/07-patterns-architecture/README.md) tập trung vào lựa chọn kiến trúc. Ví dụ chưa chạy trên runtime repo.

## 1. Để container tự resolve hay đăng ký binding?

Class cụ thể với constructor dependencies có type rõ thường được auto-resolve; interface, primitive config, lựa chọn implementation và lifetime cần binding tường minh. Tránh bind mọi class theo thói quen: binding dư làm đồ thị dependency khó đọc.

```php
interface PaymentGateway
{
    public function charge(int $cents): string;
}

final class Checkout
{
    public function __construct(private PaymentGateway $gateway) {}
}
```

Container tự tạo `Checkout` khi mọi dependency concrete hoặc đã có binding. Interface cần đăng ký trong provider:

```php
public function register(): void
{
    $this->app->bind(PaymentGateway::class, StripeGateway::class);
}
```

## 2. Binding và lifetime

| API | Lifetime | Dùng khi | Rủi ro/giới hạn |
| --- | --- | --- | --- |
| `bind(A::class, B::class)` | Resolve mới mỗi lần | Stateless service hoặc object cần instance mới | Không dùng làm đảm bảo isolation nếu implementation tự giữ static state |
| `singleton(...)` | Một instance cho application process | Client/registry thật sự process-wide và an toàn | Trong Octane/worker, state tồn tại qua request/job; tuyệt đối tránh giữ user/request data |
| `scoped(...)` | Một instance mỗi request/job lifecycle | Contextual service cần tái sử dụng trong một lifecycle | Dùng đúng hơn singleton cho request/job state trên long-lived worker |
| `instance(...)` | Đúng object đã tạo sẵn | Thay dependency trong test/bootstrap có chủ đích | Object không được container dựng; lifecycle do caller quyết định |
| `bindIf`, `singletonIf`, `scopedIf` | Theo loại binding tương ứng, chỉ đăng ký nếu chưa có | Cho package/app extension point có default | Thứ tự provider có thể làm binding tùy biến được đăng ký trước |

Đừng inject `Request`, tenant hoặc authenticated user vào singleton. Dùng scoped service hoặc truyền dữ liệu cần thiết qua method argument; xem [Octane/Horizon](../05-runtime-operations/octane-and-horizon.md).

Laravel 13 hỗ trợ `#[Bind]` (có thể khai báo nhiều implementation theo environment), `#[Scoped]`, `#[Singleton]` và `#[BindWhen]`. `Bind`/`BindWhen` được xét theo thứ tự khai báo; `BindWhen` nhận điều kiện closure và cần PHP 8.5+. Contextual attributes như `#[Storage('private')]`, `#[Cache('redis')]`, `#[DB('analytics')]`, `#[Config('services.stripe.key')]` và `#[Tag('payment.gateways')]` rút gọn binding theo consumer.

```php
use Illuminate\Container\Attributes\Bind;
use Illuminate\Container\Attributes\Singleton;

#[Bind(StripeGateway::class)]
#[Bind(FakeGateway::class, environments: ['local', 'testing'])]
#[Singleton]
interface PaymentGateway {}
```

Attribute là metadata tạo binding toàn cục theo class/interface, không phải nơi quyết định theo từng user/tenant. Nếu lựa chọn phụ thuộc feature flag/runtime context, closure `BindWhen` cần thuần và không nên dựa vào request-specific mutable state. Provider binding thường rõ hơn khi nhiều package cùng cung cấp implementation hoặc thứ tự bootstrap là một phần của chính sách.

## 3. Contextual binding: cùng contract, implementation khác

```php
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Filesystem\Filesystem;

$this->app->when(InvoiceExporter::class)
    ->needs(Filesystem::class)
    ->give(fn (Application $app) => $app['filesystem']->disk('private'));

$this->app->when(PublicAssetPublisher::class)
    ->needs(Filesystem::class)
    ->give(fn (Application $app) => $app['filesystem']->disk('public'));
```

`when()->needs()->give()` ràng buộc theo consumer class; hữu ích khi hai service cần cùng interface nhưng disk/gateway khác. Primitive như `'$timeout'` cũng bind được. Nếu lựa chọn phụ thuộc dữ liệu runtime, không nhét điều kiện user vào binding toàn cục; dùng factory/resolver được inject và truyền context tường minh.

Các contextual attributes (`#[Storage]`, `#[Cache]`, `#[DB]`, `#[Log]`, `#[Config]`, `#[CurrentUser]`...) giảm boilerplate cho giá trị phổ biến. Chúng không thay authorization và phải được resolve trong lifecycle/request phù hợp.

## 4. Tagged services, iterable strategies và extension

```php
$this->app->bind(CardGateway::class);
$this->app->bind(BankGateway::class);
$this->app->tag([CardGateway::class, BankGateway::class], 'payment.gateways');

$this->app->when(GatewayRegistry::class)
    ->needs('$gateways')
    ->giveTagged('payment.gateways');
```

`tag` + `tagged`/`giveTagged` phù hợp registry strategy/plugin. Phải xác định thứ tự, key nhận diện và hành vi trùng lặp; không để array implementation là chính sách ngầm chọn gateway. `extend(Abstract::class, $closure)` trang trí binding hiện có (metrics, decorator); thứ tự extension và binding cần được kiểm tra khi nhiều provider cùng sửa một abstract.

`rebinding`/`refresh` dành cho consumer cần thông báo khi binding bị thay; không dùng như event bus nghiệp vụ. Hầu hết ứng dụng chỉ cần constructor injection, binding và contextual binding.

## 5. Resolve, invoke và method injection

| API | Tác dụng | Lưu ý |
| --- | --- | --- |
| `app(Foo::class)` / `App::make(Foo::class)` | Resolve object | Ưu tiên constructor injection để dependency dễ thấy |
| `$app->makeWith(Foo::class, ['id' => $id])` | Resolve với tham số runtime | Chỉ truyền primitive cần thiết; tên/type phải khớp constructor |
| `app()->call([$service, 'run'], [...])` | Gọi callable, tự inject class dependencies | Hữu ích ở integration boundary; đừng biến method call thành service locator |
| `Container::call()` / `BoundMethod` | Invoke callback/method với dependency resolution | Cẩn thận callable private/static và tên tham số trong cấu hình |
| `app()->resolving(Foo::class, ...)` | Hook khi resolve | Chỉ cấu hình cross-cutting; hook toàn cục gây side effect khó trace |
| `app()->afterResolving(...)` | Hook sau khi object đã dựng | Không dùng để thay constructor invariant |

Method injection của controller/route/command là container invocation có chủ đích. Trong domain service thông thường, constructor injection rõ hơn `app()` gọi rải rác.

### Laravel 13: nullable default khi dùng `Container::call`

`Container::call()` giờ tôn trọng default `null` của class-typed nullable parameter nếu không có binding. Trên Laravel 12 trở xuống, cùng signature có thể khiến container resolve concrete class; trên Laravel 13 giá trị là `null`:

```php
$result = app()->call(function (?Carbon $date = null) {
    return $date; // null trên Laravel 13 nếu không bind Carbon
});
```

Khi cần dependency thật, bỏ nullable default hoặc bind/resolve tường minh; khi cần optional value, kiểm tra null thay vì giả định container luôn inject object. Đây là khác biệt đáng rà khi nâng cấp method callback, job helper và invocation dựa trên tham số tên gọi.

## 6. Service Provider: register so với boot

```php
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, fn (Application $app) =>
            new StripeGateway($app['config']['services.stripe.secret'])
        );
    }

    public function boot(): void
    {
        // Đăng ký hook/routes/policies sau khi bindings đã đăng ký.
    }
}
```

- `register()`: chỉ đăng ký container bindings; không resolve dịch vụ cần provider khác đã boot, không đăng ký route/event.
- `boot()`: cấu hình tích hợp cần bindings đã được đăng ký; các provider đã qua register phase.
- App provider đăng ký trong `bootstrap/providers.php`; Laravel 13 skeleton dùng cấu trúc bootstrap hiện đại, nên đừng mặc định tìm `config/app.php` như app cũ.
- Deferred provider (`provides()`/deferred loading) chỉ đáng dùng cho service hiếm khi cần hoặc package; đo trước vì tăng complexity.
- `booting`/`booted` callbacks dành cho hook vòng đời application, không phải nơi đặt nghiệp vụ request.

Tránh network/DB I/O trong provider boot: command `route:cache`, worker startup và deploy cũng boot app. Bind lazy factory để kết nối chỉ xảy ra khi service thật sự được dùng.

## 7. Kiểm tra graph dependency

```php
$checkout = app(Checkout::class);
assert($checkout instanceof Checkout);

$gateway = app(PaymentGateway::class);
assert($gateway instanceof StripeGateway);
```

Trong test, thay contract qua container hoặc facade fake ở boundary thích hợp; kiểm tra cả implementation theo environment, contextual binding và scoped lifetime trên nhiều lifecycle nếu dùng Octane/queue worker. Unit test object constructor không chứng minh provider được đăng ký trong bootstrap.

### Chọn nhanh

| Tình huống | Chọn |
| --- | --- |
| Concrete service, dependency type rõ | Auto-resolution + constructor injection |
| Interface có một implementation mặc định | `bind`/`singleton`/`scoped` theo lifetime thật |
| Cùng contract nhưng consumer khác nhau | Contextual binding hoặc contextual attribute |
| Nhiều handler/plugin cùng contract | Tag + registry có thứ tự/chính sách tường minh |
| Thay binding theo test/environment | Provider binding, `bindIf`, hoặc test container override |
| Request/job scoped state trên Octane | `scoped`, không singleton |

## Nguồn chính thức

- [Service Container Laravel 13](https://laravel.com/docs/13.x/container)
- [Service Providers Laravel 13](https://laravel.com/docs/13.x/providers)
- [Octane](https://laravel.com/docs/13.x/octane)
- [API docs Application/container](https://api.laravel.com/docs/13.x/Illuminate/Foundation/Application.html)
