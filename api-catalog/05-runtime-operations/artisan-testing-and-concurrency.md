# Artisan, kiểm thử và Concurrency API

> Tham chiếu Laravel 13.x, đối chiếu docs chính thức ngày 29-11-2026. Các ví dụ minh họa chưa chạy; behavior concurrency còn phụ thuộc PHP runtime, driver và process environment.

## 1. Artisan command API

```php
Artisan::call('reports:rebuild', ['--since' => '2026-01-01']);
$output = Artisan::output();
```

Nếu cùng chức năng cần gọi từ HTTP, job và CLI, chuyển thao tác thật vào application service rồi để command/controller cùng gọi service đó.

- `Artisan::call($command, $parameters)`: chạy command trong process hiện tại, trả exit code; phù hợp gọi command từ code có chủ đích, không phải thay thế application service.
- `Artisan::queue(...)`: dispatch command vào queue nếu command/driver setup hỗ trợ; lỗi chuyển sang worker lifecycle.
- `Artisan::starting(...)`: đăng ký callback khi Artisan khởi động; dùng cho bootstrap/diagnostics thay vì side effects mỗi command.
- `$this->call(...)` / `$this->callSilently(...)`: command gọi command khác; dễ tạo coupling giữa CLI presentation layer và command logic.
- `withPrompts(...)`: trong test, giả lập câu trả lời interactive.

Command nên parse input, gọi application service và định dạng exit code/output; business rules nên nằm ngoài Command để được gọi từ HTTP/queue/test mà không giả lập terminal.

## 2. Command prompts, output và isolation

- `argument()`, `option()`, `hasArgument()`, `hasOption()` đọc input khai báo; validate input ngay ở boundary command.
- `confirm`, `choice`, `ask`, `secret`, `anticipate`, `suggest` là UX cho terminal; command automation nên có option/non-interactive mode thay vì phụ thuộc prompt.
- `info`, `warn`, `error`, `line`, `table`, `withProgressBar` định dạng output; đừng dùng log API làm stdout contract.
- `Isolatable` + `--isolated`: dùng atomic cache lock để ngăn cùng command chạy đồng thời; cần cache driver phù hợp và các server dùng chung cache. Không thay row lock/unique constraint cho dữ liệu.
- `--isolated=12`: có thể chọn exit code nếu không lấy được lock; nếu bỏ giá trị, command mặc định có thể kết thúc thành công dù instance khác đang chạy.

## 3. Testing fakes và assertions

| API | Kiểm thử | Giới hạn |
| --- | --- | --- |
| `Bus::fake()` / `assertDispatched` | Dispatch job/command | Không chạy handler trừ khi dùng `Bus::dispatchSync` hoặc test handler riêng |
| `Queue::fake()` / `assertPushed` | Job được push tới queue | Không chứng minh worker/serialization/driver vận hành |
| `Event::fake()` / `assertDispatched` | Event phát đúng lúc/payload | Listener bị chặn; test listener riêng |
| `Notification::fake()` / `assertSentTo` | Notification orchestration | Không gọi SMS/email provider |
| `Mail::fake()` / `assertQueued` / `assertSent` | Mailable được gửi hoặc queue | Không kiểm tra deliverability/render ngoài provider |
| `$this->artisan(...)->expectsOutput()->assertExitCode(0)` | CLI contract | Prompt/IO cần khai báo expectations đầy đủ |
| `Http::preventStrayRequests()` | Chặn outbound HTTP chưa fake | Dùng cùng `Http::fake` rõ ràng cho mọi request |

Fake thay thế dependency toàn cục trong test process; gọi fake ở đúng thời điểm và assert payload/queue/delay thay vì chỉ assert “đã dispatch”. Tách unit test cho handler khỏi feature test orchestration.

```php
Queue::fake();

$this->artisan('reports:rebuild', ['--since' => '2026-01-01'])
    ->expectsOutputToContain('Đã xếp lịch')
    ->assertExitCode(0);

Queue::assertPushed(RebuildReport::class, fn (RebuildReport $job) =>
    $job->since->toDateString() === '2026-01-01'
);
```

Laravel 13 Queue/Bus/Event/Notification fakes nhận expected-properties array; scalar được so strict và Eloquent model qua `is()`:

```php
Queue::assertPushed(SendInvoice::class, [
    'invoiceId' => $invoice->getKey(),
    'tenantId' => $tenant->getKey(),
]);
```

Chọn array assertion cho payload rõ ràng; callback assertion hữu ích với predicate như `availableAt`, queue hoặc logic ghép. Cả hai không thay test idempotency của handler.

Trong test, command vẫn chạy phần parse/validate input thật, còn queue fake chỉ ngăn worker job thực thi. Nếu command gửi job qua `Bus` thay vì `Queue`, dùng đúng facade fake tương ứng.

Worker option `php artisan queue:work --memory=60%` (Laravel 13) nhận tỷ lệ trên PHP `memory_limit`; dùng làm recycle threshold theo container, không phải memory isolation cho job đang chạy.

## 4. Database assertions, HTTP contract và thời gian

### Database state: assert theo invariant cần chứng minh

```php
$this->assertDatabaseHas('orders', [
    'id' => $order->id,
    'status' => 'paid',
]);

$this->assertSoftDeleted($order);
$this->assertDatabaseCount('outbox_messages', 1);
```

| Assertion | Chứng minh | Không chứng minh |
| --- | --- | --- |
| `assertDatabaseHas/Missing` | Có/không có row khớp điều kiện | Tính đúng của toàn bộ object graph hoặc transaction isolation |
| `assertDatabaseCount` / `assertDatabaseEmpty` | Cardinality của table cụ thể | Row nào gây sai lệch; kết hợp với assertion theo key |
| `assertModelExists` / `assertModelMissing` | Model key hiện diện/không hiện diện theo database assertion helper | Soft-deleted semantics của use case; dùng `assertSoftDeleted`/`assertNotSoftDeleted` cho trạng thái đó |
| `assertSoftDeleted` / `assertNotSoftDeleted` | Giá trị soft-delete column của model/table | Authorization hoặc cleanup side effects |
| `expectsDatabaseQueryCount($n)` | Tổng query trong phạm vi test đúng số dự kiến | Query plan, độ trễ, index hay tính đúng nghiệp vụ |

Truyền connection/table đúng khi model dùng connection riêng. Assert theo row key và field nghiệp vụ cần thiết; count-only assertion thường yếu và dễ phụ thuộc fixture. Query-count expectation hữu ích bắt N+1 nhưng có thể brittle khi framework/app thêm query hợp lệ, nên dùng ở test performance có ranh giới rõ.

### HTTP response: assert cấu trúc thay vì chỉ status

```php
$response = $this->actingAs($user)->getJson('/api/orders/'.$order->id);

$response->assertOk()
    ->assertJsonPath('data.id', (string) $order->id)
    ->assertJsonPath('data.status', 'paid')
    ->assertJsonMissingPath('data.internal_cost')
    ->assertHeader('Content-Type', 'application/json');
```

- `assertJsonPath()` nhắm đúng field; closure predicate hữu ích cho range/format mà không khóa toàn payload.
- `assertExactJson()`/`assertExactJsonStructure()` bắt field thừa/thiếu; rất hữu ích với public contract nhưng snapshot quá cứng có thể cản thay đổi tương thích.
- `assertJson()` với `AssertableJson` + `etc()` kiểm tra allowlist một phần; bỏ `etc()` yêu cầu các key ở scope phải được khai báo hết, giúp phát hiện field rò rỉ.
- `assertSessionHasErrorsIn($bag, ...)`, `assertValid()`/`assertInvalid()` kiểm tra nhánh web/API validation khác nhau.
- Với stream/download, dùng `assertStreamedContent()`/`assertDownload()` thay vì chỉ status; streamed response lỗi giữa chừng vẫn cần integration test ở server/proxy thực.

HTTP test helpers không tự chạy qua network/proxy/CDN. Chúng kiểm tra app pipeline và response object trong test process.

### Time travel và event fake có phạm vi

```php
$this->travelTo(now()->setDate(2026, 11, 29)->setTime(10, 0));
try {
    // Chạy nhánh expiry/deadline tại thời điểm cố định.
} finally {
    $this->travelBack();
}

$result = Event::fakeFor(function () use ($input) {
    $result = app(ProcessOrder::class)->handle($input);
    Event::assertDispatched(OrderProcessed::class);
    return $result;
});
```

Trong Laravel test case, `$this->travel()`, `travelTo()`, `freezeTime()` và `travelBack()` quản lý clock test thuận tiện hơn; luôn khôi phục thời gian nếu test tự quản lý Carbon để tránh rò state sang test khác. Fake event toàn test sẽ chặn listeners/observers; `Event::fakeFor()` chỉ fake trong closure, còn `Event::fake([...])`/`except()` giúp chỉ fake một tập event. Tạo model fixture trước khi fake nếu factory phụ thuộc event/observer thật.

## 5. `Concurrency::run()` và deferred work

```php
$results = Concurrency::run([
    fn () => Http::get($catalogUrl)->json(),
    fn () => Http::get($pricingUrl)->json(),
]);
```

`Concurrency::run` chạy closures đồng thời theo concurrency driver cấu hình và trả kết quả theo thứ tự tác vụ. Dùng khi các việc độc lập có I/O latency đáng kể; parallelize làm failure/cancellation/timing phức tạp hơn và không làm transaction hay DB writes atomic.

Closures được serialize hoặc chạy qua process/driver khác tùy cấu hình. Capture object/resource/connection không serialize được có thể thất bại; chỉ truyền dữ liệu nhỏ, serializable và tránh chia sẻ mutable state. Mỗi task có thể mở connection riêng và tăng pressure lên database/service. `Concurrency::defer()` thích hợp cho công việc sau response trong giới hạn lifecycle của process, không phải durable queue.

Không dùng concurrency API cho side effect cần bảo đảm hoàn tất sau process termination; dùng queue bền vững + idempotent handler/outbox. Không coi kết quả của parallel tasks là cùng một database snapshot.

## 6. `defer()` và response lifecycle

Laravel `defer()` chạy sau khi response HTTP, Artisan command hoặc queued job hoàn tất thành công. Theo mặc định callback **không chạy** nếu HTTP response là 4xx/5xx hoặc command/job thất bại. Có thể buộc callback chạy dù completion thất bại bằng `->always()`; đặt tên callback và hủy trước thời điểm chạy bằng `defer()->forget($name)`.

```php
defer(fn () => Metrics::record($requestId), 'recordMetrics');

if ($request->boolean('skip_metrics')) {
    defer()->forget('recordMetrics');
}

defer(fn () => releaseTemporaryLease($leaseId))->always();
```

`defer()` giảm latency khi công việc không ảnh hưởng response, nhưng vẫn chạy trong lifecycle hiện tại. Process crash/deploy/termination có thể làm callback chưa chạy; `always()` chỉ thay điều kiện success, không thêm durability. Dùng cho best-effort telemetry/cleanup; dùng queue/outbox cho email, payment, webhook và business notification cần retry/recovery.

Trong test, `$this->withoutDefer()` khiến deferred callback chạy ngay để test quan sát được side effect; dùng nó có chủ đích vì nó đổi timing so với production. Khi Swoole extension có global `defer()` trùng tên, import rõ `use function Illuminate\Support\defer;` để gọi helper Laravel.

Phân biệt:

| Cơ chế | Khi thực thi | Bền vững qua process crash? |
| --- | --- | --- |
| Callback thường trong request | Trước response hoàn tất | Không |
| `defer()` / `afterResponse()` | Sau khi response được gửi theo runtime | Không đảm bảo |
| Queue job | Worker nhận sau dispatch | Theo durability cấu hình queue/broker |
| Transactional outbox + publisher | Sau commit, retry được từ DB | Có thể khôi phục nếu triển khai publisher đúng |

## Nguồn chính thức

- [Artisan Console](https://laravel.com/docs/13.x/artisan)
- [Concurrency](https://laravel.com/docs/13.x/concurrency)
- [Deferred functions](https://laravel.com/docs/13.x/helpers#deferred-functions)
- [Testing](https://laravel.com/docs/13.x/testing)
- [HTTP tests](https://laravel.com/docs/13.x/http-tests) · [Database testing](https://laravel.com/docs/13.x/database-testing) · [Mocking/time travel](https://laravel.com/docs/13.x/mocking#interacting-with-time)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Events](https://laravel.com/docs/13.x/events)
- [Workflow tin cậy trong repo](../../topics/10-reliable-workflows/README.md)
