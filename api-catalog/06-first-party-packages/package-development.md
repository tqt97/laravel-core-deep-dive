# Laravel Package Development: provider, discovery và publishable resources

> Bài này dành cho package bổ sung Laravel-specific behavior. API/service của package cần support các phiên bản framework/PHP đã khai báo; kiểm thử trên consumer-like app/workbench thay vì chỉ test class thuần.

## Tạo package và xác định contract

Laravel 13 có thể khởi tạo từ official package skeleton qua Laravel Installer (`laravel package courier`). Skeleton có provider, workbench, test/static-analysis/formatting setup và chọn thành phần package cần dùng. Installer version là tool riêng; kiểm tra `laravel --version`/installer docs nếu command chưa có.

Trước khi viết code, chốt:

- PHP/Laravel version constraints và dependency policy.
- Public API cần giữ ổn định: config keys, command names, facade, events/contracts, database schema.
- Package có routes, views, migrations, translations, assets, commands hay publishable config không.
- Runtime dependencies và dev/test dependencies phải tách đúng trong Composer manifest.

Package library nên giữ business logic ở service/action classes; provider chỉ bind services và đăng ký tài nguyên. Không dựa vào app-specific namespace/global config trừ khi người dùng cấu hình rõ.

## Service Provider: register và boot

`register()` dành cho container binding/config merge; `boot()` dùng khi application đã đăng ký providers và có thể load routes, views, migrations, translations, publish groups hoặc Artisan commands. Không resolve service phụ thuộc provider khác quá sớm trong `register()`; tránh thực hiện I/O hay side effect mỗi lần app boot.

```php
final class CourierServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/courier.php', 'courier');

        $this->app->singleton(CourierClient::class, fn ($app) =>
            new CourierClient($app['config']['courier.api_key'])
        );
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'courier');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'courier');
    }
}
```

`mergeConfigFrom()` chỉ merge tầng đầu; nếu consumer override nested config array, missing nested defaults có thể không được merge theo ý muốn. Dùng config value lookup có default hoặc tự hợp nhất có chủ đích; không khai báo Closure trong config file vì `config:cache` phải serialize được.

## Package discovery và đăng ký tường minh

Laravel package có thể khai provider và aliases trong `composer.json` `extra.laravel`; Laravel tự discover khi cài package. Consumer có thể dùng `dont-discover` để tắt một package hoặc toàn bộ discovery, khi đó phải đăng ký provider/alias theo cách tường minh thích hợp.

```json
{
  "extra": {
    "laravel": {
      "providers": ["Acme\\Courier\\CourierServiceProvider"]
    }
  }
}
```

Trong app skeleton Laravel hiện đại, provider tường minh nằm trong `bootstrap/providers.php`. Package phải hoạt động khi auto-discovery bị tắt nếu người dùng đăng ký provider thủ công; test cả hai đường. Tránh alias toàn cục nếu không cần vì collision và IDE ambiguity.

## Publish và load tài nguyên

| API provider | Dùng cho | Ghi chú |
| --- | --- | --- |
| `mergeConfigFrom()` / `publishes()` | Default config và consumer override | Merge config chỉ tầng đầu; tag rõ để publish chọn lọc |
| `loadRoutesFrom()` | Package routes | Tôn trọng route cache; route vẫn phải có middleware/prefix/authorization phù hợp |
| `loadViewsFrom()` / `publishes()` | Namespaced view và override | Dùng namespace để tránh tên view đụng app/package khác |
| `loadTranslationsFrom()` | Translation namespace | Publish nếu consumer cần override; xác minh lang path theo app version |
| `publishesMigrations()` | Publish package migration | Framework cập nhật timestamp filename khi publish để tránh collision |
| `commands()` | Register Artisan commands | Đăng ký khi `runningInConsole()` để không thêm console-only work vào web boot |
| `AboutCommand::add()` | Thêm metadata vào `about` | Giữ callback nhẹ, không gọi dịch vụ ngoài |
| `optimizes()` | Nối command của package vào `optimize` và `optimize:clear` | Command phải idempotent và có nhánh clear tương ứng |
| `reloads()` | Nối command package vào `reload` | Dùng cho long-running service có process monitor, không phải restart process trong request |

```php
public function boot(): void
{
    $this->publishes([
        __DIR__.'/../config/courier.php' => config_path('courier.php'),
    ], 'courier-config');

    $this->publishesMigrations([
        __DIR__.'/../database/migrations' => database_path('migrations'),
    ], 'courier-migrations');

    if ($this->app->runningInConsole()) {
        $this->commands([InstallCourierCommand::class]);
    }
}
```

Không publish file mặc định nếu load trực tiếp đủ dùng; một khi consumer copy file, package khó nâng cấp default vì bản đã publish thuộc quyền sửa của app. `vendor:publish --force` có thể ghi đè customization, nên chỉ dùng trong install/update flow có cảnh báo và backup.

## Routes, migrations và operational compatibility

Package routes nên có namespace/prefix tùy chỉnh được, tên route ổn định, middleware default an toàn và đường opt-out/documentation. Không assume route discovery xử lý authorization thay package. Migration publish phải idempotent theo schema rollout và tương thích nâng cấp; package không nên âm thầm migrate database khi app boot.

Migrations của package cần xem xét connection/schema prefix, duplicate timestamps, destructive `down()`, data backfill và deployment order. Cung cấp command hoặc versioning strategy khi schema update lớn. Nếu package dùng config cache, route cache, event cache hoặc Octane, kiểm tra behavior từng lifecycle.

## Facades, contracts và testability

Facade có thể là API tiện cho consumer, nhưng bind facade accessor vào container và giữ implementation testable. Package tests cần Laravel application context; Orchestra Testbench giúp kiểm thử như package đã cài trong app. Test integration trên phiên bản Laravel thấp nhất/cao nhất trong support matrix, route/config cache, package discovery và publish flow.

```php
// Trong package test, thay binding qua container thay vì mock static internals.
$this->app->instance(CourierClient::class, $fakeClient);

$this->artisan('vendor:publish', [
    '--tag' => 'courier-config',
])->assertExitCode(0);
```

Tách unit test domain/service khỏi feature test provider/route/migration. CI nên chạy test trên matrix PHP/Laravel, Pint, static analysis và consumer workbench. Fake framework services không thay integration test cho HTTP provider, database driver hoặc filesystem adapter thực.

Với package tạo cache riêng, đăng ký `optimizes(optimize: ..., clear: ...)` để deploy optimization/clear có lifecycle nhất quán. Với package có daemon, `reloads(...)` cho phép framework gọi command tương ứng khi `artisan reload` được chạy; command vẫn phải phối hợp đúng với Supervisor/container process manager.

## Versioning và release checklist

- SemVer major khi breaking public API/config/schema; document deprecation path trước khi xóa.
- Test composer constraints thật; không khai `illuminate/*` range rộng hơn package đã xác minh.
- Bump changelog, migration/config docs, upgrade notes và `composer.lock` workbench dependency khi cần.
- Thử package install/update/remove và `dont-discover`; kiểm tra published files có thể overwrite.
- Rà license, README install/setup, minimum PHP, Laravel support matrix, security reporting và release tag.

## Nguồn chính thức

- [Laravel Package Development](https://laravel.com/docs/13.x/packages)
- [Service Providers](https://laravel.com/docs/13.x/providers)
- [Laravel API documentation: ServiceProvider](https://api.laravel.com/docs/13.x/Illuminate/Support/ServiceProvider.html)
- [Orchestra Testbench](https://packages.tools/testbench)
