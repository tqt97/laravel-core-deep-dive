# Lab: container, provider và thay adapter

Mục tiêu: inject interface thay vì tự tạo implementation; kiểm tra `bind`, `singleton`, contextual binding và thay adapter bằng fake trong test. Áp dụng trên ứng dụng Laravel 12 (PHP 8.2+) hoặc Laravel 13 (PHP 8.3+) mới.

## Chuẩn bị

```bash
composer create-project laravel/laravel container-lab
cd container-lab
```

Tạo `app/Contracts/QuoteSource.php`:

```php
<?php
namespace App\Contracts;

interface QuoteSource
{
    public function quote(): string;
}
```

Tạo implementation `app/Services/ConfiguredQuoteSource.php`:

```php
<?php
namespace App\Services;

use App\Contracts\QuoteSource;
use Illuminate\Contracts\Config\Repository;

final class ConfiguredQuoteSource implements QuoteSource
{
    public function __construct(private Repository $config) {}

    public function quote(): string
    {
        return (string) $this->config->get('app.name', 'Laravel');
    }
}
```

Trong `app/Providers/AppServiceProvider.php`, đăng ký ở `register()`:

```php
use App\Contracts\QuoteSource;
use App\Services\ConfiguredQuoteSource;

public function register(): void
{
    $this->app->bind(QuoteSource::class, ConfiguredQuoteSource::class);
}
```

Tạo `app/Http/Controllers/QuoteController.php`:

```php
<?php
namespace App\Http\Controllers;

use App\Contracts\QuoteSource;
use Illuminate\Http\Response;

final class QuoteController
{
    public function __invoke(QuoteSource $source): Response
    {
        return response($source->quote());
    }
}
```

Thêm route `routes/web.php`:

```php
use App\Http\Controllers\QuoteController;
use Illuminate\Support\Facades\Route;

Route::get('/quote', QuoteController::class);
```

Chạy `php artisan serve`, mở `/quote`: output là `APP_NAME`. Thay `bind` bằng `singleton`, resolve `QuoteSource` hai lần qua `$app->make()` và so sánh identity (`===`). Sau đó thử `scoped` trong hai request của cùng worker nếu môi trường Octane/worker đang dùng; `php artisan serve` không chứng minh lifecycle worker dài hạn.

## Kiểm thử bằng fake

Tạo `tests/Feature/QuoteTest.php`:

```php
<?php

use App\Contracts\QuoteSource;

it('uses the quote source resolved by the container', function () {
    $this->app->instance(QuoteSource::class, new class implements QuoteSource {
        public function quote(): string { return 'fake quote'; }
    });

    $this->get('/quote')->assertOk()->assertSeeText('fake quote');
});
```

Chạy `php artisan test --filter=QuoteTest`. Nếu test gọi controller trực tiếp thay vì HTTP, test chưa kiểm tra route wiring. `instance()` ở đây thay binding cho test; không dùng fake mutable chung giữa test nếu không reset container.

## Bài mở rộng

- Tạo `MarkdownQuoteSource` và contextual binding riêng cho controller khác.
- Thử inject scalar constructor argument rồi cấu hình qua `when()->needs()->give()`.
- Viết test chứng minh hai lần resolve của `bind` tạo hai object, còn `singleton` cùng object.
- Tìm đúng source của `Container::build`/`resolveDependencies` trong `vendor` và ghi call stack debugger.

Phần lược bỏ: xác thực, database, network adapter và production observability. Chưa chạy lab trong repo này; các lệnh yêu cầu PHP/Composer và ứng dụng Laravel cục bộ.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by container provider. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với container provider, cố ý tạo singleton state leak or boot-order drift. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của container provider là fresh process, resolved graph and provider order. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
