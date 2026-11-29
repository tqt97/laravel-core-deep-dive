# Queue, event dispatch và cache coordination

> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · Ví dụ chưa chạy trong ứng dụng của repo. Queue/cache APIs là điều phối và truyền tải; không tự tạo bảo đảm nghiệp vụ exactly-once.

## Dispatch API

| API | Đối tượng/kết quả | Khi nào dùng |
| --- | --- | --- |
| `Job::dispatch(...)->onQueue($name)` | PendingDispatch | Chọn queue cụ thể cho lần dispatch |
| `->onConnection($connection)` | PendingDispatch | Chọn backend connection |
| `->delay($when)` | PendingDispatch | Trì hoãn khả dụng; backend có giới hạn delay riêng |
| `->afterCommit()` | PendingDispatch | Đợi transaction hiện hành commit rồi mới enqueue |
| `->beforeCommit()` | PendingDispatch | Override cấu hình after-commit connection khi nghiệp vụ cần trước commit |
| `->afterResponse()` | PendingDispatch | Chạy dispatch sau response trong process; không phải queue durability/retry |
| `Job::dispatchIf($condition, ...)` / `dispatchUnless` | PendingDispatch hoặc null tùy nhánh | Dispatch có điều kiện |
| `Bus::chain([...])` | Pending chain | Job sau chỉ chạy khi job trước thành công theo semantics chain |
| `Bus::batch([...])` | Batch | Theo dõi nhiều job, callback success/failure/cancel |
| `Queue::route(Job::class, connection:, queue:)` | Cấu hình default routing Laravel 13 | Định tuyến mặc định theo class; dispatch có thể override |
| `->onGroup($group)` (SQS FIFO) | Chọn message group | Tuần tự trong group, song song giữa group; group nóng giới hạn throughput |

`afterCommit` giải quyết job đọc dữ liệu chưa commit; không đóng khoảng hở process chết sau DB commit trước broker publish. Cần delivery intent bền vững thì dùng outbox. `afterResponse` vẫn phụ thuộc process HTTP và phù hợp công việc nhỏ không cần độ tin cậy queue.

```php
Bus::chain([
    new GenerateInvoicePdf($invoiceId),
    new SendInvoiceEmail($invoiceId),
])->onQueue('invoices')->dispatch();

$batch = Bus::batch($jobs)
    ->name('rebuild-report:'.$reportId)
    ->allowFailures()
    ->dispatch();
```

Chain dừng theo failure semantics của job trước; batch theo dõi từng job và callback aggregate. Nếu job chain cần cùng database invariant, queue chain không thay transaction; thiết kế trạng thái/recovery và test failed/cancelled paths.

### Payload job, model serialization và missing model

`SerializesModels` lưu định danh model rồi truy vấn lại lúc worker hydrate job; đây không phải snapshot dữ liệu tại thời điểm dispatch. Model có thể bị sửa/xóa và tenant context có thể đổi; serialized model không phải bằng chứng authorization, nên handler phải re-check tenant/quyền và state. Relationship đã load được serialize rồi load lại đầy đủ; ràng buộc query trước lúc dispatch không còn hiệu lực khi restore. Giới hạn quan hệ ngay trong job hoặc gỡ quan hệ bằng `withoutRelations()`:

```php
public Podcast $podcast;

public function __construct(Podcast $podcast)
{
    $this->podcast = $podcast->withoutRelations();
}
```

Laravel 13 có `#[DeleteWhenMissingModels]` để âm thầm xóa job nếu model không còn tồn tại. Chỉ dùng khi việc bỏ tác vụ sau khi xóa model là đúng nghiệp vụ; job gửi tiền, audit hoặc cleanup bắt buộc cần chính sách xử lý missing model rõ ràng thay vì bỏ qua.

```php
use App\Models\Podcast;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\SerializesModels;

#[DeleteWhenMissingModels]
final class RebuildPreview implements ShouldQueue
{
    use SerializesModels;

    public function __construct(public Podcast $podcast) {}
}
```

Không đưa credential, token hay object graph lớn vào payload. Queue là storage trung gian có quyền truy cập riêng; payload có thể bị giữ ở broker/failed-jobs table trong thời gian dài.

## Retry, timeout và uniqueness

| Cơ chế | Bảo vệ điều gì | Không bảo vệ điều gì |
| --- | --- | --- |
| `$tries` / `#[Tries]` | Giới hạn attempt | Attempt có thể bị tiêu thụ do release/timeout/middleware; không chỉ là số lần `handle()` bắt đầu |
| `backoff()` / `#[Backoff]` | Thời gian trước lần retry tiếp | Không tự thêm jitter/deadline theo mọi cấu hình |
| `retryUntil()` / `#[RetryFor]` | Giới hạn cửa sổ thời gian thử | `retryUntil` có precedence theo docs khi cùng khai báo |
| `#[Timeout]`, `#[FailOnTimeout]` | Worker timeout/fail behavior | Phải nhỏ hơn queue visibility/`retry_after` phù hợp; xử lý side effect dở dang |
| `ShouldBeUnique` | Chặn dispatch trùng khi lock còn giữ | Không chặn handler duplicate do redelivery/lock expiry; không áp dụng mọi batch semantics |
| `ShouldBeUniqueUntilProcessing` | Giữ unique đến lúc bắt đầu xử lý | Không serial hóa các handler đang chạy đồng thời sau điểm unlock |
| `WithoutOverlapping($key)` | Hạn chế xử lý job cùng key chồng thời gian | Lock expiry/crash và idempotency vẫn cần xử lý |
| `RateLimited($limiter)` | Giới hạn lượt job theo limiter | Release có thể tiêu tốn attempts; cấu hình tries/backoff phù hợp |
| `ThrottlesExceptions` | Giảm retry dồn khi dependency lỗi | Không thay circuit breaker/domain fallback toàn hệ thống |
| `#[DebounceFor(...)]` | Chỉ giữ dispatch mới nhất trong cửa sổ debounce | Loại trừ `ShouldBeUnique`; thay đổi semantics “mỗi command đều được xử lý” |

Queue backend/cache driver và cluster topology quyết định lock atomic. Unique lock trên `array` hoặc file store cục bộ thường không được chia sẻ giữa container; production worker phải dùng cache backend chung phù hợp. Handler vẫn cần idempotency và side effect provider cần idempotency key/reconciliation.

### Rate-limited job

```php
RateLimiter::for('provider-api', fn (ProcessWebhook $job) =>
    Limit::perMinute(60)->by('provider:'.$job->providerId)
);

public function middleware(): array
{
    return [new RateLimited('provider-api')];
}
```

Khai báo limiter bằng đúng key/subject của dependency. Khi limiter không cho chạy, middleware có thể release job; tăng tries hoặc dùng deadline hợp lý để job không thất bại chỉ vì chờ quota.

## Cache read/write

| API | Semantics | Lưu ý |
| --- | --- | --- |
| `Cache::get($key, $default)` | Đọc value/default | Phân biệt key thiếu với cached null nếu nghiệp vụ cần |
| `Cache::remember($key, $ttl, $callback)` | Read-through, miss thì tính và lưu | Callback có thể chạy đồng thời nhiều lần; không dùng làm exactly-once side effect |
| `Cache::rememberForever()` | Lưu không TTL | Cần invalidation chủ động |
| `Cache::add($key, $value, $ttl)` | Chỉ lưu nếu chưa tồn tại | Atomic với stores hỗ trợ contract; hữu ích làm claim đơn giản nhưng lock API có ownership rõ hơn |
| `Cache::pull($key, $default)` | Đọc rồi xóa | Không giả định atomic consume ở mọi store nếu logic correctness phụ thuộc cạnh tranh |
| `Cache::increment/decrement` | Atomic counter khi store hỗ trợ | Key lifecycle/TTL và overflow cần quản lý |
| `Cache::touch($key, $ttl)` (Laravel 13) | Gia hạn TTL key hiện hữu, trả bool | Không đọc rồi ghi lại value; store custom cần triển khai contract |
| `Cache::flexible($key, [$fresh, $stale], $callback)` | Stale-while-revalidate | Callback refresh được defer; phù hợp dữ liệu stale chấp nhận được, không dùng cho invariant tài chính/quyền |
| `Cache::memo($store)` | Memoized cache repository cho cùng request/job | Đọc key lần đầu từ backing store, lần sau lấy memory; không phải cache giữa request |
| `Cache::tags([...])` | Invalidation theo tag | Không phải mọi driver hỗ trợ tags; portability cần kiểm tra |

Cache key phải mang tenant/locale/version nếu nội dung khác nhau theo ngữ cảnh. Khi key chứa PII, băm hoặc chọn key opaque. Cân nhắc serialization policy Laravel 13: mặc định `cache.serializable_classes=false`, nên ưu tiên arrays/scalars hoặc allowlist class tối thiểu.

`Cache::memo()` hữu ích khi cùng request/job đọc một cache key lặp lại; mutation qua memoized repository sẽ invalidate memo tương ứng. Nó giảm round-trip backing store trong một execution scope, nhưng không giảm miss stampede giữa nhiều request và không thay distributed cache/lock.

### `Cache::flexible()`: stale-while-revalidate có chủ đích

```php
$summary = Cache::flexible('dashboard:'.$tenantId, [30, 180], function () use ($tenantId) {
    return DashboardSummary::forTenant($tenantId);
});
```

Giá trị dưới 30 giây là fresh; trong khoảng stale đến 180 giây Laravel có thể trả stale ngay và defer refresh để response không chờ truy vấn tính lại. Sau ngưỡng stale phải tính lại đồng bộ. Chọn được stale window theo domain: dashboard/search facets có thể chịu stale; balance/permission/stock không. Defer không phải queue bền vững; process có thể dừng. Nếu callback đắt hoặc nhiều request đồng thời, xem lock option API hiện hành và đo stampede trên đúng cache store. Cache callback chỉ nên tạo value, không gửi email/charge hay thực hiện side effect không idempotent.

### Prefix, tags và invalidation

- Prefix là namespace để tránh va chạm key giữa app/environment; `Cache::flush()` có thể xóa toàn store, không chỉ prefix app. Không flush cache dùng chung nếu không kiểm soát toàn bộ consumer.
- Tags tiện invalidate một nhóm key nhưng không có trên mọi store; thiết kế cần chạy được trên production driver, hoặc dùng versioned key khi portability quan trọng.
- `remember()` không đồng nghĩa atomic single-flight: nhiều request miss cùng lúc có thể cùng chạy callback. Ghép `Cache::lock()` hoặc stale-while-revalidate cho workload phù hợp, nhưng đừng biến cache lock thành invariant duy nhất.
- `Cache::add()` atomic theo contract/store cho thao tác insert-if-absent; với critical correctness vẫn cần DB unique constraint/conditional write.

## Atomic lock và concurrency limiter

```php
$lock = Cache::lock('invoice:'.$invoiceId, 15);

if ($lock->get()) {
    try {
        $this->reconcileInvoice($invoiceId);
    } finally {
        $lock->release();
    }
}
```

| API | Ý nghĩa |
| --- | --- |
| `Cache::lock($key, $seconds)` | Tạo lease lock có owner token |
| `$lock->get($callback)` | Acquire ngay; chạy callback nếu lấy được; tự release khi callback hoàn tất |
| `$lock->block($seconds, $callback)` | Chờ hữu hạn để acquire, rồi chạy callback |
| `$lock->owner()` / `Cache::restoreLock(...)` | Chuyển owner token giữa process khi cần acquire/release có chủ đích |
| `Cache::funnel($name)->limit($n)->then(...)` | Giới hạn số callback đồng thời theo store/limiter semantics |
| `Cache::withoutOverlapping($key, $callback, ...)` | Chạy callback dưới lock helper |

Lease có thể hết hạn khi công việc vẫn chạy; process cũ vẫn có thể tiếp tục side effect sau khi worker khác lấy lock. Lock không phải fencing token. Với correctness quan trọng, kết hợp DB conditional update/version/unique constraint hoặc downstream fencing/idempotency.

Với middleware job `WithoutOverlapping`, mặc định key được phân biệt theo class job. Dùng `shared()` khi hai class khác nhau phải khóa cùng một tài nguyên; `dontRelease()` khi job đang trùng thực sự có thể bỏ, thay vì release làm tăng attempts. `expireAfter()` dọn lock bị bỏ lại sau crash nhưng phải lớn hơn thời lượng xử lý hợp lý; TTL ngắn có thể cho phép overlap khi job cũ vẫn chạy.

```php
public function middleware(): array
{
    return [
        (new WithoutOverlapping('provider-status:'.$this->providerId))
            ->shared()
            ->releaseAfter(30)
            ->expireAfter(180),
    ];
}
```

Chỉ thêm `dontRelease()` nếu bỏ job mới không làm mất một thay đổi cần xử lý; với cập nhật trạng thái, debounce/versioned latest-state job thường phù hợp hơn việc bỏ tùy tiện.

## Worker lifecycle, backlog và failure recovery

`--timeout` phải nhỏ hơn `retry_after`/visibility timeout vài giây để worker bị treo được dừng trước khi broker giao lại job. Đặt timeout I/O của HTTP/DB thấp hơn job timeout; timeout PHP không phải lúc nào cũng ngắt được socket extension. Nếu visibility timeout ngắn hơn thời gian xử lý, hai worker có thể chạy cùng job; idempotency vẫn là tuyến bảo vệ cuối. Đồng bộ `retry_after` với thời gian xử lý tối đa và shutdown grace period của orchestrator.

Queue được đọc theo thứ tự ưu tiên trong `--queue=high,default`; queue `high` luôn có việc có thể làm queue sau bị đói. Tách worker pool theo queue/SLO, theo dõi cả độ sâu lẫn tuổi job lâu nhất, và đặt concurrency theo giới hạn downstream thay vì chỉ tăng worker.

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('queue:monitor redis:critical,redis:mail --max=100')
    ->everyMinute();

Schedule::command('queue:prune-batches --hours=48 --unfinished=72 --cancelled=72')
    ->daily();

Schedule::command('queue:prune-failed --hours=720')->daily();
```

`queue:monitor` phát `QueueBusy`; đăng ký listener trong provider để biến signal thành metric/alert (tránh log payload nhạy cảm). Batch dùng database cần pruning có retention rõ; giữ đủ lâu để điều tra/retry trước khi xóa. `queue:retry-batch` chỉ retry các job failed của batch, không có nghĩa toàn batch được chạy lại từ đầu. `queue:restart` yêu cầu worker thoát mềm sau job hiện tại; process manager/container phải khởi động worker thay thế. Khi dùng Horizon, thao tác clear queue bằng `horizon:clear` theo hướng dẫn Horizon thay vì `queue:clear`.

Trên Laravel 13, `QueueBusy::$connectionName` thay cho `$connection`; `JobAttempted::$exception` chứa exception hoặc `null` thay cho cờ boolean `$exceptionOccurred`. Nếu listener/telemetry đọc các event này, cập nhật property khi nâng version.

`queue:work` là process sống lâu: nó giữ application state và không tự nạp code mới. Gọi `queue:restart` sau deploy và để Supervisor/Kubernetes khởi động worker mới; `--max-jobs`/`--max-time` có thể recycle định kỳ để giới hạn memory tăng dần. Tránh tắt interruption polling nếu quy trình deploy dựa vào `queue:restart`. Với Redis `block_for=0`, worker chờ vô hạn và có thể không nhận signal dừng cho tới khi job kế tiếp được xử lý; kiểm tra termination grace period.

Failed job và batch metadata cũng cần retention/PII policy: `queue:prune-failed --hours=720` giữ xấp xỉ 30 ngày rồi xóa record cũ; thiết lập khoảng lưu phù hợp quy trình replay/audit, không xóa trước khi lưu đủ dữ liệu điều tra. `queue:retry`/`queue:retry-batch` có thể lặp side effect đã xảy ra trước crash, vì vậy replay phải an toàn.

### SQS payload overflow và FIFO group

SQS giới hạn kích thước message; Laravel có `overflow` cấu hình trên connection để cất payload lớn (mặc định từ 1 MB khi bật) trong cache rồi gửi pointer. Store phải dùng chung giữa producer và worker, giữ payload đủ lâu cho delay/retry và tách riêng nếu bật `flush_on_clear` vì thao tác clear có thể flush cả store. Theo dõi orphan payload khi job bị xóa/failed/clear; mặc định payload được dọn sau khi job xử lý thành công. Tốt hơn vẫn là giảm payload job, lưu file/object ở storage và truyền key tham chiếu.

Với FIFO, `onGroup()` quyết định thứ tự tuần tự: cùng group giữ thứ tự nhưng chặn song song; khác group chạy đồng thời. Chọn group theo aggregate cần ordering (ví dụ order/customer), tránh một group toàn hệ thống tạo nút cổ chai. SQS deduplication hạn chế enqueue trùng trong cửa sổ của broker, không làm side effect DB/provider của consumer exactly-once; vẫn cần idempotency.

### Gộp queued listener bằng debounce

Laravel 13 cho phép dùng `#[DebounceFor]` trên queued event listener. Đây là cách giữ lần xử lý mới nhất cho cùng một `debounceId()` trong cửa sổ debounce, hữu ích khi nhiều event dồn dập chỉ làm cho một projection/search index cần đồng bộ với trạng thái mới nhất:

```php
use IlluminateContractsQueue\ShouldQueue;
use Illuminate\Queue\Attributes\DebounceFor;

#[DebounceFor(30, maxWait: 120)]
final class RefreshProductIndex implements ShouldQueue
{
    public function debounceId(ProductUpdated $event): string
    {
        return (string) $event->product->getKey();
    }

    public function handle(ProductUpdated $event): void
    {
        // Đọc trạng thái hiện tại, không giả định event là snapshot mới nhất.
        SearchProduct::updateFromDatabase($event->product->getKey());
    }
}
```

`maxWait` chặn việc liên tục nhận event làm listener bị hoãn vô thời hạn. Debounce làm mất các lần xử lý trung gian theo chủ đích; không dùng cho ledger, audit, thanh toán hoặc mỗi-event side effect. Handler nên đọc trạng thái hiện tại và vẫn idempotent. Queue/cache topology phải hỗ trợ coordination giữa worker; kiểm tra phiên bản framework và semantics của debounce trước khi thêm `ShouldBeUnique` (hai cơ chế không ghép cùng một listener/job).

### Pause queue toàn hệ thống

```shell
php artisan queue:pause --all
php artisan queue:resume --all
```

Laravel 13 hỗ trợ pause/resume mọi connection và queue bằng `--all`; đây là trạng thái pause riêng, song song với pause theo queue. Sự kiện `QueuesPaused`/`QueuesResumed` có thể dùng để phát metric hoặc audit vận hành. Tác vụ pause không hủy job đang chạy và không phải cơ chế drain an toàn tự động: trước deploy/schema change, hãy xác định worker hiện tại, job in-flight, producer còn dispatch hay không, và quy trình resume khi deploy lỗi. Bảo vệ quyền chạy Artisan/ops command như quyền thay đổi production.

### Tạm lỗi kết nối Redis

Laravel 13 PhpRedis connection tự reconnect và retry một lần một nhóm lệnh an toàn sau lỗi kết nối tạm thời. Nhóm mặc định tập trung vào lệnh đọc và `SET` không có option; `REDIS_COMMAND_RETRIES` có thể tăng số lần thử. Không mở rộng retry một cách máy móc sang lệnh ghi không idempotent như `INCR`, `LPUSH` hay thao tác nhiều bước: lỗi mất response có thể xảy ra sau khi Redis đã thực thi, khiến retry nhân đôi side effect. Thiết lập deadline tổng ngắn hơn request/job deadline, theo dõi số retry và kiểm tra retry budget cùng timeout ở ứng dụng; reconnect không thay circuit breaker hoặc xử lý Redis failover.

## Event sau commit

Event có thể implement `ShouldDispatchAfterCommit`; queued listeners/jobs có cấu hình `after_commit` hoặc gọi `afterCommit()`. Nếu transaction rollback, event/job đợi commit có thể bị loại bỏ. Event synchronous vẫn nằm trong call path nếu chưa bật cơ chế này; subscriber có thể làm request chậm/lỗi.

Chọn theo yêu cầu:

- Observer/handler đồng bộ: side effect ngắn, nhất quán ngay và fail cùng transaction/use case.
- Queued event sau commit: giảm latency, chấp nhận eventual consistency.
- Transactional outbox: cần lưu bền intent trong cùng transaction và publisher retry; xem [workflow tin cậy](../../topics/10-reliable-workflows/README.md).

## API mở rộng Laravel 13

- `Queue::route(Job::class, connection: ..., queue: ...)`: định tuyến mặc định tập trung theo job class.
- Attributes `#[Tries]`, `#[Backoff]`, `#[Timeout]`, `#[FailOnTimeout]`, `#[RetryFor]`, `#[UniqueFor]`, `#[DebounceFor]`: metadata cấu hình tại class; method/property/config worker có precedence cần đối chiếu.
- `queue:pause --all` / `queue:resume --all`: pause/resume queue trên mọi connection; không drain hoặc hủy job đang chạy.
- `#[DebounceFor]` trên queued listener: gộp burst event theo `debounceId()`; chỉ dùng khi bỏ qua trạng thái trung gian là đúng nghiệp vụ.
- PhpRedis retry lệnh an toàn và `REDIS_COMMAND_RETRIES`: không áp dụng retry tùy tiện với lệnh ghi có thể chạy rồi mất response.
- `Cache::touch`: kéo dài TTL mà không get/put lại item.
- Cache default prefix và serialized object policy đổi khi upgrade 13; xem [catalog API khác](../QUICK_REFERENCE.md).
- Custom queue driver cần triển khai các inspection methods mới trên Queue contract: `pendingSize`, `delayedSize`, `reservedSize`, `creationTimeOfOldestPendingJob`.

Queue/Bus/Event/Notification fakes cũng nhận array properties để match dispatched object; scalar được so strict và Eloquent model bằng `is()`:

```php
Queue::assertPushed(ProcessPodcast::class, [
    'podcast' => $podcast,
    'status' => 'pending',
]);
```

Đây là assertion payload dispatch, không chứng minh worker xử lý thành công hay provider effect xảy ra. Worker command `queue:work --memory=60%` (Laravel 13) nhận tỷ lệ trên PHP `memory_limit`, tiện đặt recycle threshold theo container; nó không phải giới hạn cứng cách ly memory mỗi job.

## Tài liệu tham khảo

- [Queues](https://laravel.com/docs/13.x/queues) · [Events](https://laravel.com/docs/13.x/events) · [Cache](https://laravel.com/docs/13.x/cache) · [Rate Limiting](https://laravel.com/docs/13.x/rate-limiting)
- [Queue monitoring, worker timeout và batch pruning](https://laravel.com/docs/13.x/queues#monitoring-your-queues) · [SQS overflow và FIFO groups](https://laravel.com/docs/13.x/queues#sqs-overflow-storage)
- [Queued relationships, missing models và failed-job retention](https://laravel.com/docs/13.x/queues) · [Laravel 13 upgrade: queue event/contract changes](https://laravel.com/docs/13.x/upgrade#queue)
- [Cache stale-while-revalidate](https://laravel.com/docs/13.x/cache#stale-while-revalidate)
- Mã nguồn: `Illuminate\Queue\Worker`, `Illuminate\Bus\Dispatcher`, `Illuminate\Cache\Repository`, `Illuminate\Cache\Lock`.
