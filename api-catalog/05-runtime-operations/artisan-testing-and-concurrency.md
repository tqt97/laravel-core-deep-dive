# Artisan, kiểm thử và Concurrency API

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Artisan command API](#artisan-command-api)
- [Command prompts, output và isolation](#command-prompts-output-va-isolation)
- [Testing fakes và assertions](#testing-fakes-va-assertions)
- [Database assertions, HTTP contract và thời gian](#database-assertions-http-contract-va-thoi-gian)
- [`Concurrency::run()` và deferred work](#concurrencyrun-va-deferred-work)
- [`defer()` và response lifecycle](#defer-va-response-lifecycle)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `argument()` / `option()` | Đọc input đã khai báo của command | Khác nhau ở positional argument và named option |
| `hasArgument()` / `hasOption()` | Kiểm tra input có tồn tại trong definition | Không đồng nghĩa value khác null |
| `Artisan::call()` / `Artisan::queue()` | Gọi command đồng bộ hoặc đưa command vào queue | Khác process boundary, retry và failure lifecycle |
| `Bus::fake()` / `Queue::fake()` | Chặn dispatch trong test | Không chạy worker hoặc side effect downstream |
| `Event::fake()` / `Notification::fake()` | Chặn event/notification trong test | Fake đúng thời điểm; tránh làm test khác rò global state |
| `Mail::fake()` / `Http::fake()` | Chặn outbound delivery/network | Cần assert payload và prevent stray requests |
| `Bus::dispatchSync()` | Chạy job đồng bộ trong caller | Không có queue isolation/retry như worker |
| `Concurrency::run()` | Chạy closures đồng thời và giữ thứ tự kết quả | Driver/serialization/resource limits quyết định behavior |
| `defer()` / `defer()->always()` | Chạy cleanup sau lifecycle thành công hoặc luôn chạy | Không phải durable queue; process chết có thể mất callback |
| `defer()->forget()` | Hủy callback deferred đã đặt tên | Cần quản lý tên callback ổn định |

## Artisan command API

```php
Artisan::call('reports:rebuild', ['--since' => '2026-01-01']);
$output = Artisan::output();
// Output: command chạy trong process hiện tại; `$output` chứa stdout và return value là exit code.
```

Nếu cùng chức năng cần gọi từ HTTP, job và CLI, chuyển thao tác thật vào application service rồi để command/controller cùng gọi service đó.

- `Artisan::call($command, $parameters)`: chạy command trong process hiện tại, trả exit code; phù hợp gọi command từ code có chủ đích, không phải thay thế application service.
- `Artisan::queue(...)`: dispatch command vào queue nếu command/driver setup hỗ trợ; lỗi chuyển sang worker lifecycle.
- `Artisan::starting(...)`: đăng ký callback khi Artisan khởi động; dùng cho bootstrap/diagnostics thay vì side effects mỗi command.
- `$this->call(...)` / `$this->callSilently(...)`: command gọi command khác; dễ tạo coupling giữa CLI presentation layer và command logic.
- `withPrompts(...)`: trong test, giả lập câu trả lời interactive.

Command nên parse input, gọi application service và định dạng exit code/output; business rules nên nằm ngoài Command để được gọi từ HTTP/queue/test mà không giả lập terminal.

#### `Artisan::call(...)`

```php
$exitCode = Artisan::call('reports:rebuild', ['--since' => '2026-01-01']);
$output = Artisan::output();

// Output: command chạy đồng bộ trong process hiện tại; `$exitCode` và stdout có thể được đọc ngay.
```

**Bản chất.** `Artisan::call()` đưa một command vào application process hiện tại và trả exit code sau khi command kết thúc. Nó giữ cùng memory/config/state của caller, không tạo process isolation hay queue durability.

**Khi dùng.** Dùng cho orchestration nội bộ, test hoặc command wrapper đã kiểm soát input. Với business work dài, cần retry hoặc cần tách memory, gọi application service rồi dispatch job/process thay vì gọi command lồng nhau.

> [!NOTE]
> Khi kiểm tra, exit code khác `0` phải đi vào error path và output không bị coi là business result nếu command chưa hoàn tất. Không gọi command từ HTTP path nếu timeout của request thấp hơn runtime command.

#### `Artisan::queue(...)`

```php
$pending = Artisan::queue('reports:rebuild', ['--since' => '2026-01-01']);

// Output: command được đưa vào queue; việc chạy, retry và failure chuyển sang worker lifecycle.
```

**Bản chất.** `Artisan::queue()` serialize command và parameters để worker thực thi sau, nên boundary chuyển từ caller sang queue. Nó không đồng nghĩa command đã chạy thành công và không thay thế idempotency của command handler.

**Khi dùng.** Dùng khi command phù hợp queue serialization và có thể chạy ngoài request. Nếu cần payload/queue/tries rõ hoặc muốn test business logic độc lập, dispatch job/application service tường minh sẽ dễ kiểm soát hơn.

> [!WARNING]
> Khi kiểm tra, queue push thành công chỉ chứng minh producer đã enqueue; cần test serialization, retry, timeout và duplicate execution riêng. Không truyền closure, resource hoặc state request sống vào command parameters.

## Command prompts, output và isolation

#### `argument()`

```php
$since = $this->argument('since');

// Output: đọc positional argument đã khai báo; thiếu argument trả null nếu không required.
```

**Bản chất.** `argument($key)` đọc một argument theo tên trong command signature. Nó không validate business format và không nên tự query/mutate domain state.

**Khi dùng.** Dùng sau khi command definition đã khai báo argument; parse/validate rồi truyền value vào application service.

> [!NOTE]
> Khi kiểm tra, argument thiếu/không hợp lệ bị chặn ở validation layer trước service; `argument()` tự nó chỉ đọc raw input.

#### `option()`

```php
$dryRun = $this->option('dry-run');

// Output: đọc named option; boolean/string semantics phụ thuộc signature.
```

**Bản chất.** `option($key)` đọc option được truyền bằng `--name` trong command signature. Option có thể có value hoặc là switch boolean; không nên suy đoán type ngoài definition.

**Khi dùng.** Dùng cho mode như `--dry-run`, `--queue=high`; kiểm tra option combination trước khi chạy side effect.

> [!NOTE]
> Khi kiểm tra, `--dry-run` không tạo side effect và option có value sai bị từ chối; đừng dùng truthiness để phân biệt option boolean với string.

#### `hasArgument()`

```php
$declared = $this->hasArgument('since');

// Output: true nếu command definition có argument này, kể cả value hiện tại là null.
```

**Bản chất.** `hasArgument()` kiểm tra schema của command, không kiểm tra người dùng có truyền value hay value hợp lệ.

**Khi dùng.** Dùng khi code hỗ trợ nhiều command definition hoặc command composition; với command cố định, khai báo signature rõ và tránh branch reflection không cần thiết.

> [!NOTE]
> Khi kiểm tra, `hasArgument()` vẫn trả true khi argument được khai báo nhưng value là null; dùng `argument()`/validation để kết luận input có giá trị.

#### `hasOption()`

```php
$declared = $this->hasOption('dry-run');

// Output: true nếu option có trong definition, không nói option có đang bật hay không.
```

**Bản chất.** `hasOption()` kiểm tra option declaration. Phân biệt nó với `$this->option('dry-run')`, vốn đọc value hiện tại.

**Khi dùng.** Dùng khi command wrapper cần kiểm tra capability của command; không dùng thay validation của option value.

> [!NOTE]
> Khi kiểm tra, option có trong signature nhưng đang off vẫn trả true; chỉ `option('dry-run')` mới cho biết trạng thái/value hiện tại.

- `argument()`, `option()`, `hasArgument()`, `hasOption()` đọc input khai báo; validate input ngay ở boundary command.
- `confirm`, `choice`, `ask`, `secret`, `anticipate`, `suggest` là UX cho terminal; command automation nên có option/non-interactive mode thay vì phụ thuộc prompt.
- `info`, `warn`, `error`, `line`, `table`, `withProgressBar` định dạng output; đừng dùng log API làm stdout contract.
- `Isolatable` + `--isolated`: dùng atomic cache lock để ngăn cùng command chạy đồng thời; cần cache driver phù hợp và các server dùng chung cache. Không thay row lock/unique constraint cho dữ liệu.
- `--isolated=12`: có thể chọn exit code nếu không lấy được lock; nếu bỏ giá trị, command mặc định có thể kết thúc thành công dù instance khác đang chạy.

## Testing fakes và assertions

#### `Bus::fake()`

```php
Bus::fake();

$service->rebuild($reportId);

Bus::assertDispatched(RebuildReport::class, fn (RebuildReport $job) => $job->reportId === $reportId);
// Output: service đã dispatch job; handler của RebuildReport không được thực thi.
```

**Bản chất.** `Bus::fake()` thay bus dispatcher bằng recorder trong test process. Nó ghi nhận command/job, payload, connection, queue và delay nhưng không chạy handler hoặc listener downstream.

**Khi dùng.** Dùng để test orchestration: service có dispatch đúng job sau khi validate hay không. Dùng `Bus::dispatchSync()` hoặc test handler riêng khi cần chứng minh business logic đã chạy.

> [!NOTE]
> Khi kiểm tra, `assertDispatched()` phải kiểm tra đúng class, payload và timing; fake không chứng minh serialization, after-commit hay worker đã xử lý job.

#### `Bus::dispatchSync`

```php
$result = Bus::dispatchSync(new RebuildReport($reportId));
// Output: handler chạy trong process hiện tại và trả result/throw exception ngay tại call site.
```

**Bản chất.** `Bus::dispatchSync()` bypass queue worker và thực thi job handler đồng bộ trong caller. Exception, transaction scope, memory và timeout thuộc process hiện tại; không có retry/visibility timeout của queue.

**Khi dùng.** Dùng cho command cần kết quả ngay hoặc test handler qua dispatch pipeline. Không dùng để giả lập durable delivery cho email, webhook hoặc workload dài.

> [!NOTE]
> Khi kiểm tra, side effect xuất hiện ngay hoặc exception được throw ngay; nếu caller retry request, handler phải idempotent vì synchronous dispatch không tự chống duplicate.

#### `Queue::fake()`

```php
Queue::fake();

$service->rebuild($reportId);

Queue::assertPushed(RebuildReport::class, fn (RebuildReport $job) =>
    $job->reportId === $reportId && $job->queue === 'reports'
);
// Output: job được ghi nhận ở queue `reports`; worker không chạy trong test này.
```

**Bản chất.** `Queue::fake()` chặn push xuống queue connection và lưu job để assertion. Nó kiểm tra producer contract, không kiểm tra broker, serialization, worker retry hoặc downstream side effect.

**Khi dùng.** Dùng để xác nhận queue name, delay, connection và payload trước delivery. Chạy integration test với broker thật khi cần kiểm tra serialization hoặc worker behavior.

> [!NOTE]
> Khi kiểm tra, nên phân biệt `Queue::assertPushed()` với trạng thái đã xử lý: pushed chỉ chứng minh producer gọi queue, không chứng minh job đã hoàn tất.

#### `Event::fake()`

```php
Event::fake([ReportRebuilt::class]);

$service->rebuild($reportId);

Event::assertDispatched(ReportRebuilt::class);
// Output: event được ghi nhận, listener của event này không chạy trong scope fake.
```

**Bản chất.** `Event::fake()` ngăn event dispatcher gọi listener/observer và ghi nhận event. Fake toàn cục có thể làm thay đổi kết quả tạo model nếu factory phụ thuộc observer.

**Khi dùng.** Dùng `Event::fake([SpecificEvent::class])` hoặc `fakeFor()` để kiểm tra event contract mà vẫn cho các event khác chạy. Test listener/observer bằng test riêng khi cần.

> [!NOTE]
> Khi kiểm tra, event đúng class/payload được dispatch và listener bị chặn đúng phạm vi; tạo fixture trước khi fake nếu fixture cần observer thật.

#### `Notification::fake()`

```php
Notification::fake();

$service->notifyReportReady($user, $report);

Notification::assertSentTo($user, ReportReadyNotification::class);
// Output: notification được ghi nhận cho đúng notifiable; provider SMS/mail không bị gọi.
```

**Bản chất.** `Notification::fake()` thay notification channel manager bằng recorder. Nó kiểm tra notification, recipient và channel/queued intent nhưng không chứng minh provider đã deliver.

**Khi dùng.** Dùng cho application orchestration và channel selection; test `toMail()`/`toArray()` riêng để kiểm tra nội dung, test provider integration để kiểm tra delivery.

> [!NOTE]
> Khi kiểm tra, phải kiểm tra recipient và channel; notification queue có thể tạo duplicate khi retry nên handler/provider cần idempotency hoặc deduplication phù hợp.

#### `Mail::fake()`

```php
Mail::fake();

$mailer->send(new ReportReadyMail($report));

Mail::assertSent(ReportReadyMail::class);
// Output: mailable được ghi nhận; SMTP/API mail provider không nhận request.
```

**Bản chất.** `Mail::fake()` chặn transport và ghi nhận mailable đã gửi hoặc queue. Nó không kiểm tra deliverability và không tạo message thật ở provider.

**Khi dùng.** Dùng để test recipient, subject, mailable và queue intent. Kết hợp assertion HTML/text khi contract nội dung quan trọng.

> [!NOTE]
> Khi kiểm tra, mailable đúng recipient/queue state; fake assertion passing không phải bằng chứng email đã tới inbox hoặc provider đã accept message.

#### `Http::preventStrayRequests()`

```php
Http::preventStrayRequests();
Http::fake(['https://billing.test/*' => Http::response(['ok' => true])]);

$billing->sync($invoice);

Http::assertSentCount(1);
// Output: request ngoài fake map throw exception; outbound traffic ngoài test bị chặn.
```

**Bản chất.** `preventStrayRequests()` biến outbound HTTP chưa được fake thành lỗi thay vì cho phép network thật. Nó là safety net, còn `Http::fake()` mới định nghĩa response giả.

**Khi dùng.** Bật trong test suite để phát hiện URL mới chưa có fixture; khai báo fake theo host/path và assert method, headers, body và retry.

> [!NOTE]
> Khi kiểm tra, request ngoài allowlist fail rõ ràng thay vì gọi Internet; đừng fake quá rộng bằng `*` nếu test cần phát hiện nhầm host hoặc rò credential.

#### `Http::fake`

```php
Http::fake([
    'https://billing.test/*' => Http::response(['status' => 'paid'], 200),
]);

$response = Http::post('https://billing.test/invoices/42/capture');

Http::assertSent(fn ($request) => $request->url() === 'https://billing.test/invoices/42/capture');
// Output: response giả có status `paid`; không có DNS/TLS/provider side effect thật.
```

**Bản chất.** `Http::fake()` thay HTTP client response bằng pattern/closure đã khai báo. Nó kiểm tra application behavior trước response giả, không chứng minh TLS, provider schema, timeout thực hoặc network retry.

**Khi dùng.** Dùng fixture theo status/body/latency để test success, timeout, 429 và malformed response; kết hợp `preventStrayRequests()` để không lọt request ngoài ý muốn.

> [!NOTE]
> Khi kiểm tra, phải kiểm tra cả request gửi đi và nhánh xử lý response/error; fake 200 duy nhất không chứng minh contract của provider hoặc idempotency khi retry.

| API | Kiểm thử | Giới hạn |
| --- | --- | --- |
| `Bus::fake()` / `assertDispatched` | Dispatch job/command | Không chạy handler trừ khi dùng `Bus::dispatchSync` hoặc test handler riêng |
| `Queue::fake()` / `assertPushed` | Job được push tới queue | Không chứng minh worker/serialization/driver vận hành |
| `Event::fake()` / `assertDispatched` | Event phát đúng lúc/payload | Listener bị chặn; test listener riêng |
| `Notification::fake()` / `assertSentTo` | Notification orchestration | Không gọi SMS/email provider |
| `Mail::fake()` / `assertQueued` / `assertSent` | Mailable được gửi hoặc queue | Không kiểm tra deliverability/render ngoài provider |
| `$this->artisan(...)->expectsOutput()->assertExitCode(0)` | CLI contract | Prompt/IO cần khai báo expectations đầy đủ |
| `Http::preventStrayRequests()` | Chặn outbound HTTP chưa fake | Dùng cùng `Http::fake` rõ ràng cho mọi request |

```php
Queue::fake();

$this->artisan('reports:rebuild', ['--since' => '2026-01-01'])
    ->expectsOutputToContain('Đã xếp lịch')
    ->assertExitCode(0);

Queue::assertPushed(RebuildReport::class, fn (RebuildReport $job) =>
    $job->since->toDateString() === '2026-01-01'
);
// Output: assertion chỉ xác nhận payload job được push; worker không chạy trong test.
```

Laravel 13 Queue/Bus/Event/Notification fakes nhận expected-properties array; scalar được so strict và Eloquent model qua `is()`:

```php
Queue::assertPushed(SendInvoice::class, [
    'invoiceId' => $invoice->getKey(),
    'tenantId' => $tenant->getKey(),
]);
// Output: expected-properties assertion so khớp các field payload đã chỉ định.
```

Chọn array assertion cho payload rõ ràng; callback assertion hữu ích với predicate như `availableAt`, queue hoặc logic ghép. Cả hai không thay test idempotency của handler.

Trong test, command vẫn chạy phần parse/validate input thật, còn queue fake chỉ ngăn worker job thực thi. Nếu command gửi job qua `Bus` thay vì `Queue`, dùng đúng facade fake tương ứng.

Worker option `php artisan queue:work --memory=60%` (Laravel 13) nhận tỷ lệ trên PHP `memory_limit`; dùng làm recycle threshold theo container, không phải memory isolation cho job đang chạy.

## Database assertions, HTTP contract và thời gian

### Database state: assert theo invariant cần chứng minh

```php
$this->assertDatabaseHas('orders', [
    'id' => $order->id,
    'status' => 'paid',
]);

$this->assertSoftDeleted($order);
$this->assertDatabaseCount('outbox_messages', 1);
// Output: database assertions kiểm tra row/state/cardinality; không kiểm tra query plan hoặc provider side effect.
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
// Output: response đúng public JSON contract và không lộ `internal_cost`.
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
// Output: event được fake trong closure rồi dispatcher state được khôi phục sau khi closure kết thúc.
```

Trong Laravel test case, `$this->travel()`, `travelTo()`, `freezeTime()` và `travelBack()` quản lý clock test thuận tiện hơn; luôn khôi phục thời gian nếu test tự quản lý Carbon để tránh rò state sang test khác. Fake event toàn test sẽ chặn listeners/observers; `Event::fakeFor()` chỉ fake trong closure, còn `Event::fake([...])`/`except()` giúp chỉ fake một tập event. Tạo model fixture trước khi fake nếu factory phụ thuộc event/observer thật.

## `Concurrency::run()` và deferred work

#### `Concurrency::run()`

```php
$results = Concurrency::run([
    fn () => Http::get($catalogUrl)->json(),
    fn () => Http::get($pricingUrl)->json(),
]);
// Output: `$results[0]` là catalog và `$results[1]` là pricing theo thứ tự input.
```

**Bản chất.** `Concurrency::run` chạy closures đồng thời theo concurrency driver cấu hình và trả kết quả theo thứ tự tác vụ. Dùng khi các việc độc lập có I/O latency đáng kể; parallelize làm failure/cancellation/timing phức tạp hơn và không làm transaction hay DB writes atomic.

**Khi dùng.** Dùng cho các I/O độc lập có input serializable và timeout riêng. Không dùng cho side effect cần durable completion, shared mutable state hoặc transaction atomic giữa các task.

> [!NOTE]
> Khi kiểm tra, kết quả giữ đúng vị trí closure dù completion order khác; task throw phải có policy fail-fast/aggregate rõ và không làm transaction trở thành atomic.

Closures được serialize hoặc chạy qua process/driver khác tùy cấu hình. Capture object/resource/connection không serialize được có thể thất bại; chỉ truyền dữ liệu nhỏ, serializable và tránh chia sẻ mutable state. Mỗi task có thể mở connection riêng và tăng pressure lên database/service. `Concurrency::defer()` thích hợp cho công việc sau response trong giới hạn lifecycle của process, không phải durable queue.

Không dùng concurrency API cho side effect cần bảo đảm hoàn tất sau process termination; dùng queue bền vững + idempotent handler/outbox. Không coi kết quả của parallel tasks là cùng một database snapshot.

## `defer()` và response lifecycle

#### `defer()`

```php
defer(fn () => Metrics::record($requestId), 'recordMetrics');

if ($request->boolean('skip_metrics')) {
    defer()->forget('recordMetrics');
}

defer(fn () => releaseTemporaryLease($leaseId))->always();
// Output: callback có tên bị hủy nếu `skip_metrics`; cleanup lease vẫn chạy khi completion fail.
```

**Bản chất.** `->always()` đổi completion policy của deferred callback: callback vẫn được flush khi lifecycle kết thúc bằng response lỗi hoặc exception, nhưng vẫn phụ thuộc process còn sống tới thời điểm flush.

**Khi dùng.** Dùng cho telemetry/cleanup best-effort không được phép quyết định business response. Dùng queue hoặc outbox cho payment, webhook, email và side effect cần retry.

> [!NOTE]
> Khi kiểm tra, callback thường chỉ chạy sau completion thành công, còn callback `always()` chạy cả khi response/command/job fail; process crash vẫn có thể làm mất cả hai.

#### `->always()`

```php
defer(fn () => Metrics::record($requestId), 'recordMetrics');

if ($request->boolean('skip_metrics')) {
    defer()->forget('recordMetrics');
}

defer(fn () => releaseTemporaryLease($leaseId))->always();
// Output: callback `always()` được đánh dấu chạy cả khi lifecycle kết thúc bằng exception.
```

**Bản chất.** `defer()->forget($name)` hủy callback đã đăng ký bằng đúng tên trong deferred registry; nó chỉ thay đổi callback nào còn được flush trong lifecycle hiện tại, không rollback side effect đã chạy.

**Khi dùng.** Dùng `always()` cho cleanup cần chạy cả khi lifecycle fail; không dùng để biến callback thành durable task.

> [!NOTE]
> Khi kiểm tra, side effect cleanup chạy ở cả success và failure, nhưng không chạy nếu process bị kill trước khi deferred registry được flush.

#### `defer()->forget($name)`

```php
defer(fn () => Metrics::record($requestId), 'recordMetrics');

if ($request->boolean('skip_metrics')) {
    defer()->forget('recordMetrics');
}

defer(fn () => releaseTemporaryLease($leaseId))->always();
// Output: callback có tên `recordMetrics` có thể bị hủy trước lifecycle; callback lease không có tên vẫn được giữ.
```

**Bản chất.** Laravel `defer()` chạy sau khi response HTTP, Artisan command hoặc queued job hoàn tất thành công. Theo mặc định callback **không chạy** nếu HTTP response là 4xx/5xx hoặc command/job thất bại.

**Khi dùng.** Dùng tên callback ổn định khi có nhánh điều kiện cần hủy cleanup/telemetry trước khi response kết thúc.

> [!NOTE]
> Khi kiểm tra, callback đúng tên không chạy sau `forget()`; gọi sai tên không hủy callback khác và không tạo persistence.

`defer()` giảm latency khi công việc không ảnh hưởng response, nhưng vẫn chạy trong lifecycle hiện tại. Process crash/deploy/termination có thể làm callback chưa chạy; `always()` chỉ thay điều kiện success, không thêm durability. Dùng cho best-effort telemetry/cleanup; dùng queue/outbox cho email, payment, webhook và business notification cần retry/recovery.

Trong test, `$this->withoutDefer()` khiến deferred callback chạy ngay để test quan sát được side effect; dùng nó có chủ đích vì nó đổi timing so với production. Khi Swoole extension có global `defer()` trùng tên, import rõ `use function Illuminate\Support\defer;` để gọi helper Laravel.

Phân biệt:

| Cơ chế | Khi thực thi | Bền vững qua process crash? |
| --- | --- | --- |
| Callback thường trong request | Trước response hoàn tất | Không |
| `defer()` / `afterResponse()` | Sau khi response được gửi theo runtime | Không đảm bảo |
| Queue job | Worker nhận sau dispatch | Theo durability cấu hình queue/broker |
| Transactional outbox + publisher | Sau commit, retry được từ DB | Có thể khôi phục nếu triển khai publisher đúng |

## Ví dụ trọng tâm

API này minh họa command exit code, test isolation and concurrency behavior.

```php
$this->artisan('orders:rebuild')->assertExitCode(0);
// Output: command kết thúc với exit code đã xác định; assertion không thay integration test driver.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Bus::fake()` / `Queue::fake()` | Kiểm tra producer orchestration | Không chứng minh handler hoặc worker đã chạy |
| `Event::fake()` | Kiểm tra event dispatch mà chặn listener | Có thể làm factory/observer behavior khác production |
| `Http::fake()` + `preventStrayRequests()` | Kiểm soát outbound request trong test | Không chứng minh provider/network thật |
| `Concurrency::run()` | I/O độc lập cần parallel trong process boundary | Không durable, không atomic và có resource pressure |
| `defer()` | Best-effort work sau response/command success | Mất khi process chết; dùng queue/outbox cho delivery |

## Lưu ý khi sử dụng

> [!WARNING]
> Artisan test kiểm tra command contract; concurrency/time travel/fake cần test riêng với boundary phù hợp.

## Tham khảo

- [Artisan Console](https://laravel.com/docs/13.x/artisan)
- [Concurrency](https://laravel.com/docs/13.x/concurrency)
- [Deferred functions](https://laravel.com/docs/13.x/helpers#deferred-functions)
- [Testing](https://laravel.com/docs/13.x/testing)
- [HTTP tests](https://laravel.com/docs/13.x/http-tests) · [Database testing](https://laravel.com/docs/13.x/database-testing) · [Mocking/time travel](https://laravel.com/docs/13.x/mocking#interacting-with-time)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Events](https://laravel.com/docs/13.x/events)
- [Workflow tin cậy trong repo](../../topics/10-reliable-workflows/README.md)

- [Tài liệu Laravel 13 — testing](https://laravel.com/docs/13.x/testing)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
