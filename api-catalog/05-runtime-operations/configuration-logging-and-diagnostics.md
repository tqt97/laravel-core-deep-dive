# Configuration, Logging và chẩn đoán

> Laravel 13.x · Đối chiếu configuration/logging docs và framework branch ngày 29-11-2026. `.env`, config cache, worker lifecycle và log backend có semantics triển khai riêng.

## Configuration và `.env`

```php
// config/services.php
return [
    'billing' => [
        'base_url' => env('BILLING_BASE_URL', 'https://billing.example.test'),
        'timeout' => (int) env('BILLING_TIMEOUT', 3),
    ],
];

// Trong application code:
$baseUrl = config('services.billing.base_url');
$timeout = config('services.billing.timeout');
```

Chỉ gọi `env()` trong config files. Sau `config:cache`, Laravel không load `.env` trên request/Artisan; gọi `env()` trực tiếp trong service có thể trả null/giá trị process environment khác. Đọc bằng `config()` để tương thích cache và test override.

| Lệnh/API | Tác dụng | Cẩn trọng |
| --- | --- | --- |
| `config('a.b', $default)` | Đọc config theo dot path | Không thay env lookup ở runtime |
| `Config::set('a.b', $value)` | Thay config trong process hiện tại | Worker long-lived có thể giữ state nếu không reset |
| `config:cache` | Tạo cache config cho deploy | Build sau khi secrets/environment đúng; verify rollback/cache invalidation |
| `config:clear` | Xóa cached config | Thường dùng local/deploy recovery; không chạy tùy tiện trên node đang phục vụ |
| `config:show` | Inspect giá trị config | Không paste output có secret vào issue/log |

Không commit secret thật vào `.env`, config cache artifact hay log. `.env.example` chỉ chứa placeholder; production secret nên inject qua secret manager/runtime environment.

### Nhận diện Laravel Cloud ở runtime

Laravel 13 cung cấp `Illuminate\Support\Facades\Cloud` để kiểm tra môi trường Cloud và managed queue:

```php
use Illuminate\Support\Facades\Cloud;

if (Cloud::hosted() && Cloud::usesManagedQueues()) {
    $queueConnection = Cloud::queue();
}
```

`hosted()` và `usesManagedQueues()` là capability/runtime detection để chọn tích hợp hoặc diagnostics, không thay cấu hình queue chuẩn và không phải kiểm tra sức khỏe broker. Chỉ gọi `queue()` khi managed queue được cấu hình; tránh dùng nhánh này để âm thầm bỏ qua queue trong môi trường khác. Với code chạy ngoài Laravel Cloud, giữ cấu hình connection tường minh và kiểm tra package/framework version đang deploy.

## Logging: channel, level và context

```php
use Illuminate\Support\Facades\Log;

Log::channel('daily')->warning('Payment provider timeout', [
    'payment_id' => $payment->id,
    'provider' => 'example',
    'attempt' => $attempt,
]);
```

```php
// Middleware: context gắn xuyên các log channel trong request/job lifecycle phù hợp.
Log::shareContext(['request_id' => (string) $request->headers->get('X-Request-ID')]);
```

- Dùng level theo khả năng hành động: `debug` chi tiết, `info` sự kiện thường, `notice/warning` bất thường cần theo dõi, `error/critical` lỗi cần xử lý.
- `Log::withContext()` bổ sung context cho logger/channel được chọn; `shareContext()` chia context qua các channel đã resolve. Không đưa token, password, session ID, raw payload cá nhân vào context.
- Context có thể tồn tại lâu hơn một request ở Octane/queue worker nếu không được quản lý; ưu tiên middleware/job lifecycle tích hợp, tránh tự đặt static/global mutable context.
- Message và context là dữ liệu vận hành; dùng ID có thể tra cứu thay vì serialize cả model/request/exception tùy tiện.

## Log exception và correlation ID

```php
try {
    $gateway->capture($payment);
} catch (PaymentGatewayUnavailable $exception) {
    Log::error('Payment capture failed', [
        'payment_id' => $payment->id,
        'exception' => $exception,
    ]);

    throw $exception;
}
```

Không log rồi nuốt exception nếu luồng gọi cần retry/rollback. Nếu log rồi rethrow, tránh duplicate error logging tại mọi layer; chọn một boundary làm nơi ghi stack trace. Đừng giả định log đã ghi nghĩa là alert đã gửi hoặc dữ liệu đã durable: phụ thuộc handler, buffer, retention và backend.

## DB telemetry: query events và cumulative threshold

```php
// Đăng ký listener một lần trong boot() của ServiceProvider, không đăng ký mỗi request.
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

DB::listen(function (QueryExecuted $query): void {
    if ($query->time > 250) {
        Log::warning('Slow database query', [
            'connection' => $query->connectionName,
            'duration_ms' => $query->time,
            'sql_fingerprint' => hash('sha256', $query->sql),
        ]);
    }
});

DB::whenQueryingForLongerThan(500, function ($connection, QueryExecuted $event): void {
    Log::warning('Request spent too long querying database', [
        'connection' => $connection->getName(),
        'last_query_ms' => $event->time,
    ]);
});
```

`QueryExecuted::$time` là thời lượng của query cuối kích hoạt ngưỡng, không phải thời lượng tích lũy; tên `last_query_ms` giúp tránh đọc nhầm. Cumulative monitor chỉ báo tổng query time đã vượt ngưỡng. Sample/rate-limit telemetry để tránh log storm. SQL text có thể chứa schema/table nhạy cảm; bindings có thể chứa PII/secret nên mặc định không log chúng. Query duration không đo queue wait, network, hydration hay toàn request.

## Cache, logging và production diagnosis

| Câu hỏi | Công cụ | Điều công cụ không chứng minh |
| --- | --- | --- |
| Config nào đã load? | `config:show`, deploy diagnostics | Không nên public secret/config nội bộ |
| Request/job nào tạo log? | Correlation ID + structured context | Không bảo đảm tracing xuyên service nếu chưa propagate |
| Query nào chậm? | `DB::listen`, `whenQueryingForLongerThan` | Không tự chỉ ra index/root cause |
| App đang lỗi gì? | Laravel exception reporting + log channel | Không thay alerting, SLO, retention hoặc incident workflow |
| Worker dùng config mới chưa? | Restart/reload worker có kiểm soát | Worker hiện hữu có thể đang giữ config/service state cũ |

## Health route: liveness và readiness

Laravel đăng ký `/up` mặc định qua `withRouting(health: '/up')`. Route trả `200` nếu ứng dụng boot không có exception; Laravel phát event `DiagnosingHealth` để ứng dụng thêm kiểm tra dependency. Ví dụ đăng ký listener trong provider:

```php
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

public function boot(): void
{
    Event::listen(DiagnosingHealth::class, function (): void {
        DB::select('select 1');
    });
}
```

Probe này làm `/up` gần với **readiness** hơn: DB lỗi thì exception khiến probe thất bại. Nếu nền tảng cần **liveness** để quyết định restart process, chỉ kiểm tra app boot thường an toàn hơn; DB down không nhất thiết có nghĩa PHP process bị kẹt. Tránh check đồng bộ nhiều dependency chậm trên mọi probe: đặt timeout thấp, chỉ kiểm tra dependency thiết yếu, và để monitor có timeout/backoff để probe không khuếch đại sự cố. Không trả thông tin exception/credential ra response.

`/up` không tự xác nhận queue đang tiêu thụ, scheduler đang chạy, replica đang bắt kịp hay một luồng nghiệp vụ hoàn tất. Theo dõi worker/queue và SLO riêng; bảo vệ route nếu môi trường yêu cầu endpoint nội bộ, đồng thời bảo đảm load balancer/orchestrator vẫn truy cập được.

## Chọn nhanh

- Config tĩnh theo môi trường: `env()` trong config, application đọc bằng `config()`.
- Cần tìm một request qua nhiều log: correlation ID allowlisted, propagation có kiểm soát.
- Điều tra query: lưu fingerprint, connection, duration; chỉ bật sampling/verbosity phù hợp.
- Cần audit không thể sửa/xóa: dùng audit store có integrity/retention riêng, không coi application log là audit ledger.

## Nguồn chính thức

- [Configuration](https://laravel.com/docs/13.x/configuration)
- [Logging](https://laravel.com/docs/13.x/logging)
- [Database query events và monitoring](https://laravel.com/docs/13.x/database#listening-for-query-events)
- [Context](https://laravel.com/docs/13.x/context)
- [Deployment](https://laravel.com/docs/13.x/deployment)
- [Health route và `DiagnosingHealth`](https://laravel.com/docs/13.x/deployment#the-health-route)
