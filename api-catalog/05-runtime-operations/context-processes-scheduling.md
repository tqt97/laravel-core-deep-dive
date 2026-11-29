# Context, Process và Task Scheduling

> Tham chiếu Laravel 13.x, đối chiếu docs chính thức ngày 29-11-2026. Process/scheduler behavior phụ thuộc OS, cache driver và deployment; snippets minh họa chưa chạy.

## 1. Context: truyền metadata qua request, job và log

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
```

Laravel Context lưu metadata cho execution hiện tại, đưa dữ liệu công khai vào log context và có thể truyền context sang queued job. Đây là metadata quan sát/tracing, không phải nơi lưu business state, authorization source of truth hay session bền vững.

- `add` ghi/ghi đè; `addIf` chỉ thêm nếu chưa có.
- `get`, `has`, `missing`, `all`, `only`, `except`, `forget`, `pull` đọc và quản lý key.
- `push`/`pop` quản lý stack cho cùng key; `scope` tạm thay context trong callback rồi khôi phục.
- `addHidden`/`getHidden` giữ dữ liệu không được append vào logs và không lộ qua getter công khai; vẫn phải kiểm soát serialization/PII.
- `Context::dehydrating` và `Context::hydrated` hook vào lúc capture/restore context cho queue job.

Không thêm password, access token, payment data hoặc PII không cần thiết vào context logs. Dữ liệu public context có thể được đưa vào mọi log trong scope; “hidden” không phải mã hóa và không phải secret vault.

## 2. Process facade

```php
$result = Process::path(base_path())
    ->timeout(30)
    ->run('php artisan about');

if ($result->failed()) {
    report($result->errorOutput());
}
```

`Process::run` trả `ProcessResult`: `successful`, `failed`, `exitCode`, `output`, `errorOutput`, `throw/throwIf`. Có thể cấu hình working directory, timeout, environment, input và callback output. Dùng argument array thay shell string khi có input động; không nối user input vào shell command.

- `Process::start(...)` khởi chạy bất đồng bộ; theo dõi `Process` instance, output, timeout và signal.
- `Process::pool(...)` / `Process::concurrently(...)` chạy nhiều OS processes cùng lúc; không phải PHP `Concurrency` closure runner hay Laravel queue.
- `Process::fake()` giả lập process result trong test; `preventStrayProcesses()` chặn process chưa fake.
- Process chạy với quyền của user/application OS; giới hạn executable/working directory/env, không cho request tùy ý chọn command.

OS process không có retry/durability tích hợp. Nếu tiến trình xử lý nghiệp vụ cần phục hồi sau app restart, dùng queue hoặc workflow bền vững.

Khi chạy app trên Octane, chú ý request lifecycle và singleton state; khi chạy Redis queue nhiều worker, xem thêm [Octane và Horizon](octane-and-horizon.md) về scoped bindings, process reuse, worker sizing và dashboard authorization.

## 3. Schedule: lịch chạy và lock

```php
Schedule::command('reports:rebuild')
    ->dailyAt('02:00')
    ->timezone('Asia/Ho_Chi_Minh')
    ->withoutOverlapping(90)
    ->onOneServer();
```

Laravel 13 có thể áp `onOneServer()` mặc định cho scheduled task phù hợp bằng `Schedule::alwaysOnOneServer()`; đặt trước định nghĩa task. Closure không tên không được áp dụng vì không có identity ổn định:

```php
Schedule::alwaysOnOneServer();
```

Đây là tiện ích tránh nhiều scheduler host cùng nhận task, không thay `withoutOverlapping()` (chống overlap của cùng task), idempotency handler hay healthy scheduler deployment.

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
```

`Process::timeout()` giới hạn tổng thời gian chạy; `idleTimeout()` giới hạn khoảng thời gian không có output. Hai giới hạn giải quyết tình huống khác nhau: command có thể chạy lâu nhưng vẫn tiến triển, hoặc bị treo dù tổng timeout còn xa. Chọn ngưỡng theo SLA và vẫn kiểm tra exit code/output.

Kiểm thử schedule expression và command handler riêng; `schedule:run` trong test không mô phỏng nhiều server, cache lock thật, OS process hay thời gian dài.

## 4. Chọn đúng cơ chế thực thi

| Nhu cầu | Dùng | Bền vững sau process crash? |
| --- | --- | --- |
| Correlation/metadata cho log và job | `Context` | Chỉ được truyền cùng job; bản thân Context không phải storage |
| Gọi executable cục bộ, lấy stdout/stderr | `Process` | Không |
| Chạy tác vụ định kỳ | Scheduler + command/job | Theo cơ chế dispatch/queue của task |
| Ngăn command/task chạy trùng tạm thời | Cache atomic lock / `Isolatable` | Lock có TTL; không đảm bảo exactly-once |
| Thực hiện business work có retry/recovery | Queue + idempotent handler/outbox | Theo durability của queue/workflow |

## Nguồn chính thức

- [Context](https://laravel.com/docs/13.x/context)
- [Processes](https://laravel.com/docs/13.x/processes)
- [Task Scheduling](https://laravel.com/docs/13.x/scheduling)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Workflow tin cậy trong repo](../../topics/10-reliable-workflows/README.md)
