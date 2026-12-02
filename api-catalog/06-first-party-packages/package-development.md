# Laravel Package Development: provider, discovery và publishable resources

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Tạo package và xác định contract](#tao-package-va-xac-inh-contract)
- [Service Provider: register và boot](#service-provider-register-va-boot)
- [Package discovery và đăng ký tường minh](#package-discovery-va-ang-ky-tuong-minh)
- [Publish và load tài nguyên](#publish-va-load-tai-nguyen)
- [Routes, migrations và operational compatibility](#routes-migrations-va-operational-compatibility)
- [Facades, contracts và testability](#facades-contracts-va-testability)
- [Versioning và release checklist](#versioning-va-release-checklist)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `register()` | Bind service/config trước khi boot | Không resolve runtime dependency hoặc side effect sớm |
| `boot()` | Đăng ký routes/events/publishers sau provider registration | Thứ tự boot và package interaction ảnh hưởng behavior |
| `mergeConfigFrom()` | Merge default config khi consumer chưa publish | Không overwrite consumer config đã load |
| `publishes()` / `publishesMigrations()` | Cho consumer copy config/assets/migrations | Publish tạo fork; upgrade cần migration/config diff |
| `loadRoutesFrom()` / `loadViewsFrom()` | Load package route/view nội bộ | Namespace, middleware và route collision phải rõ |
| `loadTranslationsFrom()` | Đăng ký translation namespace | Key fallback và override consumer là public contract |
| `commands()` / `runningInConsole()` | Đăng ký Artisan command có điều kiện | Không load CLI-only dependency trong HTTP request |
| `down()` | Teardown provider/resource khi package hỗ trợ | Không giả định mọi boot side effect tự rollback |

## Tạo package và xác định contract

Laravel 13 có thể khởi tạo từ official package skeleton qua Laravel Installer (`laravel package courier`). Skeleton có provider, workbench, test/static-analysis/formatting setup và chọn thành phần package cần dùng. Installer version là tool riêng; kiểm tra `laravel --version`/installer docs nếu command chưa có.

Trước khi viết code, chốt:

- PHP/Laravel version constraints và dependency policy.
- Public API cần giữ ổn định: config keys, command names, facade, events/contracts, database schema.
- Package có routes, views, migrations, translations, assets, commands hay publishable config không.
- Runtime dependencies và dev/test dependencies phải tách đúng trong Composer manifest.

Package library nên giữ business logic ở service/action classes; provider chỉ bind services và đăng ký tài nguyên. Không dựa vào app-specific namespace/global config trừ khi người dùng cấu hình rõ.

## Service Provider: register và boot

#### `register()`

```php
public function register(): void
{
    $this->mergeConfigFrom(__DIR__.'/../config/courier.php', 'courier');
    $this->app->singleton(CourierClient::class, fn ($app) =>
        new CourierClient($app['config']['courier.api_key']));
    // Output: binding/config default được đăng ký; chưa gọi network hay query database.
}
```

**Bản chất.** `register()` chạy trong phase container registration, phù hợp binding và config merge. Dependency có thể chưa được boot; resolve sớm hoặc I/O ở đây tạo thứ tự provider và testability risk.

**Khi dùng.** Dùng để bind interface, singleton/factory và default config. Đưa route/event/publish/command registration sang `boot()`.

> [!WARNING]
> Khi kiểm tra, app boot không tạo external side effect chỉ vì provider được load; test provider dependency ở nhiều thứ tự để phát hiện resolve quá sớm.

#### `boot()`

```php
public function boot(): void
{
    $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    $this->loadViewsFrom(__DIR__.'/../resources/views', 'courier');
    // Output: package resources được đăng ký sau khi các provider đã register.
}
```

**Bản chất.** `boot()` chạy sau registration, nơi package load routes, views, translations, migrations, publish groups hoặc commands. Nó vẫn chạy trong application bootstrap, không phải request handler.

**Khi dùng.** Dùng cho integration registration cần framework/container đã sẵn sàng. Không query tenant hoặc mutate business data trong mỗi bootstrap.

> [!NOTE]
> Khi kiểm tra, route/view/resource xuất hiện đúng khi package enabled và boot không ghi dữ liệu; route cache/config cache phải được kiểm tra trong consumer app.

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
// Output: Composer metadata mô tả package contract; consumer phải kiểm tra version constraint.
```

Trong app skeleton Laravel hiện đại, provider tường minh nằm trong `bootstrap/providers.php`. Package phải hoạt động khi auto-discovery bị tắt nếu người dùng đăng ký provider thủ công; test cả hai đường. Tránh alias toàn cục nếu không cần vì collision và IDE ambiguity.

## Publish và load tài nguyên

#### `mergeConfigFrom()`

```php
$this->mergeConfigFrom(__DIR__.'/../config/courier.php', 'courier');
$timeout = config('courier.timeout');
// Output: default key có mặt nếu consumer chưa override; config app vẫn được ưu tiên.
```

**Bản chất.** `mergeConfigFrom()` nạp default config vào repository trong bootstrap; nó không publish file và không ghi ngược vào config của consumer.

**Khi dùng.** Dùng để package chạy được ngay sau install, đồng thời cho app override key. Với nested config, kiểm tra semantics merge và không đặt secret thật trong default file.

> [!NOTE]
> Khi kiểm tra, config consumer đã khai báo không bị default overwrite; test cả `config:cache` và app chưa publish config.

#### `publishes()`

```php
$this->publishes([
    __DIR__.'/../config/courier.php' => config_path('courier.php'),
], 'courier-config');
// Output: consumer có thể copy file bằng vendor:publish; file trở thành app-owned fork.
```

**Bản chất.** `publishes()` khai báo artifact để consumer copy ra ứng dụng. Sau publish, package không còn là owner duy nhất của file; upgrade phải document diff/migration.

**Khi dùng.** Dùng cho config/assets/views cần chỉnh sửa phía app. Giữ runtime fallback qua `mergeConfigFrom()` và không publish secret hoặc credential.

> [!WARNING]
> Khi kiểm tra, publish không âm thầm overwrite file đã chỉnh sửa; kiểm tra `--force` riêng vì nó có thể phá local policy/config.

#### `loadRoutesFrom()`

```php
$this->loadRoutesFrom(__DIR__.'/../routes/web.php');
// Output: route package được nạp khi provider boot; authorization/middleware nằm trong route contract.
```

**Bản chất.** `loadRoutesFrom()` load route file một lần trong application boot và tôn trọng route cache lifecycle. Nó không tự thêm auth, tenant scope hay prefix mà package chưa khai báo.

**Khi dùng.** Dùng cho route nội bộ package với name/prefix/middleware ổn định; để consumer opt-out hoặc override khi cần.

> [!WARNING]
> Khi kiểm tra, route không public nhầm khi discovery bật và route cache rebuild đúng; route registration không phải authorization boundary.

#### `loadViewsFrom()`

```php
$this->loadViewsFrom(__DIR__.'/../resources/views', 'courier');
return view('courier::dashboard');
// Output: view namespace `courier::` resolve được và consumer override path được ưu tiên.
```

**Bản chất.** `loadViewsFrom()` đăng ký namespace view package, cho phép app override view cùng namespace. Nó không validate path động từ user input.

**Khi dùng.** Dùng cho UI package có fallback mặc định và extension seam rõ. Giữ data preparation/authorization ngoài Blade.

> [!NOTE]
> Khi kiểm tra, package view dùng được khi chưa publish và override của consumer không làm rơi vào path ngoài allowlist.

#### `loadTranslationsFrom()`

```php
$this->loadTranslationsFrom(__DIR__.'/../lang', 'courier');
$label = __('courier::messages.retry');
// Output: key được resolve theo locale hiện tại và fallback của app/package.
```

**Bản chất.** `loadTranslationsFrom()` đăng ký translation namespace của package; consumer có thể override key theo load order/namespace.

**Khi dùng.** Dùng cho package cần đa ngôn ngữ, giữ key ổn định và fallback rõ. Không lưu secret, feature flag hoặc config mutable trong translation file.

> [!NOTE]
> Khi kiểm tra, locale thiếu key rơi về fallback có chủ đích; test locale package và locale consumer override khi release.

#### `publishesMigrations()`

```php
$this->publishesMigrations([
    __DIR__.'/../database/migrations' => database_path('migrations'),
]);
// Output: migration package được publish với timestamp mới; app chịu trách nhiệm chạy migrate.
```

**Bản chất.** `publishesMigrations()` đưa migration vào app consumer để migration runner của app quản lý. Nó không tự đảm bảo schema đã migrate hoặc rollback an toàn.

**Khi dùng.** Dùng khi package cần schema do consumer sở hữu và review trong deployment. Thiết kế migration backward-compatible với rolling release.

> [!WARNING]
> Khi kiểm tra, publish không tạo duplicate migration class/timestamp; destructive schema change cần expand/contract plan.

#### `commands()`

```php
$this->commands([SyncCourierCatalog::class]);
// Output: Artisan nhận command khi chạy trong console; service handler vẫn có thể gọi độc lập.
```

**Bản chất.** `commands()` đăng ký command class với Artisan, thường chỉ cần trong console bootstrap. Nó không biến command thành queue job hoặc application service.

**Khi dùng.** Dùng cho package CLI/admin workflow; command parse input rồi gọi service, giữ side effect/idempotency ở layer domain.

> [!NOTE]
> Khi kiểm tra, command có exit code/error contract rõ và HTTP boot không load console-only dependency; test command qua consumer-like app.

#### `runningInConsole()`

```php
if ($this->app->runningInConsole()) {
    $this->commands([SyncCourierCatalog::class]);
}
// Output: console-only registration không chạy trong HTTP application bootstrap.
```

**Bản chất.** `runningInConsole()` cho biết bootstrap hiện tại có phải CLI hay không. Nó không cho biết worker là queue, scheduler hay command nào và không thay authorization.

**Khi dùng.** Dùng để tránh load CLI-only integration trong web request. Không dùng để bỏ qua policy hoặc suy luận mọi console invocation đều trusted.

> [!NOTE]
> Khi kiểm tra, HTTP request không đăng ký console-only behavior còn CLI/worker có capability cần thiết; test cả `artisan` và HTTP kernel.

## Routes, migrations và operational compatibility

#### Route registration thay cho `down()`

```php
$this->loadRoutesFrom(__DIR__.'/../routes/web.php');

// Package service provider không nên tự “down” route/config khi app đang boot.
// Output: route được đăng ký một lần theo provider lifecycle.
```

**Bản chất.** Package route registration là lifecycle của provider; Laravel không có `down()` đối xứng để tự tháo routes khi application boot. Các migration rollback/teardown phải là command/schema concern riêng, không nhúng vào provider.

**Khi dùng.** Dùng `loadRoutesFrom()` với prefix/name/middleware contract rõ và authorize trong route/controller. Không gọi destructive cleanup trong `boot()` hoặc giả định package có thể tự undo route đã load.

> [!NOTE]
> Khi kiểm tra, route registration không có destructive side effect; cleanup chạy qua explicit command/migration với authorization vận hành.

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
// Output: fake binding được dùng trong test và config file được publish thành công; không gọi provider thật.
```

Tách unit test domain/service khỏi feature test provider/route/migration. CI nên chạy test trên matrix PHP/Laravel, Pint, static analysis và consumer workbench. Fake framework services không thay integration test cho HTTP provider, database driver hoặc filesystem adapter thực.

Với package tạo cache riêng, đăng ký `optimizes(optimize: ..., clear: ...)` để deploy optimization/clear có lifecycle nhất quán. Với package có daemon, `reloads(...)` cho phép framework gọi command tương ứng khi `artisan reload` được chạy; command vẫn phải phối hợp đúng với Supervisor/container process manager.

## Versioning và release checklist

- SemVer major khi breaking public API/config/schema; document deprecation path trước khi xóa.
- Test composer constraints thật; không khai `illuminate/*` range rộng hơn package đã xác minh.
- Bump changelog, migration/config docs, upgrade notes và `composer.lock` workbench dependency khi cần.
- Thử package install/update/remove và `dont-discover`; kiểm tra published files có thể overwrite.
- Rà license, README install/setup, minimum PHP, Laravel support matrix, security reporting và release tag.

## Ví dụ trọng tâm

API này minh họa package provider seam, publishing and compatibility.

```php
public function boot(): void
{
    $this->publishes([__DIR__.'/../config/package.php' => config_path('package.php')]);
}
// Output: package provider đăng ký publishing khi package được load.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `register()` | Bind/config deterministic | Chạy trước boot; không I/O hoặc resolve dependency quá sớm |
| `boot()` | Load routes/resources/commands | Chạy sau registration; không mutate business data |
| `publishes()` | Consumer cần sở hữu artifact | Tạo app-owned fork, upgrade phải diff/migrate |

## Lưu ý khi sử dụng

> [!WARNING]
> Provider discovery, publishing và Testbench là các contract riêng; không phụ thuộc app host tình cờ.

## Tham khảo

- [Laravel Package Development](https://laravel.com/docs/13.x/packages)
- [Service Providers](https://laravel.com/docs/13.x/providers)
- [Laravel API documentation: ServiceProvider](https://api.laravel.com/docs/13.x/Illuminate/Support/ServiceProvider.html)
- [Orchestra Testbench](https://packages.tools/testbench)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
