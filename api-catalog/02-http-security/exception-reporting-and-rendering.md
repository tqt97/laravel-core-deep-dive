# Exception reporting, rendering và HTTP error contract

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải tách report/log, render exception và final response; không xem log thành công là bằng chứng client đã nhận response đúng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Report và render là hai việc khác nhau](#report-va-render-la-hai-viec-khac-nhau)
- [Cấu hình callbacks trong Laravel 13](#cau-hinh-callbacks-trong-laravel-13)
- [`dontReport`, throttling và chống log storm](#dontreport-throttling-va-chong-log-storm)
- [Custom render, status và JSON negotiation](#custom-render-status-va-json-negotiation)
- [Final response hook và lỗi cần giữ status](#final-response-hook-va-loi-can-giu-status)
- [Kiểm thử có giá trị](#kiem-thu-co-gia-tri)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `report($e)` | Gửi exception vào reporter rồi để caller quyết định recovery | Không tự tạo response, retry hoặc rollback |
| `abort(404)` | Ném HTTP exception đã có status | Dùng cho request boundary; không thay Policy/domain exception |
| `render()` | Chuyển exception type thành response | Giữ content negotiation và không lộ internal detail |
| `respond()` | Chỉnh response sau khi renderer chạy | Giữ status/redirect semantics; áp điều kiện hẹp |
| `dontReport()` / `dontReportDuplicates()` | Giảm noise trong error reporting | Không được nuốt lỗi cần audit hoặc alert |
| `throttle()` | Giảm log storm/error tracker flood | Không thay monitoring và root-cause fix |

## Report và render là hai việc khác nhau


#### `report($e)`

```php
try {
    $payment->capture();
} catch (PaymentProviderUnavailable $e) {
    report($e);

    return response()->json([
        'message' => 'Payment provider is temporarily unavailable.',
    ], 503);
}

// Output: exception được gửi tới reporter; response vẫn do caller tạo.
```

**Bản chất.** `report($e)` chỉ ghi nhận lỗi/telemetry và không biến lỗi thành response thành công. Nó không tự retry, rollback hoặc thay thế response renderer.

**Khi dùng.** Gọi ở boundary đã chọn recovery contract; tránh report cùng exception nhiều lần nếu handler sau đó cũng tự report. Không gửi token, SQL, raw provider body hoặc PII dư thừa vào context.

> [!NOTE]
> Assert `report($e)` không đổi status/body và không nuốt exception contract của caller. Context gửi reporter phải redact token, cookie, authorization header, SQL bind và provider body trước khi logger/error tracker nhận.

#### `abort(404)`

```php
abort(404, 'Invoice not found.');

// Output: Laravel ném HTTP exception và dừng flow; renderer chọn HTML/JSON.
```

**Bản chất.** `abort()` là shortcut cho HTTP exception đã biết, thường dùng cho 404/403/401. Status và message được chuyển tới exception handler; nó không tự thực hiện query, policy hay audit.

**Khi dùng.** Dùng ở request boundary khi lỗi đã có semantics HTTP rõ. Với quyền trên model, ưu tiên Policy/Gate; với lỗi domain bất ngờ, để exception type đi qua handler thay vì biến thành 404 tùy tiện.

> [!NOTE]
> `abort()` phù hợp khi status đã là một phần của contract, như resource missing sau scope query. Không dùng để bắt mọi `Throwable` thành 404; test HTML/JSON negotiation và bảo đảm policy vẫn là nơi quyết định 403.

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
// Output: exception có context request_id và API request được chọn JSON negotiation.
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
// Output: các field nhạy cảm không được flash lại vào session khi validation/exception redirect xảy ra.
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
// Output: NotFound không gửi reporter; exception instance trùng được dedupe; lỗi còn lại sampling 1%.
```

#### `dontReport()`

```php
$exceptions->dontReport([ExpectedClientInputException::class]);
// Output: exception type này không đi vào reporter mặc định nhưng vẫn có thể được render thành 4xx.
```

**Bản chất.** `dontReport()` lọc exception type khỏi reporting pipeline, không biến exception thành success và không ngăn handler render response. Nếu exception có side effect audit riêng, side effect đó vẫn phải được thực hiện ở boundary phù hợp.

**Khi dùng.** Dùng cho lỗi client dự kiến hoặc exception noise không mang giá trị alert. Không dùng cho authorization/payment/data-integrity failure nếu đội vận hành cần biết; hãy phân biệt “không report” với “không xử lý”.

> [!WARNING]
> Test cả hai đường: reporter không nhận exception nhưng HTTP response vẫn giữ status/error contract. Đừng đưa toàn bộ `HttpException` vào `dontReport()` chỉ để làm dashboard sạch.

#### `dontReportDuplicates()`

```php
$exceptions->dontReportDuplicates();
// Output: cùng một exception instance chỉ được report một lần trong lifecycle xử lý.
```

**Bản chất.** `dontReportDuplicates()` chống report lặp của cùng exception instance; nó không deduplicate các exception khác nhau có cùng message, request hoặc fingerprint.

**Khi dùng.** Dùng khi exception được report ở nhiều boundary như service, job và handler nhưng vẫn muốn giữ một event. Với error tracker cần grouping theo fingerprint, cấu hình deduplication ở tracker riêng.

> [!NOTE]
> Test cùng object được report hai lần và hai object có cùng message. Không coi API này là cơ chế chống log storm hoặc thay thế throttling/alert policy.

#### `throttle()`

```php
$exceptions->throttle(fn (Throwable $e) => Lottery::odds(1, 100));
// Output: chỉ một phần exception được gửi reporter; response handling vẫn diễn ra đầy đủ.
```

**Bản chất.** `throttle()` quyết định tần suất exception được report, thường bằng sampling/lottery; nó giảm noise và chi phí nhưng làm mất một phần event khỏi reporter.

**Khi dùng.** Dùng cho lỗi lặp có volume cao sau khi đã có metric tổng hợp hoặc counter đáng tin. Giữ tỷ lệ 100% cho lỗi bảo mật, mất dữ liệu, payment hoặc alert cần forensic; sampling không phù hợp audit.

> [!WARNING]
> Sampling không được làm mất tín hiệu cần paging. Test tỷ lệ thực tế, behavior nhiều node và đảm bảo metric/count vẫn ghi nhận toàn bộ occurrence nếu reporter chỉ nhận sample.

- `dontReport`: không gửi exception vào reporter mặc định; exception vẫn có thể được render. Không dùng cho lỗi cần alert/audit.
- `dontReportDuplicates`: giảm report lặp cùng instance, không phải dedup theo message/request.
- `throttle`: sampling/report throttling giảm noise và chi phí; không được dùng làm durable alert hoặc audit record.
- Exception có thể định nghĩa `report()`/`render()` riêng; return semantics cần rõ để default handler tiếp tục khi phù hợp.

Exception từ validation/auth/not-found thường là flow bình thường của HTTP, không nhất thiết phải gửi như lỗi production. Phân biệt error budget, expected client error và defect nội bộ.

## Custom render, status và JSON negotiation

#### `render()`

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
// Output: exception đúng type nhận JSON 503 hoặc HTML 503 tùy request negotiation.
```

**Bản chất.** `render()` map exception type sang `Response` ở exception handler; nếu callback trả response, nó thay default renderer cho type đó. Nếu callback không xử lý, Laravel tiếp tục renderer mặc định.

**Khi dùng.** Dùng để giữ error envelope ổn định theo domain exception và content negotiation. Chỉ map exception type cụ thể; lỗi bất ngờ nên đi qua default handler để không che root cause hoặc biến thành status sai.

> [!NOTE]
> Test JSON/HTML, exception subclass, callback trả `null` và status `503`/`4xx`. Không trả `$e->getMessage()`, stack trace hoặc raw provider body ra production.

Renderer trả `Response` thì thay default response cho type khớp; không trả value để Laravel default renderer xử lý tiếp. Không đưa `$e->getMessage()`, SQL, provider body, stack trace hay secret vào public response. JSON response nên có code ổn định để client xử lý; HTML error page không nên lộ debug khi production.

`shouldRenderJsonWhen()` định nghĩa content negotiation của exception handler; không thay API response normal paths. Test request với `Accept: application/json`, route prefix và browser navigation để tránh API trả HTML hoặc web trả JSON bất ngờ.

## Final response hook và lỗi cần giữ status


#### `respond()`

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
        if ($request->is('api/*') && $response->status() >= 500) {
            return response()->json([
                'message' => 'Internal server error.',
                'request_id' => $request->attributes->get('request_id'),
            ], $response->status());
        }

        return $response;
    });
});

// Output: response đã render được chỉnh ở boundary chung, status vẫn được giữ.
```

**Bản chất.** `respond()` chạy sau khi Laravel đã chọn renderer, nên phù hợp để thêm JSON envelope/header chung hoặc redirect đặc biệt. Nó không phải nơi để report hoặc quyết định lại authorization.

**Khi dùng.** Giữ nguyên status code, content negotiation và redirect semantics; chỉ thay response khi điều kiện hẹp. Production không trả stack trace, exception message hoặc provider payload.

> [!NOTE]
> Test cùng một exception qua JSON, HTML, redirect và status `401`/`403`/`404`/`500`: hook phải giữ status/content negotiation sau khi thêm envelope hoặc header. Không dùng `respond()` để biến mọi lỗi thành `200`, vì client sẽ coi failure là thành công và retry/audit policy có thể bị sai.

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

## Ví dụ trọng tâm

API này minh họa transport rendering, reporting and sensitive context.

```php
try {
    $service->charge($order);
} catch (Throwable $e) {
    report($e);
    throw $e;
}
// Output: exception được report theo policy, còn renderer quyết định representation HTTP.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `report($e)` | Ghi telemetry/log và giữ flow xử lý | Không tạo response cho client |
| `abort(...)` | Tạo HTTP exception đã biết | Không thay query hoặc policy decision |
| `render()` | Map exception thành response | Phải giữ content negotiation/status |
| `respond()` | Hook sau khi response đã được tạo | Không nên biến lỗi production thành stack trace |

## Lưu ý khi sử dụng

> [!WARNING]
> Một exception có thể được report thành công nhưng vẫn trả response sai nếu mapping không giữ status/content negotiation. Kiểm tra riêng log/context và HTTP response; redact authorization, cookie, SQL bindings và raw provider body trước khi gửi vào reporter.

## Tham khảo

- [Error Handling Laravel 13](https://laravel.com/docs/13.x/errors)
- [Exceptions API `dontFlash`](https://api.laravel.com/docs/13.x/Illuminate/Foundation/Configuration/Exceptions.html)
- [Logging context](https://laravel.com/docs/13.x/logging#contextual-information)
- [HTTP tests](https://laravel.com/docs/13.x/http-tests)

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
