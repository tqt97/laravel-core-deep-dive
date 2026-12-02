# Configuration, Logging và chẩn đoán

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Configuration và `.env`](#configuration-va-env)
- [Logging: channel, level và context](#logging-channel-level-va-context)
- [Log exception và correlation ID](#log-exception-va-correlation-id)
- [DB telemetry: query events và cumulative threshold](#db-telemetry-query-events-va-cumulative-threshold)
- [Cache, logging và production diagnosis](#cache-logging-va-production-diagnosis)
- [Health route: liveness và readiness](#health-route-liveness-va-readiness)
- [Chọn nhanh](#chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `DB::listen()` / `whenQueryingForLongerThan()` | Quan sát query và cumulative DB time | Sampling/redaction cần thiết; không log secrets/PII |
| `withRouting(health: '/up')` | Laravel đăng ký `/up` mặc định qua `withRouting(health: '/up')` | Đo query shape và tránh lazy loading ngoài ý muốn. |
| `env()` | Đọc environment trong config bootstrap | Không gọi trực tiếp trong runtime sau `config:cache` |
| `config()` / `Config::set()` | Đọc hoặc override config trong process | Long-lived worker có thể giữ override ngoài ý muốn |
| `Log::withContext()` / `Log::shareContext()` | Gắn correlation metadata vào log | Redact token/PII; phân biệt request-scoped với shared context |
| `withExceptions()` | Cấu hình report/render/throttle | Giữ error contract và content negotiation |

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
// Output: application đọc giá trị từ config repository; env được resolve ở config bootstrap.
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
// Output: managed queue capability được chọn khi runtime xác nhận Laravel Cloud.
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
// Output: structured warning được gửi tới channel `daily` với metadata đã chọn.
```

```php
// Middleware: context gắn xuyên các log channel trong request/job lifecycle phù hợp.
Log::shareContext(['request_id' => (string) $request->headers->get('X-Request-ID')]);
// Output: log records được resolve sau đó nhận correlation ID theo lifecycle đã cấu hình.
```

- Dùng level theo khả năng hành động: `debug` chi tiết, `info` sự kiện thường, `notice/warning` bất thường cần theo dõi, `error/critical` lỗi cần xử lý.
- `Log::withContext()` bổ sung context cho logger/channel được chọn; `shareContext()` chia context qua các channel đã resolve. Không đưa token, password, session ID, raw payload cá nhân vào context.
- Context có thể tồn tại lâu hơn một request ở Octane/queue worker nếu không được quản lý; ưu tiên middleware/job lifecycle tích hợp, tránh tự đặt static/global mutable context.
- Message và context là dữ liệu vận hành; dùng ID có thể tra cứu thay vì serialize cả model/request/exception tùy tiện.

#### `Log::withContext(...)` và `Log::shareContext(...)`

```php
Log::withContext(['request_id' => $requestId])->warning('Invoice retrying', [
    'invoice_id' => $invoiceId,
]);

Log::shareContext(['release' => $releaseId]);
// Output: context được gắn vào logger hiện tại hoặc chia cho các logger/channel được resolve sau đó.
```

**Bản chất.** `withContext()` bổ sung metadata cho logger/channel hiện tại; `shareContext()` chia metadata qua các channel được resolve trong scope ứng dụng. Đây là logging context, không phải distributed-tracing propagation hoặc durable audit record.

**Khi dùng.** Dùng `withContext()` cho request/job-local correlation ID; dùng `shareContext()` khi mọi channel trong cùng lifecycle cần cùng release/tenant marker. Gắn lifecycle cleanup rõ ràng trong Octane/queue worker.

> [!WARNING]
> Khi kiểm tra, log ở channel đích có correlation ID nhưng không có token/password/PII dư thừa; test nhiều request trên cùng worker để chắc context cũ không rò sang actor tiếp theo.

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
// Output: lỗi được report ở boundary này rồi rethrow để caller quyết định retry/rollback.
```

Không log rồi nuốt exception nếu luồng gọi cần retry/rollback. Nếu log rồi rethrow, tránh duplicate error logging tại mọi layer; chọn một boundary làm nơi ghi stack trace. Đừng giả định log đã ghi nghĩa là alert đã gửi hoặc dữ liệu đã durable: phụ thuộc handler, buffer, retention và backend.

#### `withExceptions(...)`

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->reportable(fn (PaymentGatewayUnavailable $e) => true);
    $exceptions->renderable(fn (PaymentGatewayUnavailable $e, $request) =>
        response()->json(['error' => 'payment_unavailable'], 503)
    );
})
// Output: exception được report/render theo policy; response không lộ message/provider detail nội bộ.
```

**Bản chất.** `withExceptions()` cấu hình exception pipeline: reporting, rendering, throttling và duplicate suppression. `reportable` quyết định observability; `renderable` quyết định HTTP response contract, không tự retry transaction hoặc notify provider.

**Khi dùng.** Dùng để đặt policy ở application bootstrap và giữ response theo content negotiation. Giữ domain exception riêng với lỗi hạ tầng để status, log level và retry decision không bị trộn.

> [!NOTE]
> Khi kiểm tra, cùng exception có report đúng số lần và response đúng media type/status; không trả `$e->getMessage()`/stack trace cho client nếu message có secret, path hoặc provider payload.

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
// Output: cumulative query budget vượt ngưỡng sẽ tạo warning chứa connection và query cuối.
```

`QueryExecuted::$time` là thời lượng của query cuối kích hoạt ngưỡng, không phải thời lượng tích lũy; tên `last_query_ms` giúp tránh đọc nhầm. Cumulative monitor chỉ báo tổng query time đã vượt ngưỡng. Sample/rate-limit telemetry để tránh log storm. SQL text có thể chứa schema/table nhạy cảm; bindings có thể chứa PII/secret nên mặc định không log chúng. Query duration không đo queue wait, network, hydration hay toàn request.

## Cache, logging và production diagnosis


#### `DB::listen`

```php
DB::listen(function (QueryExecuted $query): void {
    if ($query->time > 100) {
        Log::warning('Slow query', [
            'sql' => $query->toRawSql(),
            'time_ms' => $query->time,
        ]);
    }
});

// Output: callback nhận từng query; chỉ log metadata đã redact.
```

**Bản chất.** `DB::listen()` đăng ký observer cho từng query trên connection hiện hành. Đây là telemetry hook, không phải query optimizer và không nên biến thành logging toàn bộ SQL ở production.

**Khi dùng.** Dùng trong diagnostics, test query count hoặc sampling slow query. Redact bindings/PII, giới hạn volume và giải phóng listener nếu đăng ký động trong test.

> [!NOTE]
> Khi kiểm tra, mỗi query phù hợp đều tạo một telemetry event, còn query dưới threshold không tạo cảnh báo; listener không được làm request fail vì logging exception.

#### `DB::whenQueryingForLongerThan(...)`

```php
DB::whenQueryingForLongerThan(500, function ($connection, QueryExecuted $event): void {
    Log::warning('Database budget exceeded', [
        'connection' => $connection->getName(),
        'last_query_ms' => $event->time,
    ]);
});
// Output: callback chạy khi cumulative query time của connection vượt 500ms trong execution hiện tại.
```

**Bản chất.** `whenQueryingForLongerThan()` theo dõi tổng thời gian query trong execution rồi gọi callback khi ngân sách vượt ngưỡng; `$event->time` vẫn là thời lượng query vừa kết thúc, không phải tổng.

**Khi dùng.** Dùng để phát hiện request/job có DB budget vượt SLO. Kết hợp `DB::listen()` khi cần fingerprint từng query; không dùng callback này để chẩn đoán index hoặc đo toàn bộ latency HTTP.

> [!WARNING]
> Khi kiểm tra, phải phân biệt một query cuối chậm với cumulative budget đã vượt; log callback phải rate-limit/redact và không được query thêm database, nếu không telemetry tự làm tăng DB time.

| Câu hỏi | Công cụ | Điều công cụ không chứng minh |
| --- | --- | --- |
| Config nào đã load? | `config:show`, deploy diagnostics | Không nên public secret/config nội bộ |
| Request/job nào tạo log? | Correlation ID + structured context | Không bảo đảm tracing xuyên service nếu chưa propagate |
| Query nào chậm? | `DB::listen`, `whenQueryingForLongerThan` | Không tự chỉ ra index/root cause |
| App đang lỗi gì? | Laravel exception reporting + log channel | Không thay alerting, SLO, retention hoặc incident workflow |
| Worker dùng config mới chưa? | Restart/reload worker có kiểm soát | Worker hiện hữu có thể đang giữ config/service state cũ |

## Health route: liveness và readiness


#### `withRouting(health: '/up')`

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')
    ->create();

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

public function boot(): void
{
    Event::listen(DiagnosingHealth::class, function (): void {
        DB::select('select 1');
    });
}
// Output: health route `/up` được đăng ký; dependency checks bổ sung qua DiagnosingHealth.
```

**Bản chất.** Laravel đăng ký `/up` mặc định qua `withRouting(health: '/up')`. Route trả `200` nếu ứng dụng boot không có exception; Laravel phát event `DiagnosingHealth` để ứng dụng thêm kiểm tra dependency.

**Khi dùng.** Dùng làm liveness probe mặc định; thêm dependency check tối thiểu cho readiness khi orchestration cần biết DB/broker có sẵn.

> [!NOTE]
> Khi kiểm tra, probe trả 200 khi boot/dependency check thành công và lỗi khi check bắt buộc throw; không đưa exception detail, DSN hoặc credential vào response health.

Probe này làm `/up` gần với **readiness** hơn: DB lỗi thì exception khiến probe thất bại. Nếu nền tảng cần **liveness** để quyết định restart process, chỉ kiểm tra app boot thường an toàn hơn; DB down không nhất thiết có nghĩa PHP process bị kẹt. Tránh check đồng bộ nhiều dependency chậm trên mọi probe: đặt timeout thấp, chỉ kiểm tra dependency thiết yếu, và để monitor có timeout/backoff để probe không khuếch đại sự cố. Không trả thông tin exception/credential ra response.

`/up` không tự xác nhận queue đang tiêu thụ, scheduler đang chạy, replica đang bắt kịp hay một luồng nghiệp vụ hoàn tất. Theo dõi worker/queue và SLO riêng; bảo vệ route nếu môi trường yêu cầu endpoint nội bộ, đồng thời bảo đảm load balancer/orchestrator vẫn truy cập được.

## Chọn nhanh


#### `env()`

```php
$billingUrl = env('BILLING_URL', 'https://billing.example.test');

// Chỉ đặt trong config/*.php; application code đọc config('services.billing.url').
// Output: giá trị được resolve khi config bootstrap.
```

**Bản chất.** `env()` đọc process environment/.env trong giai đoạn cấu hình. Khi config đã cache, `.env` không được load như nguồn runtime tùy ý.

**Khi dùng.** Dùng trong config file để chuyển environment thành application config; không gọi trong controller/service để đọc secret động.

> [!NOTE]
> Khi kiểm tra, cùng release cho kết quả ổn định sau `config:cache`; test riêng trường hợp `.env` thay đổi nhưng config artifact chưa rebuild để tránh chẩn đoán nhầm.

#### `Config::set(...)`

```php
$previous = config('services.billing.timeout');
Config::set('services.billing.timeout', 1);
$timeout = config('services.billing.timeout');
Config::set('services.billing.timeout', $previous);

// Output: repository config đổi trong process hiện tại rồi được khôi phục thủ công.
```

**Bản chất.** `Config::set()` mutate config repository trong memory; nó không ghi `.env`, không sửa config cache artifact và không lan sang process khác. Trong worker sống lâu, mutation tồn tại cho tới khi được reset hoặc worker bị recycle.

**Khi dùng.** Dùng trong test, bootstrap có kiểm soát hoặc một scope runtime thật sự cần override. Với application code, đọc bằng `config()` và đưa environment vào config file; không set theo user/tenant trong singleton dùng chung.

> [!WARNING]
> Khi kiểm tra, request/job sau không nhìn thấy override của scope trước và config cache trên disk không đổi. Nếu test thay config mà không restore, các test sau có thể pass/fail phụ thuộc thứ tự chạy.

#### `config()`

```php
$timeout = config('services.billing.timeout', 3);

// Output: đọc application config đã cache/merge, ổn định trong process hiện tại.
```

**Bản chất.** `config()` đọc config repository theo dot path; đây là abstraction runtime nên tương thích với `config:cache`. `Config::set()` chỉ mutate process hiện tại và không tự persist file.

**Khi dùng.** Dùng `config()` trong application code. Chỉ dùng `Config::set()` trong test/controlled bootstrap và reset state khi worker/test process sống lâu.

> [!NOTE]
> Khi kiểm tra, `config()` đọc được giá trị đã cache còn `Config::set()` chỉ đổi repository trong process; worker lâu sống phải reset override sau test/request scope.

- Config tĩnh theo môi trường: `env()` trong config, application đọc bằng `config()`.
- Cần tìm một request qua nhiều log: correlation ID allowlisted, propagation có kiểm soát.
- Điều tra query: lưu fingerprint, connection, duration; chỉ bật sampling/verbosity phù hợp.
- Cần audit không thể sửa/xóa: dùng audit store có integrity/retention riêng, không coi application log là audit ledger.

## Ví dụ trọng tâm

API này minh họa release configuration, cache lifecycle and diagnostics.

```php
config(['services.payments.timeout' => 3]);
$value = config('services.payments.timeout');
// Output: runtime đọc config đã resolve; config:cache thay đổi lifecycle của env loading.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `env()` | Chuyển process environment thành config trong bootstrap | Không dùng trong application runtime sau `config:cache` |
| `config()` | Đọc giá trị application config ở runtime | Ổn định với config cache; không tự đọc `.env` mới |
| `DB::listen()` | Quan sát từng query và fingerprint slow query | Không đo toàn request hoặc chỉ ra root cause/index |
| `whenQueryingForLongerThan()` | Phát hiện cumulative DB budget vượt ngưỡng | Callback nhận query cuối, không phải tổng duration |
| `/up` health route | Liveness/readiness probe có chủ đích | Không chứng minh queue, scheduler hoặc business flow khỏe |

## Lưu ý khi sử dụng

> [!WARNING]
> config cache là release artifact; logging/context/health probe là observability boundary khác.

## Tham khảo

- [Configuration](https://laravel.com/docs/13.x/configuration)
- [Logging](https://laravel.com/docs/13.x/logging)
- [Database query events và monitoring](https://laravel.com/docs/13.x/database#listening-for-query-events)
- [Context](https://laravel.com/docs/13.x/context)
- [Deployment](https://laravel.com/docs/13.x/deployment)
- [Health route và `DiagnosingHealth`](https://laravel.com/docs/13.x/deployment#the-health-route)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
