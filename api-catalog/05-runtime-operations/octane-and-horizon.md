# Octane và Horizon: worker sống lâu, queue supervision

> Hai package vận hành chính thức cài riêng. Octane giữ app trong memory để phục vụ nhiều request; Horizon giám sát Redis queues/workers. Chúng ảnh hưởng runtime/deploy hơn là thay business API.

## Octane: một application boot phục vụ nhiều request

```bash
php artisan octane:start --workers=4 --max-requests=500
```

Octane boot app trong mỗi request worker một lần rồi tái sử dụng process. Service provider `register/boot` không chạy lại mỗi request; state mutable trong static property/singleton có thể rò giữa user/tenant. Tránh giữ `Request`, authenticated user, tenant, per-request collection hay credential trong singleton property/constructor. Dùng `scoped` binding cho dependency có lifecycle request/job; inject request vào method/call scope, không giữ reference lâu dài.

```php
// Scoped binding được flush theo application lifecycle (request trong Octane/job trong queue).
$this->app->scoped(CurrentTenant::class, fn () =>
    new CurrentTenant(app(Request::class)->user()?->tenant)
);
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

## Nguồn chính thức

- [Octane](https://laravel.com/docs/13.x/octane)
- [Horizon](https://laravel.com/docs/13.x/horizon)
- [Service Container scoped bindings](https://laravel.com/docs/13.x/container#binding-scoped-singletons)
- [Deployment](https://laravel.com/docs/13.x/deployment)
- [Queues](https://laravel.com/docs/13.x/queues)
