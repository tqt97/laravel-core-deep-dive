# Context, Process và Task Scheduling

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Context: truyền metadata qua request, job và log](#context-truyen-metadata-qua-request-job-va-log)
- [Process facade](#process-facade)
- [Schedule: lịch chạy và lock](#schedule-lich-chay-va-lock)
- [Chọn đúng cơ chế thực thi](#chon-ung-co-che-thuc-thi)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Context::add()` / `get()` / `scope()` | Truyền metadata trong execution scope | Không phải database/session/secret vault |
| `Context::dehydrating` / `hydrated` | Capture/restore metadata qua queue | Chỉ serialize dữ liệu an toàn, nhỏ và ổn định |
| `Process::run()` / `start()` | Chạy OS process sync/async | Không có durability/retry mặc định |
| `Process::pool()` / `concurrently()` | Chạy nhiều process song song | Khác PHP closure concurrency; chịu OS/resource limits |
| `Schedule::onOneServer()` / `withoutOverlapping()` | Tránh schedule chạy trùng | Cần shared cache lock và TTL hợp lý |
| `Schedule::runInBackground()` | Tách command khỏi scheduler process | Không thay queue/recovery contract |
| `Schedule::when()` / `skip()` | Điều kiện chạy task | Predicate phải deterministic và rẻ |

## Context: truyền metadata qua request, job và log

```php
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

Context::add([
    'request_id' => (string) Str::uuid(),
    'tenant_id' => $tenant->getKey(),
]);

Context::get('request_id');
Context::has('tenant_id');
Context::forget('tenant_id');
// Output: request_id đọc được, tenant_id bị xóa khỏi context hiện tại.
```

Laravel Context lưu metadata cho execution hiện tại, đưa dữ liệu công khai vào log context và có thể truyền context sang queued job. Đây là metadata quan sát/tracing, không phải nơi lưu business state, authorization source of truth hay session bền vững.

- `add` ghi/ghi đè; `addIf` chỉ thêm nếu chưa có.
- `get`, `has`, `missing`, `all`, `only`, `except`, `forget`, `pull` đọc và quản lý key.
- `push`/`pop` quản lý stack cho cùng key; `scope` tạm thay context trong callback rồi khôi phục.
- `addHidden`/`getHidden` giữ dữ liệu không được append vào logs và không lộ qua getter công khai; vẫn phải kiểm soát serialization/PII.
- `Context::dehydrating` và `Context::hydrated` hook vào lúc capture/restore context cho queue job.

Không thêm password, access token, payment data hoặc PII không cần thiết vào context logs. Dữ liệu public context có thể được đưa vào mọi log trong scope; “hidden” không phải mã hóa và không phải secret vault.

## Process facade

```php
$result = Process::path(base_path())
    ->timeout(30)
    ->run('php artisan about');

if ($result->failed()) {
    report($result->errorOutput());
}
// Output: ProcessResult chứa exit code/stdout/stderr; failure được report và không tự retry.
```

`Process::run` trả `ProcessResult`: `successful`, `failed`, `exitCode`, `output`, `errorOutput`, `throw/throwIf`. Có thể cấu hình working directory, timeout, environment, input và callback output. Dùng argument array thay shell string khi có input động; không nối user input vào shell command.

- `Process::start(...)` khởi chạy bất đồng bộ; theo dõi `Process` instance, output, timeout và signal.
- `Process::pool(...)` / `Process::concurrently(...)` chạy nhiều OS processes cùng lúc; không phải PHP `Concurrency` closure runner hay Laravel queue.
- `Process::fake()` giả lập process result trong test; `preventStrayProcesses()` chặn process chưa fake.
- Process chạy với quyền của user/application OS; giới hạn executable/working directory/env, không cho request tùy ý chọn command.

OS process không có retry/durability tích hợp. Nếu tiến trình xử lý nghiệp vụ cần phục hồi sau app restart, dùng queue hoặc workflow bền vững.

Khi chạy app trên Octane, chú ý request lifecycle và singleton state; khi chạy Redis queue nhiều worker, xem thêm [Octane và Horizon](octane-and-horizon.md) về scoped bindings, process reuse, worker sizing và dashboard authorization.

## Schedule: lịch chạy và lock


#### `Schedule::alwaysOnOneServer()` và `onOneServer()`

```php
Schedule::command('reports:rebuild')
    ->dailyAt('02:00')
    ->timezone('Asia/Ho_Chi_Minh')
    ->withoutOverlapping(90)
    ->onOneServer();
// Output: task có lịch 02:00, timezone rõ ràng, overlap lock và single-server lock.
// Output: mọi scheduler node dùng chung cache lock; một node nhận event, task vẫn cần idempotent.
```

**Bản chất.** `onOneServer()` đặt lock cho một scheduled event cụ thể, còn `Schedule::alwaysOnOneServer()` đặt mặc định đó cho các task đủ điều kiện được khai báo sau. Cả hai dùng shared cache lock; chúng không ghi nhận business completion. Closure không tên cần identity ổn định mới phối hợp được giữa node:

Đây là tiện ích tránh nhiều scheduler host cùng nhận task, không thay `withoutOverlapping()` (chống overlap của cùng task), idempotency handler hay healthy scheduler deployment.

**Khi dùng.** Dùng khi nhiều scheduler host cùng đăng ký một task và cần một node acquire lock. Không dùng thay `withoutOverlapping()` hoặc idempotent handler.

> [!NOTE]
> Khi kiểm tra, hai scheduler node chạy đồng thời chỉ một node acquire lock; test riêng `onOneServer()` cho từng task và `alwaysOnOneServer()` trước/sau thời điểm khai báo, vì cache cục bộ không chứng minh multi-node coordination.

`Schedule::alwaysOnOneServer()` đặt default `onOneServer()` trước các task đủ điều kiện; closure không tên vẫn cần identity ổn định nếu muốn phối hợp giữa node.

#### `Schedule::withoutOverlapping(...)`

```php
Schedule::command('reports:rebuild')
    ->hourly()
    ->withoutOverlapping(30);
// Output: event mới không chạy khi lock của cùng scheduled task còn hiệu lực.
```

**Bản chất.** `withoutOverlapping()` tạo cache lock theo identity của scheduled event và giải phóng khi task kết thúc hoặc TTL hết. Lock ngăn overlap tạm thời; không ghi nhận business completion.

**Khi dùng.** Dùng khi một task không an toàn chạy đồng thời, chẳng hạn rebuild cùng một partition. Chọn TTL dài hơn runtime bình thường nhưng vẫn có recovery sau process crash.

> [!WARNING]
> Khi kiểm tra, task không chạy song song trên shared lock store; TTL quá ngắn tạo overlap, quá dài làm task bị skip sau crash. Handler vẫn cần idempotency vì crash có thể xảy ra sau side effect trước khi lock được release.

#### `Schedule::runInBackground()`

```php
Schedule::command('reports:compact')
    ->everyMinute()
    ->runInBackground();
// Output: scheduler không chờ command hoàn tất trong cùng foreground execution.
```

**Bản chất.** `runInBackground()` tách command/exec schedule khỏi process scheduler để command không block các task khác. Nó không biến command thành queued job và không cung cấp retry/durability.

**Khi dùng.** Dùng cho command CLI có process boundary rõ và cần tránh block scheduler. Với business work cần retry, dispatch job và giám sát queue thay vì chỉ chạy background shell.

> [!NOTE]
> Khi kiểm tra, scheduler tiếp tục tick nhưng command failure phải được thu thập qua exit code/log/process manager; không coi “đã fork” là “đã hoàn tất”.

#### `Schedule::when(...)` và `Schedule::skip(...)`

```php
Schedule::command('reports:rebuild')
    ->daily()
    ->when(fn () => app(ReportWindow::class)->isOpen())
    ->skip(fn () => app(MaintenanceWindow::class)->isActive());
// Output: task chỉ được dispatch khi when=true và skip=false tại thời điểm scheduler đánh giá.
```

**Bản chất.** `when()` thêm điều kiện cho scheduled event; `skip()` loại event khi predicate trả true. Predicate chạy trên scheduler process trước command và không phải authorization/business transaction.

**Khi dùng.** Dùng cho điều kiện rẻ, deterministic như maintenance window hoặc feature flag. Đưa logic query nặng và mutation vào command/job để scheduler không bị chậm hoặc tạo race.

> [!NOTE]
> Khi kiểm tra, cả nhánh `when=false` và `skip=true` đều không dispatch task; predicate không được phụ thuộc request user hoặc state chỉ tồn tại trên một node nếu scheduler chạy phân tán.

| API | Tác dụng | Điều kiện/giới hạn |
| --- | --- | --- |
| `everyMinute`, `hourly`, `dailyAt`, `weekdays`, `cron` | Khai báo tần suất | Scheduler host cần được gọi đều; timezone/DST ảnh hưởng lịch |
| `timezone(...)` | Chọn timezone task | Hiểu DST và giờ bị lặp/khuyết nếu timezone có DST |
| `when(...)` / `skip(...)` | Điều kiện runtime | Predicate chạy trên scheduler; log khi task bị skip nếu cần vận hành |
| `withoutOverlapping($expiresAfterMinutes)` | Cache lock chống overlap cùng event, expiry tính theo phút | Cache store phải hỗ trợ lock; TTL quá ngắn gây overlap, quá dài có thể khóa task sau crash |
| `onOneServer()` | Atomic lock để chỉ một scheduler server nhận event | Các node cần dùng chung cache phù hợp; bảo đảm scheduler process khỏe |
| `Schedule::alwaysOnOneServer()` (Laravel 13) | Bật `onOneServer` mặc định cho task đủ điều kiện | Gọi trước khi định nghĩa task; closure không tên không áp dụng |
| `runInBackground()` | Cho phép command/exec schedule không block scheduler | Chỉ hỗ trợ với `command` và `exec`; không giải quyết duplicate/durability |
| `before` / `after` / `onSuccess` / `onFailure` | Hook observability/side effect quanh task | Đừng để hook lỗi che mất trạng thái task; log metric/exit code tường minh |
| `sendOutputTo`, `appendOutputTo`, `emailOutputTo` | Thu thập output command | Bảo vệ file/log/email khỏi secrets và output quá lớn |

Scheduler gọi một lần mỗi phút bởi cron/systemd, còn framework quyết định task đến hạn. `withoutOverlapping` và `onOneServer` dùng cache lock nhưng không biến logic task thành exactly-once: task có thể chết giữa side effect và đánh dấu hoàn tất. Handler vẫn nên idempotent, có checkpoint/outbox khi cần recovery.

### Tác vụ chạy dưới phút và deploy

Task `everySecond()`/`everyTenSeconds()` khiến `schedule:run` sống đến hết phút hiện tại. Callback chạy lâu sẽ làm trễ tick sau; nên dispatch job hoặc dùng command chạy nền thay vì đặt xử lý nặng trong closure. Sau khi deploy xong, chạy `php artisan schedule:interrupt` trong deploy hook để các vòng `schedule:run` còn dùng code release cũ dừng lại.

```php
Schedule::job(new RefreshLiveMetrics)->everyTenSeconds();
Schedule::command('reports:compact')->everyThirtySeconds()->runInBackground();
// Output: scheduler dispatches the job/command at the specified sub-minute cadence; heavy work stays outside scheduler loop.
```

`Process::timeout()` giới hạn tổng thời gian chạy; `idleTimeout()` giới hạn khoảng thời gian không có output. Hai giới hạn giải quyết tình huống khác nhau: command có thể chạy lâu nhưng vẫn tiến triển, hoặc bị treo dù tổng timeout còn xa. Chọn ngưỡng theo SLA và vẫn kiểm tra exit code/output.

Kiểm thử schedule expression và command handler riêng; `schedule:run` trong test không mô phỏng nhiều server, cache lock thật, OS process hay thời gian dài.

## Chọn đúng cơ chế thực thi


#### `Context::add()`, `Context::get()` và `Context::scope()`

```php
Context::add('request_id', (string) Str::uuid());

$requestId = Context::get('request_id');
$result = Context::scope(['tenant_id' => $tenantId], function () {
    return Context::all();
});

// Output: scope tạm khôi phục context cũ sau callback.
```

**Bản chất.** `Context` là metadata store gắn với execution lifecycle; Laravel có thể đưa public context vào log và hydrate/dehydrate qua queued job. Nó không đảm bảo persistence khi process chết.

**Khi dùng.** Dùng cho request ID, tenant marker đã được kiểm chứng và tracing metadata. Không lưu password/token/PII nhạy cảm; `hidden` chỉ ẩn khỏi một số output, không phải encryption.

> [!NOTE]
> Khi kiểm tra, context trong `scope()` được khôi phục sau callback và key được thêm/đọc đúng scope; hidden context vẫn phải được xem như dữ liệu nhạy cảm cần redact/serialize có chủ đích.

#### `Context::dehydrating()` và `Context::hydrated()`

```php
Context::dehydrating(function (array $data): array {
    $data['trace_id'] = Context::get('trace_id');
    return $data;
});

Context::hydrated(function (array $data): void {
    Context::add('trace_id', $data['trace_id'] ?? 'missing');
});
// Output: metadata được biến đổi khi queue job serialize/restore context.
```

**Bản chất.** Hai hook chạy ở boundary dehydrate/hydrate của Context, thường dùng để chọn metadata đi qua queued job. Chúng không biến Context thành storage và không nên serialize object/resource/secret không ổn định.

**Khi dùng.** Dùng cho trace ID hoặc metadata nhỏ cần nối request với job. Giữ schema backward-compatible khi deploy rolling vì producer và worker có thể khác release.

> [!WARNING]
> Khi kiểm tra, job cũ vẫn hydrate được khi field mới vắng mặt và payload không chứa token/PII; callback lỗi có thể làm queue serialization/hydration fail nên phải có fallback rõ.

#### `Process::run()`

```php
$result = Process::path(base_path())
    ->timeout(10)
    ->env(['APP_ENV' => 'diagnostic'])
    ->run('php artisan about');

// Output: ProcessResult chứa exit code/stdout/stderr; failed() không tự retry.
```

**Bản chất.** `Process::run()` tạo OS process và trả `ProcessResult`; `start()` bất đồng bộ, còn pool/concurrently điều phối nhiều process. Đây không phải queue job và không tự durable sau restart.

**Khi dùng.** Dùng cho executable allowlist như diagnostic/compiler. Truyền input bằng argument array, giới hạn timeout/env/working directory và tuyệt đối không nối shell command từ user input.

> [!NOTE]
> Khi kiểm tra, exit code, stdout và stderr được kiểm tra riêng; timeout/failed process không tự retry và input không được phép quyết định executable tùy ý.

#### `Process::start(...)`

```php
$process = Process::timeout(10)->start('php artisan about');
$result = $process->wait();
// Output: process được khởi chạy bất đồng bộ, sau `wait()` có ProcessResult và exit code.
```

**Bản chất.** `Process::start()` trả process handle trước khi command kết thúc; caller phải theo dõi output, timeout, signal và gọi `wait()`/đọc kết quả phù hợp. Async ở đây chỉ là OS process lifecycle, không phải queue durability.

**Khi dùng.** Dùng khi cần đọc output trong lúc process chạy hoặc phối hợp nhiều executable. Với request path, đặt timeout thấp và không giữ process handle qua request boundary.

> [!WARNING]
> Khi kiểm tra, process không còn orphan khi caller timeout/failure; test cả command treo và exit non-zero. Process crash hoặc app restart có thể làm mất work, nên business recovery phải nằm ở queue/workflow.

#### `Process::pool(...)` và `Process::concurrently(...)`

```php
$results = Process::pool(fn ($pool) => [
    $pool->path(base_path())->command('php artisan reports:one'),
    $pool->path(base_path())->command('php artisan reports:two'),
])->concurrently()->wait();
// Output: nhiều OS process chạy song song; mỗi result giữ exit code/stdout/stderr riêng.
```

**Bản chất.** Pool/concurrent điều phối nhiều OS process độc lập, khác với `Concurrency::run()` chạy closure theo concurrency driver. Mỗi process có resource, environment và failure riêng; output order không đồng nghĩa completion order.

**Khi dùng.** Dùng cho executable độc lập có input serializable và giới hạn concurrency rõ. Không dùng để làm nhiều ghi database atomic hoặc vượt quota downstream bằng cách tăng process.

> [!NOTE]
> Khi kiểm tra, một child failure không làm mất kết quả của child khác và tổng process count nằm trong CPU/memory limit; cần quyết định rõ fail-fast hay aggregate errors trước khi chạy.

| Nhu cầu | Dùng | Bền vững sau process crash? |
| --- | --- | --- |
| Correlation/metadata cho log và job | `Context` | Chỉ được truyền cùng job; bản thân Context không phải storage |
| Gọi executable cục bộ, lấy stdout/stderr | `Process` | Không |
| Chạy tác vụ định kỳ | Scheduler + command/job | Theo cơ chế dispatch/queue của task |
| Ngăn command/task chạy trùng tạm thời | Cache atomic lock / `Isolatable` | Lock có TTL; không đảm bảo exactly-once |
| Thực hiện business work có retry/recovery | Queue + idempotent handler/outbox | Theo durability của queue/workflow |

## Ví dụ trọng tâm

API này minh họa context propagation, process lifetime and scheduler ownership.

```php
Context::add('request_id', $requestId);
// Output: correlation data đi qua các boundary đã đăng ký; không tự biến thành global mutable state.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Context::scope()` | Metadata tạm cho callback cần restore tự động | Không durable và không thay session/DB |
| `Process::run()` | Gọi executable và chờ kết quả | Không retry/durable; caller chịu timeout |
| `Concurrency::run()` | Chạy closure độc lập song song | Khác OS process pool; không atomic transaction |
| `Schedule::withoutOverlapping()` | Chặn cùng scheduled event chạy đồng thời | Cache lock có TTL, không exactly-once |
| Queue job | Business work cần retry/recovery | Có delivery lifecycle, cần idempotent handler |

## Lưu ý khi sử dụng

> [!WARNING]
> Context propagation cần reset trong long-lived process; scheduler/process timeout có lifecycle riêng.

## Tham khảo

- [Context](https://laravel.com/docs/13.x/context)
- [Processes](https://laravel.com/docs/13.x/processes)
- [Task Scheduling](https://laravel.com/docs/13.x/scheduling)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Workflow tin cậy trong repo](../../topics/10-reliable-workflows/README.md)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
