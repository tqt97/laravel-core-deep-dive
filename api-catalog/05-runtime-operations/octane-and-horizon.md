# Octane và Horizon: worker sống lâu, queue supervision

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Octane: một application boot phục vụ nhiều request](#octane-mot-application-boot-phuc-vu-nhieu-request)
- [Horizon: supervisor, balance và dashboard](#horizon-supervisor-balance-va-dashboard)
- [Chẩn đoán và kiểm thử](#chan-oan-va-kiem-thu)
- [Chọn đúng công cụ](#chon-ung-cong-cu)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Octane::concurrently()` | Chạy closure đồng thời trong Octane runtime | Không capture request/PDO/mutable state không serialize được |
| `$app->scoped()` | Reset binding theo request/job lifecycle | Dùng thay singleton cho tenant/user state |
| `octane:start --workers` | Khởi động long-lived application workers | Cần kiểm soát memory leak và worker recycle |
| `octane:reload` / `octane:stop` | Nạp code mới hoặc dừng worker | Deploy cần process manager khởi động lại an toàn |
| `horizon:terminate` | Cho Horizon worker thoát mềm sau job hiện tại | Không kill job đang chạy ngay lập tức |
| Horizon `balance` / `maxProcesses` | Điều phối worker theo queue load | Cần map SLO/downstream capacity, không chỉ tăng worker |
| `Horizon::auth()` / dashboard gate | Bảo vệ Horizon dashboard | Dashboard chứa operational metadata, không public tùy tiện |
| `Octane::tick()` / `flushState()` | Hook/recycle state trong long-lived runtime | Không sửa chữa singleton design sai ở mọi nơi |

#### `Octane::concurrently`

```php
$results = Octane::concurrently([fn () => User::count(), fn () => Order::count()]);
// Output: kết quả được trả theo thứ tự closure; task chạy trên concurrency worker và không chia sẻ PDO/request object.
```

**Bản chất.** Chạy task đồng thời trên runtime hỗ trợ; không capture PDO, request hoặc mutable state không serialize được.

**Khi dùng.** Dùng cho các I/O độc lập có input nhỏ, serializable và có giới hạn downstream rõ. Không dùng cho ghi database cần transaction chung hoặc closure capture request/PDO/mutable singleton.

> [!IMPORTANT]
> Khi kiểm tra, kết quả giữ đúng thứ tự input nhưng completion time có thể khác; một task throw phải có policy fail-fast/aggregate rõ và không được biến concurrency thành exactly-once.

#### `scoped`

```php
$this->app->scoped(CurrentTenant::class, fn () => new CurrentTenant);
// Output: CurrentTenant instance bị flush theo request/job lifecycle, không dùng chung state actor.
```

**Bản chất.** Scoped binding được reset theo lifecycle request/job; dùng thay singleton cho state phụ thuộc actor.

**Khi dùng.** Dùng cho dependency có state gắn với request/job/tenant trong long-lived worker. Không dùng singleton cho state này và không giữ reference từ lifecycle cũ.

> [!IMPORTANT]
> Khi kiểm tra, request/job kế tiếp nhận instance mới và state tenant cũ không còn; integration test phải chạy nhiều lifecycle trên cùng worker.

#### `horizon:terminate`

```php
Artisan::call('horizon:terminate');
// Output: Horizon yêu cầu worker thoát mềm; process manager sẽ khởi động worker mới.
```

**Bản chất.** Horizon dừng worker hiện tại để process manager khởi động worker mới với code/config release mới.

**Khi dùng.** Dùng trong deploy để worker nạp code/config release mới. Không dùng như kill -9 hoặc như bằng chứng mọi job đang pending đã hoàn tất.

> [!IMPORTANT]
> Khi kiểm tra, worker nhận signal, hoàn tất job hiện tại theo policy rồi thoát; process manager phải khởi động worker mới và không được coi command đã chạy là proof queue đã drain.

#### `octane:start`, `octane:reload` và `octane:stop`

```bash
php artisan octane:start --workers=4 --max-requests=500
php artisan octane:reload
php artisan octane:stop
# Output: worker pool được start/reload/stop theo process lifecycle; code mới chỉ có hiệu lực sau reload/restart.
```

**Bản chất.** `octane:start` tạo long-lived application workers; `reload` yêu cầu worker nạp release mới theo runtime/process manager; `stop` dừng server. Đây là process control, không phải health check hay graceful business drain tự động.

**Khi dùng.** Dùng trong deploy/runbook có process manager, readiness gate và rollback rõ. Chọn `--max-requests` để giới hạn tác động memory leak, không dùng nó để che state leak.

> [!WARNING]
> Khi kiểm tra, sau reload không còn worker phục vụ code release cũ và request đang chạy có policy drain rõ; phải kiểm tra signal/timeout của process manager, nếu không deploy có thể tạo downtime hoặc request bị cắt.

#### `balance`, `minProcesses` và `maxProcesses` của Horizon

```php
// config/horizon.php
'supervisor-critical' => [
    'connection' => 'redis',
    'queue' => ['payments', 'webhooks'],
    'balance' => 'auto',
    'minProcesses' => 2,
    'maxProcesses' => 12,
],
// Output: Horizon điều chỉnh worker trong [minProcesses, maxProcesses] theo queue load.
```

**Bản chất.** `balance` quyết định cách Horizon phân bổ process giữa queue; `minProcesses`/`maxProcesses` đặt capacity floor/ceiling. Chúng điều phối worker, không tăng durability, không sửa job idempotency và không bỏ qua DB/provider quota.

**Khi dùng.** Dùng `auto` cho queue có tải biến động sau khi đo wait time, runtime và memory/worker. Dùng queue/supervisor tách biệt cho workload có SLO khác nhau thay vì chỉ tăng `maxProcesses`.

> [!WARNING]
> Khi kiểm tra, queue wait giảm mà DB connections, downstream rate limit và memory vẫn trong budget; scale quá nhanh có thể tạo thundering herd hoặc làm provider/DB quá tải.

#### `Horizon::auth(...)` / `viewHorizon`

```php
Horizon::auth(fn ($request) =>
    $request->user()?->can('viewHorizon') === true
);
// Output: chỉ request thỏa authorization policy mới được mở dashboard Horizon.
```

**Bản chất.** Gate/auth callback quyết định quyền vào dashboard Horizon. Dashboard chứa queue names, job metadata, failure details và operational signals; nó không thay middleware/authentication của ứng dụng.

**Khi dùng.** Dùng policy/permission theo role hoặc environment, audit access và đặt dashboard sau network boundary phù hợp. Không kiểm tra bằng email/IP string cố định nếu quyền có thể thay đổi.

> [!WARNING]
> Khi kiểm tra, user không có permission nhận 403/redirect đúng contract và không đọc được metadata; test cả local/non-local config, vì mở dashboard public có thể làm lộ PII, queue topology hoặc exception payload.

#### `Octane::tick(...)` và `Octane::flushState(...)`

```php
Octane::tick('refresh-metrics', fn () => Metrics::refresh(), seconds: 10);
Octane::flushState([MetricsRegistry::class]);
// Output: tick chạy theo interval của worker; state class được đăng ký sẽ được flush giữa lifecycle theo Octane contract.
```

**Bản chất.** `tick()` đăng ký công việc lặp trong long-lived server; `flushState()` khai báo state cần reset giữa request/lifecycle. Đây là hook quản lý runtime, không thay thiết kế dependency scoped và không đảm bảo tick đã chạy đúng thời điểm.

**Khi dùng.** Dùng cho metric/cache state có ownership rõ và có thể reset an toàn. Ưu tiên `scoped` binding cho request state; không đăng ký tick để chạy payment, queue delivery hoặc mutation cần retry.

> [!NOTE]
> Khi kiểm tra, state sau request không chứa actor trước và tick không chồng lấn khi execution dài; kiểm tra restart/reload vì tick/state hook phụ thuộc runtime topology.

## Octane: một application boot phục vụ nhiều request

```bash
php artisan octane:start --workers=4 --max-requests=500
# Output: Octane starts four request workers and recycles each after 500 requests.
```

Octane boot app trong mỗi request worker một lần rồi tái sử dụng process. Service provider `register/boot` không chạy lại mỗi request; state mutable trong static property/singleton có thể rò giữa user/tenant. Tránh giữ `Request`, authenticated user, tenant, per-request collection hay credential trong singleton property/constructor. Dùng `scoped` binding cho dependency có lifecycle request/job; inject request vào method/call scope, không giữ reference lâu dài.

```php
// Scoped binding được flush theo application lifecycle (request trong Octane/job trong queue).
$this->app->scoped(CurrentTenant::class, fn () =>
    new CurrentTenant(app(Request::class)->user()?->tenant)
);
// Output: CurrentTenant resolves per lifecycle instead of sharing the previous request's actor.
```

Xác minh cách resolve state của app thực tế và tránh closure tạo singleton capture request. Framework flush một phần first-party state, nhưng không thể dọn mọi static/global state do ứng dụng hoặc package tạo.

- `--workers` điều khiển request workers; default thường theo CPU cores. Đặt theo memory/CPU/concurrency của container, không đơn thuần theo host cores.
- `--max-requests` recycle worker để giảm impact của gradual memory leak; không sửa leak/state bug.
- `max_execution_time` mặc định Octane 30s; thay đổi config yêu cầu restart server. Dài hơn không biến request thành durable job.
- `Octane::concurrently()` cần Swoole task workers; task chạy process khác, cần serialize input nhỏ và không capture request/PDO/mutable object.
- Restart/reload long-running workers sau deploy để nạp code/config mới; cùng quy tắc áp dụng cho queue workers và Reverb.

## Horizon: supervisor, balance và dashboard

Horizon quản lý queue workers trên Redis, cấu hình supervisor theo environment/queue và hiển thị throughput, runtime, failures, waits. Nó là process supervisor/dashboard cho Laravel queue, không thay Redis durability, job idempotency, retries hay dead-letter/reconciliation policy.

```php
// config/horizon.php: ví dụ supervisor tập trung queue ưu tiên cao
'environments' => [
    'production' => [
        'supervisor-critical' => [
            'connection' => 'redis',
            'queue' => ['payments', 'webhooks'],
            'balance' => 'auto',
            'minProcesses' => 2,
            'maxProcesses' => 12,
            'tries' => 3,
            'timeout' => 90,
        ],
    ],
],
// Output: Horizon supervises the configured Redis queues with bounded worker capacity.
```

- Tách queue latency-critical khỏi bulk/reporting để một backlog không chiếm hết workers.
- `balance: auto` điều chỉnh process trong min/max; capacity vẫn cần tính memory mỗi worker, downstream quota và concurrency DB.
- Với `balance: auto`, `autoScalingStrategy` chọn cách ước lượng tải: `time` theo thời gian dự kiến để vét queue, `size` theo số job, `log` theo logarit số job để backlog lớn không hút gần hết worker. `simple` chia worker theo cấu hình tĩnh; `false` xử lý queue theo thứ tự, phù hợp khi muốn ưu tiên queue đầu nhưng có nguy cơ starvation.
- `balanceMaxShift` và `balanceCooldown` giới hạn tốc độ scale để worker không dao động quá nhanh; benchmark bằng thời gian chờ và throughput thật, không tối ưu chỉ theo số job chờ.
- `timeout` của Horizon/worker phải nhỏ hơn `retry_after` visibility window phù hợp; nếu không, một job có thể được reserve lại khi execution cũ còn sống.
- Horizon dashboard `/horizon` mặc định chỉ mở local; cấu hình `viewHorizon` Gate cho non-local. Gate phải kiểm tra admin role/permission, không chỉ IP hoặc email string cố định.
- Supervisor pause/continue/restart là thao tác vận hành; deploy dùng `php artisan horizon:terminate` để process manager khởi động worker mới.
- Job tags giúp tra cứu vận hành; không nhét PII, token hoặc payload lớn vào tag.

Horizon không tự thu thập lịch sử biểu đồ metrics: schedule `horizon:snapshot` mỗi 5 phút. `metrics.trim_snapshots` giới hạn số snapshot, không phải số ngày; thời gian lưu thực tế phụ thuộc tần suất snapshot. Nếu dashboard lịch sử trống, kiểm tra scheduler và Redis trước khi kết luận Horizon không nhận job.

```php
// routes/console.php
Schedule::command('horizon:snapshot')->everyFiveMinutes();
// Output: scheduler records Horizon metrics snapshots every five minutes.
```

## Chẩn đoán và kiểm thử

| Triệu chứng | Kiểm tra |
| --- | --- |
| User/tenant data sai giữa requests trên Octane | Static/singleton state, binding lifecycle, package state; reproduce nhiều request cùng worker |
| RAM tăng dần | Worker heap, references/global caches, `--max-requests`; tìm nguồn leak, không chỉ hạ ngưỡng |
| Queue wait cao | Queue isolation, supervisor process cap/balance, job runtime, Redis latency, downstream throttling |
| Job chạy trùng sau timeout | Worker timeout vs `retry_after`, idempotency, lock expiry và provider idempotency key |
| Dashboard public ngoài production | Horizon `viewHorizon` gate, auth middleware, deployment config |

Fakes/unit tests không mô phỏng process reuse, Swoole concurrency, Redis visibility timeout hay auto-balancing. Dùng smoke/integration test trên môi trường staging gần production và metric thật.

## Chọn đúng công cụ

| Nhu cầu | Công cụ |
| --- | --- |
| HTTP worker hiệu năng cao giữ app memory | Octane; sau khi app xử lý lifecycle state an toàn |
| Quản lý/quan sát Redis queue workers | Horizon |
| Job cần retry durable | Laravel Queue + broker cấu hình đúng; Horizon chỉ supervision |
| Workload sống lâu nhưng cần process isolation | Queue worker/process manager theo deployment; đừng coi request worker là job runner |

## Ví dụ trọng tâm

API này minh họa long-lived worker state, scoped bindings and Horizon capacity.

```php
return Octane::concurrently([
    fn () => User::count(),
    fn () => Order::count(),
]);
// Output: công việc chạy đồng thời theo worker/runtime hỗ trợ; state scoped phải được reset.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Octane::concurrently()` | I/O độc lập trong cùng request cần giảm latency | Không durable, không atomic và cần serialize input |
| `Queue` + Horizon | Business work cần retry/recovery và supervision | Có worker lifecycle; không giữ request state trong job |
| `scoped` binding | State phụ thuộc request/job/tenant | Reset theo lifecycle; không phải singleton cache |
| `balance: auto` | Queue load biến động và SLO cần điều chỉnh capacity | Bị giới hạn bởi DB/memory/provider quota |

## Lưu ý khi sử dụng

> [!WARNING]
> Octane tối ưu worker lifetime; Horizon điều phối queue; singleton request state là rủi ro khác.

## Tham khảo

- [Octane](https://laravel.com/docs/13.x/octane)
- [Horizon](https://laravel.com/docs/13.x/horizon)
- [Service Container scoped bindings](https://laravel.com/docs/13.x/container#binding-scoped-singletons)
- [Deployment](https://laravel.com/docs/13.x/deployment)
- [Queues](https://laravel.com/docs/13.x/queues)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
