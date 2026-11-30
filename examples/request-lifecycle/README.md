# Lab: lần theo vòng đời request trên Laravel 13

> Mục tiêu: quan sát thứ tự xử lý request và response bằng instrumentation tối thiểu. Hướng dẫn này chưa được chạy trong repo; dùng một ứng dụng Laravel 13 riêng, PHP 8.3+, pin framework trong `composer.lock`.

## Kết quả cần đạt

- Phân biệt entrypoint, application bootstrap, middleware, router và termination.
- Quan sát nhánh middleware short-circuit và exception.
- Biết log an toàn, không ghi nội dung request nhạy cảm.

## Chuẩn bị trong ứng dụng Laravel

1. Tạo middleware `TraceLifecycle` trong ứng dụng theo cách của skeleton đang dùng.
2. Đăng ký nó tạm thời ở global middleware trong `bootstrap/app.php`.
3. Thêm route thử nghiệm dưới đây vào `routes/web.php`.
4. Bật log local và dùng `tail -f storage/logs/laravel.log` hoặc xem log viewer tương ứng.

```php
use App\Http\Middleware\TraceLifecycle;
use Illuminate\Foundation\Configuration\Middleware;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->append(TraceLifecycle::class);
})
```

Nếu project đã có `withMiddleware`, thêm dòng vào closure đó thay vì khai báo closure thứ hai. Khi hoàn thành lab, gỡ instrumentation hoặc giới hạn ở local.

## Middleware đo pipeline

```php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class TraceLifecycle
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = bin2hex(random_bytes(6));
        $start = hrtime(true);

        Log::debug('trace.enter', [
            'trace_id' => $id,
            'method' => $request->method(),
            'path' => $request->path(),
        ]);

        try {
            $response = $next($request);
            $response->headers->set('X-Trace-Id', $id);

            return $response;
        } finally {
            Log::debug('trace.leave', [
                'trace_id' => $id,
                'route' => $request->route()?->getName(),
                'duration_ms' => (hrtime(true) - $start) / 1_000_000,
            ]);
        }
    }
}
```

`finally` cho thấy pipeline đã thoát kể cả khi `$next` ném exception, nhưng không cung cấp status code trong nhánh exception. Không log query string/body/cookie/token. Chỉ dùng trace ID ngẫu nhiên để nối các dòng log của bài lab.

## Ba route quan sát

```php
use Illuminate\Support\Facades\Route;

Route::get('/lab/lifecycle/ok', fn () => response()->json(['ok' => true]))
    ->name('lab.lifecycle.ok');

Route::get('/lab/lifecycle/early', fn () => response('short-circuit'))
    ->middleware(StopLifecycleRequest::class);

Route::get('/lab/lifecycle/exception', function () {
    throw new RuntimeException('Lifecycle lab exception');
});
```

Tạo middleware `StopLifecycleRequest` cho route thứ hai:

```php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class StopLifecycleRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        return response('blocked before route', 200);
    }
}
```

Mục tiêu của nhánh này là tạo response trước controller; không dùng exception chứa dữ liệu nhạy cảm.

## Quy trình quan sát

1. Gọi `/lab/lifecycle/ok`, lưu header `X-Trace-Id` và hai log `trace.enter`/`trace.leave`.
2. Gọi `/lab/lifecycle/early`; xác định middleware nào kết thúc request và route/controller nào không chạy.
3. Gọi `/lab/lifecycle/exception`; so sánh response exception với log `trace.leave`.
4. Đặt breakpoint/log ở `public/index.php`, `bootstrap/app.php`, `Application::handleRequest`, `Http\Kernel::handle`, `Router::dispatch` và `Http\Kernel::terminate` theo tag trong `composer.lock`.
5. Gửi nhiều request liên tiếp trong cùng runtime. Nếu dùng Octane, lặp cùng user và hai user khác nhau để tìm state mutable ngoài request scope.
6. So sánh request web với `php artisan list`: provider bootstrap dùng chung nhưng route HTTP/middleware không được chạy cho console command thông thường.

## Kết quả dự kiến

| Tình huống | Middleware vào/ra | Controller | HTTP result |
| --- | --- | --- | --- |
| Route thường | Có; phần sau `$next` chạy khi response quay về | Có | JSON 200 và trace header |
| Middleware kết thúc sớm | Middleware ngoài có thể vào/ra; middleware/controller nằm sau điểm dừng không chạy | Không | Response do middleware tạo |
| Exception trong destination | `finally` chạy khi stack unwind | Đã bắt đầu chạy | Exception handler quyết định response |
| Route không tồn tại | Global middleware vẫn thường bao request; route middleware không có route để gắn | Không | 404 sau exception rendering |

Thứ tự chính xác của global/route middleware phụ thuộc cấu hình, priority và phiên bản. Hãy ghi log thực tế thay vì suy ra từ vị trí đăng ký.

## Bài mở rộng

- Thêm middleware ngoài và trong, ghi `enter`, gọi `$next`, ghi `leave`; giải thích vì sao thứ tự unwind đảo chiều.
- Đo thời gian một lời gọi HTTP/database giả lập bằng instrument ở dependency boundary; tránh chỉ dựa vào tổng duration.
- Dùng `php artisan route:list -v` và route cache trong môi trường local, so sánh kết quả match; không kết luận cache thay đổi semantics.
- Thêm một terminable middleware theo contract của Laravel và log thời điểm terminate; so với thời điểm client nhận response. Không đưa công việc cần bảo đảm giao nhận vào hook này.

## Danh sách tự rà soát

- Trace ID không chứa định danh/ngữ liệu người dùng.
- Middleware không làm lộ token, query string hay body trong log.
- Instrumentation có thể gỡ dễ dàng và không bật mặc định production.
- Đã ghi Laravel/PHP/Octane/DB driver và commit/tag source dùng khi làm lab.
- Chưa chạy lab? Ghi rõ trạng thái đó; không đánh dấu runtime verified.

## Tham khảo

- [Laravel Request Lifecycle](https://laravel.com/docs/13.x/lifecycle)
- [Laravel Middleware](https://laravel.com/docs/13.x/middleware)
- [Application source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Application.php)
- [HTTP Kernel source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Http/Kernel.php)

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by request lifecycle. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với request lifecycle, cố ý tạo stale state or invalid transition. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của request lifecycle là correlation timeline and reset proof. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
