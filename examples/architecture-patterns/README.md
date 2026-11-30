# Lab: Strategy, container tags và Pipeline

Lab dùng Laravel 13.44.1, PHP 8.3+ và Pest theo skeleton mới. Bạn sẽ tính báo giá vận chuyển: container quản lý hai Strategy, resolver chọn theo quốc gia, pipeline validate draft → áp phí ship → tính thuế. Không có DB hay cổng vận chuyển thật.

## 1. Tạo ứng dụng

```bash
composer create-project laravel/laravel:^13.0 pattern-lab
cd pattern-lab
```

## 2. Contract và các Strategy

Tạo `app/Contracts/ShippingRate.php`:

```php
<?php
namespace App\Contracts;

interface ShippingRate
{
    public function supports(string $countryCode): bool;
    public function quoteMinor(): int;
}
```

Tạo `app/Shipping/DomesticShippingRate.php`:

```php
<?php
namespace App\Shipping;

use App\Contracts\ShippingRate;

final class DomesticShippingRate implements ShippingRate
{
    public function supports(string $countryCode): bool
    {
        return $countryCode === 'VN';
    }

    public function quoteMinor(): int
    {
        return 500;
    }
}
```

Tạo `app/Shipping/InternationalShippingRate.php`:

```php
<?php
namespace App\Shipping;

use App\Contracts\ShippingRate;

final class InternationalShippingRate implements ShippingRate
{
    public function supports(string $countryCode): bool
    {
        return $countryCode !== 'VN';
    }

    public function quoteMinor(): int
    {
        return 2500;
    }
}
```

Hai class thay thế cùng một thuật toán theo context. Giá trị cố định chỉ phục vụ lab; production cần cấu hình/bảng giá, trọng lượng, địa chỉ, hãng vận chuyển và currency policy.

## 3. Resolver và wiring trong container

Tạo `app/Shipping/ShippingRateResolver.php`:

```php
<?php
namespace App\Shipping;

use App\Contracts\ShippingRate;
use DomainException;

final class ShippingRateResolver
{
    public function __construct(private iterable $rates) {}

    public function quoteFor(string $countryCode): int
    {
        foreach ($this->rates as $rate) {
            if ($rate->supports($countryCode)) {
                return $rate->quoteMinor();
            }
        }

        throw new DomainException("No shipping rate for {$countryCode}.");
    }
}
```

Trong `app/Providers/AppServiceProvider.php` đăng ký tagged services ở `register()`:

```php
use App\Contracts\ShippingRate;
use App\Shipping\DomesticShippingRate;
use App\Shipping\InternationalShippingRate;
use App\Shipping\ShippingRateResolver;
use Illuminate\Foundation\Application;

public function register(): void
{
    $this->app->tag([
        DomesticShippingRate::class,
        InternationalShippingRate::class,
    ], ShippingRate::class);

    $this->app->singleton(
        ShippingRateResolver::class,
        fn (Application $app) => new ShippingRateResolver($app->tagged(ShippingRate::class)),
    );
}
```

Service provider đóng vai composition root: biết danh sách strategies và trao cho resolver; resolver không tự `new` concrete. Thứ tự tagged services có ý nghĩa nếu hai strategy cùng `supports()`; test điều kiện chồng lấp hoặc làm resolver báo ambiguity.

## 4. Passable và các pipe trong pipeline

Tạo `app/Shipping/QuoteDraft.php`:

```php
<?php
namespace App\Shipping;

final class QuoteDraft
{
    public readonly string $countryCode;
    public int $shippingMinor = 0;
    public int $taxMinor = 0;

    public function __construct(string $countryCode, public readonly int $subtotalMinor)
    {
        $this->countryCode = strtoupper($countryCode);
    }

    public function totalMinor(): int
    {
        return $this->subtotalMinor + $this->shippingMinor + $this->taxMinor;
    }
}
```

Tạo `app/Pipeline/ValidateQuote.php`:

```php
<?php
namespace App\Pipeline;

use App\Shipping\QuoteDraft;
use Closure;
use InvalidArgumentException;

final class ValidateQuote
{
    public function handle(QuoteDraft $draft, Closure $next): mixed
    {
        if (! preg_match('/^[A-Z]{2}$/', $draft->countryCode) || $draft->subtotalMinor < 0) {
            throw new InvalidArgumentException('Invalid quote input.');
        }

        return $next($draft);
    }
}
```

Tạo `app/Pipeline/ApplyShippingRate.php`:

```php
<?php
namespace App\Pipeline;

use App\Shipping\QuoteDraft;
use App\Shipping\ShippingRateResolver;
use Closure;

final class ApplyShippingRate
{
    public function __construct(private ShippingRateResolver $rates) {}

    public function handle(QuoteDraft $draft, Closure $next): mixed
    {
        $draft->shippingMinor = $this->rates->quoteFor($draft->countryCode);
        return $next($draft);
    }
}
```

Tạo `app/Pipeline/ApplyTax.php`:

```php
<?php
namespace App\Pipeline;

use App\Shipping\QuoteDraft;
use Closure;

final class ApplyTax
{
    public function handle(QuoteDraft $draft, Closure $next): mixed
    {
        $taxableMinor = $draft->subtotalMinor + $draft->shippingMinor;
        $draft->taxMinor = intdiv($taxableMinor * 10, 100);

        return $next($draft);
    }
}
```

`app/Shipping/QuoteOrder.php` điều phối flow:

```php
<?php
namespace App\Shipping;

use App\Pipeline\ApplyShippingRate;
use App\Pipeline\ApplyTax;
use App\Pipeline\ValidateQuote;
use Illuminate\Support\Facades\Pipeline;

final class QuoteOrder
{
    public function quote(QuoteDraft $draft): QuoteDraft
    {
        return Pipeline::send($draft)
            ->through([ValidateQuote::class, ApplyShippingRate::class, ApplyTax::class])
            ->thenReturn();
    }
}
```

Pipeline resolve pipes từ container, gọi method `handle`, chuyền draft qua `$next`. Nếu pipe không gọi `$next`, các bước sau không chạy; exception dừng flow và đi ra caller.

## 5. Route minh họa

Trong `routes/web.php`:

```php
use App\Shipping\QuoteDraft;
use App\Shipping\QuoteOrder;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

Route::post('/quote', function (Request $request, QuoteOrder $quotes) {
    $data = $request->validate([
        'country_code' => ['required', 'string', 'size:2'],
        'subtotal_minor' => ['required', 'integer', 'min:0'],
    ]);

    try {
        $draft = $quotes->quote(new QuoteDraft($data['country_code'], $data['subtotal_minor']));
    } catch (DomainException|InvalidArgumentException $exception) {
        return response()->json(['message' => $exception->getMessage()], 422);
    }

    return response()->json([
        'country_code' => $draft->countryCode,
        'subtotal_minor' => $draft->subtotalMinor,
        'shipping_minor' => $draft->shippingMinor,
        'tax_minor' => $draft->taxMinor,
        'total_minor' => $draft->totalMinor(),
    ]);
});
```

Endpoint chỉ để học composition và pipe flow. Không dùng `subtotal_minor` từ client trong commerce thật; giá phải được đọc từ catalog có thẩm quyền, quyền truy cập/tenant được xác minh, thuế và tiền tệ theo luật nghiệp vụ.

## 6. Kiểm tra qua HTTP và unit test

```bash
php artisan test
```

Ví dụ Pest trong `tests/Feature/ShippingQuoteTest.php`:

```php
use App\Shipping\QuoteDraft;
use App\Shipping\QuoteOrder;

it('selects domestic strategy and runs the quote pipeline in order', function () {
    $quote = app(QuoteOrder::class)->quote(new QuoteDraft('vn', 10000));

    expect($quote->countryCode)->toBe('VN')
        ->and($quote->shippingMinor)->toBe(500)
        ->and($quote->taxMinor)->toBe(1050)
        ->and($quote->totalMinor())->toBe(11550);
});

it('selects the international strategy', function () {
    $quote = app(QuoteOrder::class)->quote(new QuoteDraft('US', 10000));

    expect($quote->shippingMinor)->toBe(2500)
        ->and($quote->totalMinor())->toBe(13750);
});

it('rejects a negative subtotal before applying the strategy', function () {
    expect(fn () => app(QuoteOrder::class)->quote(new QuoteDraft('VN', -1)))
        ->toThrow(InvalidArgumentException::class);
});
```

Thêm HTTP test cho validation 422 và JSON output. Tách test resolver để xác nhận hành vi với quốc gia không được hỗ trợ hoặc điều kiện Strategy bị chồng lấp. Test chưa được chạy trong repo tài liệu này.

## 7. Bài mở rộng và đánh đổi

- Thêm `ExpressDomesticShippingRate`, đăng ký tag mới; không sửa resolver.
- Cho strategy nhận `QuoteDraft` thay `countryCode` nếu giá phụ thuộc trọng lượng/kích thước; giữ input contract nhỏ nhất đủ dùng.
- Đổi thứ tự pipes và quan sát tax calculation; viết test để thứ tự nghiệp vụ không bị đảo.
- Thử bỏ Pipeline, viết service tường minh rồi so sánh độ đọc hiểu/debug.
- Không thêm repository cho `ShippingRateResolver`: không có persistence cần trừu tượng hóa.

## Giới hạn

Không tích hợp DB, auth, currency rounding chuẩn kế toán, địa chỉ, provider ngoài hay cache. Chạy lab theo patch Laravel 13 trong ứng dụng và ghi kết quả; không suy ra runtime correctness từ ví dụ tài liệu.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by architecture patterns. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với architecture patterns, cố ý tạo pass-through facade or hidden dependency. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của architecture patterns là dependency graph and change-scenario test. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
