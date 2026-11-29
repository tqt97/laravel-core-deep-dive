# Exception reporting, rendering và HTTP error contract

> Laravel 13.x · Ví dụ cấu hình ở `bootstrap/app.php`; Laravel có thể tự render HTML/JSON. Giữ exception handling ở transport boundary, không dùng custom renderer để che lỗi nghiệp vụ.

## Report và render là hai việc khác nhau

| API | Trách nhiệm | Kết quả |
| --- | --- | --- |
| Report | Ghi log/gửi error tracker/đính kèm context | Exception được quan sát; request vẫn tiếp tục throw/được render |
| Render | Chuyển exception thành HTTP/console response | Client nhận status/body phù hợp |
| `report($e)` | Báo exception thủ công rồi tiếp tục | Không tự xử lý lỗi; caller phải quyết định return/throw |
| `abort(404)` | Ném HTTP exception có status | Handler render theo HTML/JSON negotiation |

Đừng `report($e)` rồi trả success nếu caller tưởng thao tác đã hoàn tất; đừng custom render mọi `Throwable` thành 200/500 JSON thiếu phân loại. Preserve status và error contract theo exception type.

## Cấu hình callbacks trong Laravel 13

```php
use App\Exceptions\PaymentProviderUnavailable;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;
use Psr\Log\LogLevel;
use Throwable;

->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->report(function (PaymentProviderUnavailable $exception): void {
        // Gửi metric/alert có rate limit; không log token hoặc raw provider body.
    });

    $exceptions->level(PaymentProviderUnavailable::class, LogLevel::WARNING);

    $exceptions->context(fn () => [
        'request_id' => request()->attributes->get('request_id'),
    ]);

    $exceptions->shouldRenderJsonWhen(
        fn (Request $request, Throwable $exception): bool =>
            $request->is('api/*') || $request->expectsJson(),
    );
})
```

Callback `report` không mặc định thay thế logging mặc định. Dùng `stop()` hoặc trả `false` khi cố ý chặn report tiếp; cần kiểm tra duplicate logging nếu vừa tự log vừa để handler log. `context()` chỉ thêm metadata an toàn; không đặt cookie/session/token/PII dư thừa vào mọi exception log.

Với validation redirect của web, khai báo rõ field không được flash lại vào session bằng `dontFlash()`:

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->dontFlash([
        'current_password',
        'password',
        'password_confirmation',
        'one_time_code',
        'api_token',
    ]);
})
```

Danh sách phải khớp tên field của ứng dụng; tránh flash secrets/OTP ngay cả khi validation thất bại. Đây là bảo vệ old input, không thay việc redact logs hoặc tránh render giá trị trong HTML.

## `dontReport`, throttling và chống log storm

```php
use Illuminate\Support\Lottery;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->dontReport([NotFoundHttpException::class]);
    $exceptions->dontReportDuplicates();
    $exceptions->throttle(fn (Throwable $e) => Lottery::odds(1, 100));
})
```

- `dontReport`: không gửi exception vào reporter mặc định; exception vẫn có thể được render. Không dùng cho lỗi cần alert/audit.
- `dontReportDuplicates`: giảm report lặp cùng instance, không phải dedup theo message/request.
- `throttle`: sampling/report throttling giảm noise và chi phí; không được dùng làm durable alert hoặc audit record.
- Exception có thể định nghĩa `report()`/`render()` riêng; return semantics cần rõ để default handler tiếp tục khi phù hợp.

Exception từ validation/auth/not-found thường là flow bình thường của HTTP, không nhất thiết phải gửi như lỗi production. Phân biệt error budget, expected client error và defect nội bộ.

## Custom render, status và JSON negotiation

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (PaymentProviderUnavailable $e, Request $request) {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Dịch vụ thanh toán tạm thời không khả dụng.',
                'code' => 'payment_provider_unavailable',
            ], 503);
        }

        return response()->view('errors.payment-unavailable', status: 503);
    });
})
```

Renderer trả `Response` thì thay default response cho type khớp; không trả value để Laravel default renderer xử lý tiếp. Không đưa `$e->getMessage()`, SQL, provider body, stack trace hay secret vào public response. JSON response nên có code ổn định để client xử lý; HTML error page không nên lộ debug khi production.

`shouldRenderJsonWhen()` định nghĩa content negotiation của exception handler; không thay API response normal paths. Test request với `Accept: application/json`, route prefix và browser navigation để tránh API trả HTML hoặc web trả JSON bất ngờ.

## Final response hook và lỗi cần giữ status

`respond()` cho phép chỉnh response sau khi exception được render, hữu ích cho headers/redirect đặc biệt. Chỉ sửa status/body theo điều kiện chính xác; callback áp rộng có thể làm hỏng 404/403/422 và redirect semantics. Khi render view từ callback, truyền status rõ ràng.

| Tình huống | Phù hợp | Tránh |
| --- | --- | --- |
| Gắn context/đổi log level | `context`, `level` | Log toàn bộ request/session |
| Ẩn exception expected khỏi tracker | `dontReport`/`stop` | Nuốt lỗi rồi trả thành công giả |
| Lỗi provider có response cho client | `render` theo exception type | Trả raw provider message/body |
| API/browser khác error format | `shouldRenderJsonWhen` | Phụ thuộc `Accept` mơ hồ mà không test |
| Thay đổi response sau default render | `respond` | Ghi đè status cho mọi lỗi |

## Kiểm thử có giá trị

- Assert status/body cho exception từng domain class, bao gồm HTML và JSON.
- Assert report context không chứa secret và exception expected không report.
- Kiểm tra duplicate report/sampling không làm mất alert quan trọng.
- Test lỗi render tiếp tục qua default handler khi callback cố ý không xử lý.
- Không assert full stack trace/message nội bộ như API contract.

## Nguồn chính thức

- [Error Handling Laravel 13](https://laravel.com/docs/13.x/errors)
- [Exceptions API `dontFlash`](https://api.laravel.com/docs/13.x/Illuminate/Foundation/Configuration/Exceptions.html)
- [Logging context](https://laravel.com/docs/13.x/logging#contextual-information)
- [HTTP tests](https://laravel.com/docs/13.x/http-tests)
