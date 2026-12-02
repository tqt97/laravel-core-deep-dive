# Console, Scheduling và Process

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; scheduler, OS process và worker behavior cần kiểm chứng runtime.

> [!IMPORTANT]
> Scheduler tick, child-process exit code và business completion là ba trạng thái khác nhau. Lock không thay idempotency, checkpoint hoặc recovery.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Command và scheduler contract](#command-va-scheduler-contract)
- [Process ngoài ứng dụng](#process-ngoai-ung-dung)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `Schedule::command()` | Đăng ký Artisan command theo lịch | Tick không đồng nghĩa command thành công |
| `withoutOverlapping()` | Mutex cho cùng scheduled event | TTL hết hạn có thể cho overlap; không exactly-once |
| `onOneServer()` | Chọn một scheduler node | Cần shared lock và event identity ổn định |
| `Process::timeout()` | Đặt deadline child process | Không tự kill mọi loại child/descendant theo business policy |
| `Process::run()` | Chạy process và trả result | Exit code/output/timeout phải được phân loại |
| `ProcessResult::successful()` | Kiểm tra exit status thành công | Exit 0 không chứng minh side effect đúng |
| `output()` / `errorOutput()` | Đọc stdout/stderr child process | Có thể chứa secret, noisy hoặc vượt memory cap |

## Command và scheduler contract

#### `Schedule::command()`

```php
Schedule::command('orders:rebuild', ['--dry-run'])
    ->hourly();
// Output: scheduled event được đăng ký; scheduler chỉ tạo execution attempt ở các tick phù hợp.
```

**Bản chất.** `Schedule::command()` tạo scheduled event cho Artisan command. Nó không chạy command ngay và không xác nhận command đã thành công.

**Khi dùng.** Dùng khi command có input ổn định, exit code rõ, output/log quan sát được và có policy retry/recovery.

> [!NOTE]
> Test nên kiểm tra event expression, arguments, timezone và command identity; integration test worker mới chứng minh command thực sự chạy.

#### `withoutOverlapping()`

```php
Schedule::command('orders:rebuild')
    ->hourly()
    ->withoutOverlapping(30);
// Output: lần chạy mới không bắt đầu khi mutex task còn sống; TTL lock tối đa 30 phút.
```

**Bản chất.** `withoutOverlapping()` tạo mutex cho cùng scheduled event dựa trên cache lock. TTL là thời gian lock tối đa, không phải timeout dừng process hiện tại.

**Khi dùng.** Dùng khi command không an toàn khi chạy chồng. Command vẫn phải idempotent và có checkpoint vì process có thể chết giữa side effect.

> [!WARNING]
> Task chạy lâu hơn TTL có thể overlap; TTL quá dài sau crash có thể block task. Test runtime worst-case, stale lock cleanup và retry/recovery riêng.

#### `onOneServer()`

```php
Schedule::command('reports:rollup')
    ->dailyAt('02:00')
    ->onOneServer();
// Output: một scheduler node trong cluster giành lock để dispatch event tại mỗi tick.
```

**Bản chất.** `onOneServer()` phối hợp nhiều scheduler host để chỉ một node dispatch event. Nó khác `withoutOverlapping()`, vốn bảo vệ execution của task.

**Khi dùng.** Dùng khi scheduler chạy nhiều node và event có identity ổn định. Shared cache phải có lock semantics nhất quán.

> [!IMPORTANT]
> Nếu cache lock không shared, mỗi node có thể tưởng mình là owner. `onOneServer()` không làm command idempotent và không thay lock nghiệp vụ.

## Process ngoài ứng dụng

#### `Process::timeout()` và `Process::run()`

```php
$result = Process::timeout(20)
    ->run('php artisan orders:rebuild --dry-run');
// Output: ProcessResult chứa exit status, stdout/stderr và trạng thái timeout của child process.
```

**Bản chất.** `timeout()` đặt deadline cho process execution; `run()` thực thi đồng bộ và trả result sau khi child kết thúc hoặc timeout/error xảy ra.

**Khi dùng.** Dùng cho command ngoài app cần deadline, output và exit policy rõ. Secret không nên nằm trong command arguments vì có thể xuất hiện trong process list/log.

> [!WARNING]
> Timeout không tự chứng minh descendant process đã dừng sạch. Giới hạn output, signal/cleanup và process group theo OS; test timeout, signal và child leak trên môi trường deploy.

#### `ProcessResult::successful()`

```php
$result = Process::run('php artisan orders:rebuild --dry-run');

if ($result->successful()) {
    logger()->info('rebuild completed', ['output' => $result->output()]);
}
// Output: nhánh success chỉ chạy khi exit status được coi là thành công.
```

**Bản chất.** `successful()` kiểm tra exit status của child process. Exit 0 là tín hiệu process báo thành công, không phải proof DB update/provider side effect đúng.

**Khi dùng.** Dùng để map OS process result vào command/job status trước khi parse output hoặc checkpoint.

> [!NOTE]
> Test exit 0, non-zero, timeout và exception riêng. Business completion cần tiêu chí kiểm chứng domain/checkpoint, không chỉ `successful()`.

#### `output()` và `errorOutput()`

```php
$result = Process::run('php artisan orders:rebuild --dry-run');

$stdout = $result->output();
$stderr = $result->errorOutput();
// Output: stdout và stderr được đọc riêng; có thể rỗng hoặc chứa thông tin nhạy cảm.
```

**Bản chất.** Hai API đọc output stream đã thu thập từ child process. Output có thể lớn, noisy, chứa path/token và không phải structured contract trừ khi command tự công bố format.

**Khi dùng.** Dùng để log/parse output đã allowlist và cap size. Với automation, ưu tiên exit code hoặc machine-readable JSON thay vì scrape text người đọc.

> [!WARNING]
> Redact secret/PII trước log và đặt output cap để tránh memory blow-up. Không coi stderr luôn là failure hoặc stdout luôn là success; dùng exit status cùng output.

## Flow tham khảo

```php
Schedule::command('orders:rebuild')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping(30);

$result = Process::timeout(20)->run('php artisan orders:rebuild --dry-run');
if (! $result->successful()) {
    report(new RuntimeException($result->errorOutput()));
}
// Output: scheduler lock/overlap được cấu hình; process result vẫn cần map vào checkpoint/retry policy.
```

Không nên dùng cả scheduler và process wrapper như bằng chứng business success. Hãy lưu checkpoint/idempotency key trong command nếu rebuild có thể bị kill hoặc chạy lại.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Đăng ký command theo lịch | `Schedule::command()` | Không phải execution result |
| Nhiều scheduler node | `onOneServer()` | Chỉ phối hợp dispatch, không chống task overlap mọi tình huống |
| Một task không được chạy chồng | `withoutOverlapping()` | Không thay idempotency/recovery |
| Chạy OS process có deadline | `Process::timeout()->run()` | Queue job không phải OS process isolation |
| Kiểm tra child exit | `successful()` | Không chứng minh domain side effect |
| Debug child output | `output()`/`errorOutput()` | Không dùng text thay structured exit contract |
| PHP work nền có retry | Queue job | Supervisor/process runner không thay queue semantics |

## Giới hạn bằng chứng

- **Static evidence:** scheduler/process cards, lock semantics, exit/output contract và failure boundaries được đối chiếu với rule và Laravel docs.
- **Chưa có runtime evidence:** chưa chạy scheduler nhiều node, shared cache lock, OS signal, descendant cleanup hoặc process output lớn.
- **Khi tích hợp:** test timezone/tick, stale lock, timeout, signal, exit mapping, output redaction, checkpoint và idempotent rerun.

## Tham khảo

- [Task Scheduling Laravel 13](https://laravel.com/docs/13.x/scheduling)
- [Processes Laravel 13](https://laravel.com/docs/13.x/processes)
- [Queues Laravel 13](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
