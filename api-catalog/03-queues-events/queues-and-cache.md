# Queue, event dispatch và cache coordination

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải xác định queue/cache driver, commit boundary, lock ownership, retry policy và failure visibility trước khi suy luận consistency.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Dispatch API](#dispatch-api)
- [Retry, timeout và uniqueness](#retry-timeout-va-uniqueness)
- [Cache read/write](#cache-readwrite)
- [Atomic lock và concurrency limiter](#atomic-lock-va-concurrency-limiter)
- [Worker lifecycle, backlog và failure recovery](#worker-lifecycle-backlog-va-failure-recovery)
- [Event sau commit](#event-sau-commit)
- [API mở rộng trong phiên bản hiện hành](#api-mo-rong-trong-phien-ban-hien-hanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Job::dispatch(...)->onQueue($name)` | Chọn queue cho một dispatch | Cần worker đúng queue và SLO |
| `->onConnection($connection)` | Chọn queue backend | Connection khác nhau có visibility/retry semantics khác |
| `->delay($when)` | Trì hoãn job | Không thay deadline hoặc retry policy |
| `->afterCommit()` / `->beforeCommit()` | Chọn thời điểm enqueue quanh transaction | Không tạo atomicity DB-broker |
| `->afterResponse()` | Chạy dispatch sau HTTP response | Phụ thuộc process hiện tại; không có durability queue |
| `dispatchIf()` / `dispatchUnless()` | Dispatch có điều kiện | Nhánh false có thể không trả PendingDispatch |
| `Bus::chain()` / `Bus::batch()` | Orchestrate tuần tự hoặc nhóm job | Chain/batch không thay transaction/recovery model |
| `handle()` / `backoff()` / `retryUntil()` | Thực thi và giới hạn retry | Handler phải idempotent; timeout/visibility phải đồng bộ |
| `WithoutOverlapping()` / `RateLimited()` | Điều phối concurrency/quota | Lock/limiter cần shared store trong cluster |
| `#[DebounceFor(...)]` | Gộp burst theo key | Có chủ đích bỏ các lần xử lý trung gian |
| `Cache::get()` / `pull()` | Đọc hoặc đọc-xóa value | `pull()` không thay distributed transaction/claim protocol |
| `Cache::remember()` / `rememberForever()` | Read-through cache | Miss callback có thể chạy đồng thời; không chứa side effect |
| `Cache::add()` | Insert-if-absent | Atomic phụ thuộc store; lock API có ownership rõ hơn |
| `Cache::increment()` / `decrement()` | Counter atomic theo store | TTL, overflow và key lifecycle phải được quản lý |
| `Cache::touch()` | Gia hạn TTL key hiện hữu | Không get/put lại value; driver phải hỗ trợ contract |
| `Cache::flexible()` / `memo()` | Stale-while-revalidate hoặc memo trong execution scope | Không dùng cho permission/balance/exactly-once state |
| `Cache::lock()` / `Redis::funnel()` | Lock hoặc giới hạn concurrency | Lease expiry không phải fencing token |
| `Queue::route()` | Default connection/queue theo job class | Dispatch call vẫn có thể override |
| `debounceId()` | Xác định key gộp queued listener | Debounce chủ động bỏ intermediate work |

## Dispatch API

#### `Job::dispatch(...)->onQueue($name)`

```php
$pending = GenerateInvoicePdf::dispatch($invoiceId)->onQueue('invoices');
// Output: job được enqueue vào queue `invoices`; cần worker lắng nghe đúng queue.
```

**Bản chất.** `onQueue()` chỉ định queue name cho lần dispatch; nó không khởi động worker, không đổi connection và không đảm bảo job đã được xử lý.

**Khi dùng.** Dùng để tách workload theo SLO, ví dụ `critical`, `invoices` và `low`. Worker/deploy phải khai báo queue tương ứng và job vẫn cần idempotency.

> [!NOTE]
> Khi kiểm tra, payload/inspection ghi đúng queue name và worker command đọc đúng queue đó. Dispatch thành công nhưng không có worker đúng queue vẫn tạo backlog, không phải delivery failure ngay tại caller.

#### `->onConnection($connection)`

```php
GenerateInvoicePdf::dispatch($invoiceId)->onConnection('redis-eu');
// Output: job dùng connection `redis-eu`; retry/visibility phụ thuộc cấu hình connection đó.
```

**Bản chất.** `onConnection()` chọn queue backend cho job; connection có thể khác store, visibility timeout, encryption và retry behavior.

**Khi dùng.** Chọn connection tường minh khi job cần chạy trên region/workload/priority khác mặc định. Connection name phải đến từ server-side routing policy; không nhận trực tiếp từ request vì nó có thể đổi broker, credential hoặc isolation boundary.

> [!NOTE]
> Khi kiểm tra, job xuất hiện trên connection đã chọn và worker cùng connection nhận được nó; `retry_after` phải lớn hơn thời gian xử lý tối đa. Sai connection thường biểu hiện như job “đã dispatch” nhưng không bao giờ được worker hiện tại nhận.

#### `->delay($when)`

```php
SendInvoiceEmail::dispatch($invoiceId)->delay(now()->addMinutes(10));
// Output: job chưa khả dụng trước thời điểm delay; delay không phải deadline hoặc retry schedule.
```

**Bản chất.** `delay()` đặt thời điểm job trở nên khả dụng trong queue backend; worker clock/backend precision có thể làm thời điểm thực tế lệch nhẹ.

**Khi dùng.** Dùng cho reminder hoặc backoff nghiệp vụ cố định. Nếu cần retry theo lỗi, dùng `backoff()`/failure policy; nếu cần đảm bảo thực thi sau một thời điểm, ghi delivery intent bền vững.

> [!NOTE]
> Nếu clock worker lệch hoặc broker precision làm job khả dụng muộn, đó vẫn là delay semantics chứ không phải deadline violation. `delay()` không chống duplicate, không bù broker outage và không thay `retryUntil()`; reminder quan trọng cần persisted intent.

#### `->afterCommit()`

```php
DB::transaction(function () use ($invoiceId): void {
    Invoice::query()->whereKey($invoiceId)->update(['status' => 'paid']);
    RebuildInvoiceProjection::dispatch($invoiceId)->afterCommit();
});
// Output: job chỉ được enqueue sau commit thành công; rollback thì không enqueue job này.
```

**Bản chất.** `afterCommit()` tránh worker đọc transaction state chưa commit. Nó không tạo transaction chung giữa database và broker; process có thể chết sau commit trước khi publish.

**Khi dùng.** Dùng cho job đọc row vừa ghi hoặc projection. Nếu mất event sau commit không chấp nhận được, ghi outbox row trong cùng transaction rồi publish/retry riêng.

> [!IMPORTANT]
> Khi kiểm tra, rollback không tạo job, commit mới làm job khả dụng; process/broker failure giữa hai bước vẫn có thể làm mất intent. `afterCommit()` giải quyết visibility, không giải quyết durability.

#### `->beforeCommit()`

```php
DB::transaction(function () use ($invoiceId): void {
    NotifyAccounting::dispatch($invoiceId)->beforeCommit();
    Invoice::query()->whereKey($invoiceId)->update(['status' => 'paid']);
});
// Output: job có thể được enqueue trước commit; worker có thể thấy dữ liệu cũ hoặc transaction rollback sau đó.
```

**Bản chất.** `beforeCommit()` ưu tiên enqueue trước khi transaction hoàn tất. Đây là trade-off latency versus read-after-commit consistency.

**Khi dùng.** Chỉ dùng khi job không phụ thuộc dữ liệu transaction hoặc có thể tự retry/reconcile. Không dùng cho projection/email cần phản ánh trạng thái commit cuối cùng.

> [!WARNING]
> Với transaction rollback, job đã enqueue vẫn có thể chạy trên record chưa tồn tại hoặc state cũ; đó là hậu quả chủ ý của `beforeCommit()`. Chỉ chọn khi handler tự chịu được missing/stale state và có reconcile, không dùng cho email/projection phụ thuộc commit cuối.

#### `->afterResponse()`

```php
GeneratePreview::dispatch($documentId)->afterResponse();
return response()->json(['accepted' => true]);
// Output: dispatch được thực hiện sau khi response kết thúc trong cùng process; không phải durable queue.
```

**Bản chất.** `afterResponse()` trì hoãn công việc nhỏ sau HTTP response, nhưng vẫn phụ thuộc process PHP hiện tại và không có semantics retry/durability như queue worker.

**Khi dùng.** Dùng cho telemetry hoặc công việc nhẹ không critical. Email, payment, indexing và mọi delivery bắt buộc nên dispatch vào queue thật.

> [!NOTE]
> `afterResponse()` không tạo durable job: PHP-FPM/container bị kill ngay sau response thì callback có thể mất dù HTTP trả `200`. Chỉ dùng cho telemetry/cache hint không critical; mọi side effect bắt buộc phải enqueue vào queue backend.

#### `Job::dispatchIf($condition, ...)`

```php
$pending = RebuildSearch::dispatchIf($shouldRebuild, $productId);
// Output: condition false thì không enqueue job; condition true trả PendingDispatch.
```

**Bản chất.** `dispatchIf()` quyết định có tạo dispatch hay không; nó không phải authorization check và không tự giải thích vì sao condition false.

**Khi dùng.** Dùng cho branch đã được quyết định từ server-trusted state. Condition phải deterministic/idempotent và không lấy trực tiếp từ flag quyền do client gửi.

> [!NOTE]
> Assert cả hai nhánh: không có job khi false và đúng payload/queue khi true. Nếu cần ghi nhận lý do bỏ qua, log/metric ở application layer thay vì suy luận từ queue count.

#### `Job::dispatchUnless($condition, ...)`

```php
ProcessInvoice::dispatchUnless(
    $invoice->isAlreadyProcessed(),
    $invoice->id,
);
// Output: job chỉ được enqueue khi invoice chưa xử lý; condition true thì không tạo dispatch.
```

**Bản chất.** `dispatchUnless()` là nhánh phủ định của `dispatchIf()`: nó dispatch khi condition là `false`. API chỉ điều khiển việc tạo job, không ghi lại lý do bị bỏ qua và không thay thế authorization hoặc idempotency.

**Khi dùng.** Dùng khi điều kiện nghiệp vụ đã có tên rõ như `isAlreadyProcessed()` hoặc `hasFreshProjection()`. Khi điều kiện cần nhiều bước hoặc có side effect, đưa quyết định vào service để dễ audit và test hơn.

> [!NOTE]
> Đừng dùng `dispatchUnless()` như hàng rào chống duplicate duy nhất: hai request có thể cùng đọc trạng thái “chưa xử lý” rồi cùng enqueue. Dùng unique constraint, unique job hoặc idempotency key ở consumer.

#### `Bus::chain([...])`

```php
Bus::chain([
    new GenerateInvoicePdf($invoiceId),
    new SendInvoiceEmail($invoiceId),
])->onQueue('invoices')->dispatch();
// Output: job sau chỉ chạy khi job trước thành công theo chain semantics.
```

**Bản chất.** Chain biểu diễn thứ tự giữa các job; failure của một job dừng các job sau theo semantics chain. Chain không phải transaction và không rollback side effect đã hoàn thành.

**Khi dùng.** Dùng cho workflow tuần tự có state/recovery rõ. Với fan-out và aggregate status, dùng batch; với invariant DB, dùng transaction/outbox riêng.

> [!NOTE]
> Nếu job thứ hai fail, job sau không tự chạy và job đầu không được rollback; retry chain có thể lặp side effect của bước đầu. Persist step status/idempotency key nếu workflow cần resume hoặc operator retry từng bước.

#### `Bus::batch([...])`

```php
$batch = Bus::batch([
    new RebuildInvoiceProjection($invoiceId),
    new RebuildInvoiceSearchDocument($invoiceId),
])
    ->name('invoice-rebuild:'.$invoiceId)
    ->allowFailures()
    ->dispatch();
// Output: một batch có aggregate progress/status; các job trong batch có thể chạy song song.
```

**Bản chất.** `Bus::batch()` tạo metadata và điều phối nhiều job độc lập, khác `chain()` ở chỗ không mặc định tuần tự. `allowFailures()` thay đổi điều kiện hoàn tất; nó không biến job lỗi thành thành công.

**Khi dùng.** Dùng cho fan-out, progress UI hoặc workflow cần biết tổng số job đã hoàn tất/thất bại. Persist domain state riêng nếu cần resume từng bước, bởi batch metadata có retention và pruning policy.

> [!WARNING]
> Callback `then/catch/finally` cũng là queued work và có thể chạy trễ/retry. Không đặt mutation không idempotent vào callback mà không có delivery record; test cancelled, partial failure, pruning và retry-batch.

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
// Output: chain chạy tuần tự; batch theo dõi aggregate progress và cho phép các job độc lập chạy song song.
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
// Output: job chỉ serialize model identity, không kéo toàn bộ relationship graph vào payload.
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
// Output: nếu Podcast bị xóa trước hydrate, job bị xử lý theo semantics DeleteWhenMissingModels.
```

Không đưa credential, token hay object graph lớn vào payload. Queue là storage trung gian có quyền truy cập riêng; payload có thể bị giữ ở broker/failed-jobs table trong thời gian dài.

## Retry, timeout và uniqueness

#### `handle()`

```php
public function handle(): void
{
    $invoice = Invoice::query()->findOrFail($this->invoiceId);
    $this->project($invoice);
}
// Output: worker gọi handle(); exception làm job fail/retry theo policy.
```

**Bản chất.** `handle()` là entrypoint của job execution. Nó có thể chạy nhiều lần, bị timeout hoặc bị kill sau side effect; không được xem một lần gọi là exactly-once.

**Khi dùng.** Đặt orchestration nhỏ trong job và đẩy domain mutation vào service/transaction. Resolve lại model/state trong worker thay vì tin snapshot lúc dispatch.

> [!NOTE]
> Khi kiểm tra, success chỉ ACK sau side effect, exception trước/sau side effect và timeout đều có thể dẫn tới redelivery. Nếu `handle()` gọi provider, dùng idempotency key hoặc reconciliation để retry không tạo duplicate.

#### `backoff()`

```php
public function backoff(): array
{
    return [10, 60, 300];
}
// Output: các attempt retry chờ lần lượt 10s, 60s và 300s theo worker semantics.
```

**Bản chất.** `backoff()` đặt delay giữa các attempt sau exception/release; nó không tăng timeout, không tạo jitter mặc định trong mọi cấu hình và không quyết định lỗi nào được retry.

**Khi dùng.** Dùng delay tăng dần cho dependency tạm lỗi. Chọn tổng retry window nhỏ hơn business deadline và thêm jitter nếu nhiều worker có thể retry đồng thời.

> [!NOTE]
> Khi kiểm tra, lần retry tiếp theo tuân theo backoff đã khai báo và vẫn nằm trong visibility/deadline budget. Backoff dài hơn job deadline chỉ làm backlog kéo dài, không tăng khả năng thành công.

#### `retryUntil()`

```php
public function retryUntil(): DateTimeInterface
{
    return now()->addMinutes(15);
}
// Output: attempt sau deadline bị đánh dấu failed thay vì tiếp tục retry.
```

**Bản chất.** `retryUntil()` giới hạn cửa sổ thời gian retry, khác với `tries` là số attempt. Nó không hủy side effect đã chạy và không thay dead-letter/failure handling.

**Khi dùng.** Dùng cho lỗi dependency có thể hồi phục trong một SLA hữu hạn. Sau deadline cần failed job/reconciliation thay vì retry vô hạn.

> [!NOTE]
> Khi clock vượt `retryUntil()`, lần release tiếp theo phải chuyển job sang failed thay vì kéo dài retry window. Chọn deadline theo business expiry, không theo số attempt; failed handler/reconciliation phải biết job đã hết cửa sổ.

#### `ShouldBeUnique`

```php
final class RebuildCustomerProjection implements ShouldQueue, ShouldBeUnique
{
    public int $uniqueFor = 300;

    public function uniqueId(): string
    {
        return 'customer:'.$this->customerId;
    }
}
// Output: dispatch trùng cùng uniqueId bị chặn trong thời gian unique lock còn hiệu lực.
```

**Bản chất.** `ShouldBeUnique` khóa ở thời điểm dispatch để không tạo nhiều job cùng identity trong khoảng unique lock. Nó không ngăn redelivery sau crash, duplicate sau lock expiry hoặc hai handler chạy chồng nếu correctness boundary đã vượt qua unique lock.

**Khi dùng.** Dùng khi các dispatch trùng trong burst chỉ cần một job đại diện, như rebuild projection/cache. Identity phải bao gồm tenant/resource scope; nếu mọi job đều là fact bắt buộc, không dùng unique để “giảm tải”.

> [!WARNING]
> Khi kiểm tra, hai producer dispatch cùng identity chỉ tạo một job trong thời gian unique lock còn hiệu lực; lock phải được nhìn thấy trên cùng shared cache store và được release/expire sau failure. Cache outage không được biến thành giả định exactly-once; domain vẫn cần idempotency/conditional write.

#### `ShouldBeUniqueUntilProcessing`

```php
final class RefreshSearchDocument implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    public function uniqueId(): string
    {
        return 'product:'.$this->productId;
    }
}
// Output: unique lock được giữ đến lúc job bắt đầu xử lý, sau đó dispatch mới cùng key có thể được nhận.
```

**Bản chất.** `ShouldBeUniqueUntilProcessing` giải phóng uniqueness ngay trước processing thay vì giữ tới khi job hoàn tất. Nó chống enqueue burst nhưng không serialize hai handler kéo dài.

**Khi dùng.** Dùng cho refresh/latest-state jobs nơi job mới có thể chạy sau khi job cũ bắt đầu. Nếu resource không được mutate đồng thời, dùng `WithoutOverlapping` hoặc DB concurrency control thay vì unique-until-processing.

> [!NOTE]
> Khi kiểm tra, dispatch thứ hai trong lúc job cũ còn chạy bị chặn, nhưng sau khi lock release dispatch mới được phép vào; worker crash/expiry phải được quan sát riêng. Nếu mỗi dispatch chứa dữ liệu khác nhau cần xử lý, cơ chế này có thể bỏ mất work có giá trị.

#### `WithoutOverlapping($key)`

```php
public function middleware(): array
{
    return [new WithoutOverlapping('invoice:'.$this->invoiceId)->expireAfter(120)];
}
// Output: cùng invoice key không được xử lý chồng trong thời gian lock còn hiệu lực.
```

**Bản chất.** `WithoutOverlapping` dùng distributed lock để serialize job có cùng key; lock expiry/crash có thể mở lại key khi job cũ vẫn còn side effect.

**Khi dùng.** Dùng cho cùng resource không được mutate đồng thời. Store phải shared giữa worker và job vẫn cần idempotency/fencing ở domain.

> [!NOTE]
> Khi kiểm tra, hai worker cùng key không chạy critical section đồng thời, còn hai key khác nhau vẫn chạy song song; lock timeout/crash phải có recovery path. `expireAfter()` quá ngắn có thể cho phép overlap; quá dài tạo backlog.

#### `RateLimited($limiter)`

```php
public function middleware(): array
{
    return [new RateLimited('provider-api')];
}
// Output: job vượt quota được release/delay theo limiter, không chạy handle ngay.
```

**Bản chất.** `RateLimited` áp quota đã đăng ký bằng `RateLimiter::for()`; release có thể tiêu attempt tùy queue semantics và quota key phải ổn định giữa worker.

**Khi dùng.** Dùng để bảo vệ API/provider quota, không thay timeout/circuit breaker. Chọn key theo provider/tenant và quy định rõ behavior khi limiter store lỗi.

> [!NOTE]
> Khi quota đầy, middleware có thể release job trước `handle()` và attempt/retry budget vẫn bị ảnh hưởng tùy queue semantics. Đặt `tries`/deadline đủ rộng cho thời gian chờ quota, và có fallback khi limiter store unavailable.

#### `ThrottlesExceptions`

```php
public function middleware(): array
{
    return [
        (new ThrottlesExceptions(10, 5 * 60))
            ->backoff(60)
            ->by('provider:'.$this->providerId),
    ];
}
// Output: sau ngưỡng exception, các attempt tiếp theo bị throttle theo key/provider thay vì retry dồn.
```

**Bản chất.** `ThrottlesExceptions` làm chậm job sau nhiều exception trong một khoảng thời gian, khác `RateLimited` ở chỗ nó phản ứng với lỗi thay vì quota bình thường. Nó không phải circuit breaker hoàn chỉnh và không phân biệt đúng/sai nếu mọi exception đều bị gom cùng key.

**Khi dùng.** Dùng để giảm retry storm khi provider đang lỗi liên tục. Chọn key theo dependency/tenant phù hợp, kết hợp timeout, fallback và alert; exception cần phân loại để lỗi validation không làm khóa toàn provider.

> [!WARNING]
> Khi kiểm tra, exception burst cùng key bị throttle, key khác tenant không bị ảnh hưởng và throttle reset đúng thời điểm. Nếu `by()` quá rộng, một tenant lỗi có thể làm chậm mọi tenant; nếu quá hẹp, provider vẫn bị retry storm.

#### `#[DebounceFor(...)]`

```php
#[DebounceFor(5)]
final class RebuildProductSearch implements ShouldQueue
{
    public function __construct(public int $productId) {}
}
// Output: các dispatch cùng debounce identity trong 5 giây được gộp theo semantics attribute.
```

**Bản chất.** `DebounceFor` chủ động bỏ các dispatch trung gian trong cửa sổ debounce; nó khác `ShouldBeUnique` ở mục tiêu gộp burst thay vì chỉ chặn duplicate tồn tại.

**Khi dùng.** Dùng cho search projection hoặc refresh cache khi chỉ trạng thái cuối trong burst có giá trị. Không dùng cho payment, audit hoặc command mà mỗi dispatch là một fact riêng.

> [!NOTE]
> Test burst 1/2/10 dispatch, identity khác nhau và worker restart. Không dùng debounce cho command mà mọi lần phát hành đều phải được xử lý.

#### `#[Tries]`, `#[Backoff]`, `#[Timeout]`, `#[RetryFor]` và `#[UniqueFor]`

```php
#[Tries(5)]
#[Backoff([10, 60, 300])]
#[Timeout(45)]
#[RetryFor(15 * 60)]
#[UniqueFor(10 * 60)]
final class SyncProviderOrder implements ShouldQueue, ShouldBeUnique
{
    public function handle(): void
    {
        // sync với provider bằng idempotency key.
    }
}
// Output: retry/timeout/uniqueness policy được khai báo tại class thay vì rải ở worker config/caller.
```

**Bản chất.** Attributes gom policy queue vào job class: `Tries` giới hạn attempt, `Backoff` đặt delay, `Timeout` giới hạn runtime, `RetryFor` giới hạn cửa sổ retry và `UniqueFor` giới hạn thời gian unique lock. Chúng là metadata policy, không làm side effect transactional hoặc exactly-once.

**Khi dùng.** Dùng khi policy thuộc về loại job và cần review ngay cạnh handler. Chọn tổng retry window nhỏ hơn business deadline, timeout nhỏ hơn broker visibility và unique window phù hợp với thời gian cần gộp duplicate.

> [!WARNING]
> Không trộn nhiều nguồn policy mà không kiểm tra precedence giữa attribute, method/property và worker config. Test exception, timeout, release, unique dispatch và worker redelivery; mỗi side effect vẫn cần idempotency.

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
// Output: job vượt quota được release/delay thay vì chạy handle ngay.
```

Khai báo limiter bằng đúng key/subject của dependency. Khi limiter không cho chạy, middleware có thể release job; tăng tries hoặc dùng deadline hợp lý để job không thất bại chỉ vì chờ quota.

## Cache read/write

#### `Cache::get($key, $default)`

```php
$summary = Cache::get('dashboard:'.$tenantId, []);
// Output: cached value hoặc [] khi key chưa tồn tại; null cần được phân biệt nếu là value hợp lệ.
```

**Bản chất.** `get()` là read-only lookup; nó không load dữ liệu khi miss và không lock callback. Default chỉ áp dụng khi key không có value theo semantics của store.

**Khi dùng.** Dùng khi caller có fallback rõ hoặc muốn cache miss không truy vấn ngay. Key phải chứa tenant/locale/version nếu value khác nhau theo context.

> [!NOTE]
> `get()` không phân biệt được “key thiếu” và “key đang lưu null” nếu caller dùng default mơ hồ; dùng sentinel/default rõ ràng khi hai trạng thái có ý nghĩa khác nhau. Cache miss/outage phải quay về source of truth, không quyết định permission/balance bằng cache.

#### `Cache::remember($key, $ttl, $callback)`

```php
$summary = Cache::remember('dashboard:'.$tenantId, now()->addMinutes(5), function () use ($tenantId) {
    return DashboardSummary::forTenant($tenantId);
});
// Output: hit trả cached value; miss chạy callback rồi lưu value trong 5 phút.
```

**Bản chất.** `remember()` là read-through cache, nhưng nhiều request miss đồng thời vẫn có thể cùng chạy callback. Nó không biến callback thành exactly-once operation.

**Khi dùng.** Dùng cho dữ liệu có thể tính lại và callback thuần về side effect. Ghép lock/stale-while-revalidate nếu stampede là rủi ro.

> [!NOTE]
> Với 10 request cold miss cùng lúc, callback có thể chạy nhiều lần; chỉ lưu value thuần và chấp nhận recompute hoặc ghép lock. Callback throw không được để partial domain mutation bị coi là cache miss bình thường.

#### `Cache::rememberForever()`

```php
$plan = Cache::rememberForever('plan:'.$accountId, fn () => $planRepository->current($accountId));
// Output: value được giữ cho tới khi key bị forget/flush hoặc store tự loại bỏ.
```

**Bản chất.** `rememberForever()` bỏ TTL ở tầng Laravel; nó không đảm bảo value tồn tại vĩnh viễn và dễ giữ dữ liệu stale nếu không có invalidation.

**Khi dùng.** Dùng cho metadata versioned hoặc catalog có invalidation chủ động. Không dùng cho permission/plan cần đổi ngay nếu không có versioned key hoặc explicit forget.

> [!NOTE]
> Khi catalog đổi giá nhưng key `rememberForever()` không bị invalidate/version hóa, request sau vẫn đọc giá cũ không giới hạn TTL. Dùng versioned key hoặc explicit forget; “forever” chỉ bỏ TTL của Laravel, không phải freshness/durability.

#### `Cache::add($key, $value, $ttl)`

```php
$claimed = Cache::add('inbox:'.$messageId, true, now()->addMinutes(10));
// Output: true nếu key chưa tồn tại và value được lưu; false nếu key đã có.
```

**Bản chất.** `add()` là insert-if-absent theo contract của cache store; nó hữu ích cho claim đơn giản nhưng không cung cấp owner/token như `Cache::lock()`.

**Khi dùng.** Dùng cho dedupe nhẹ hoặc marker có TTL. Critical correctness vẫn cần unique constraint/conditional write ở database.

> [!NOTE]
> Hai worker `add()` cùng key chỉ nên có một `true` trên store hỗ trợ atomic insert-if-absent; `false` nghĩa key đã tồn tại, không biết owner/processing status. Dùng TTL ngắn cho marker và lock/DB constraint nếu cần ownership.

#### `Cache::pull($key, $default)`

```php
$token = Cache::pull('one-time-token:'.$userId);
// Output: trả value hiện tại và xóa key; key không tồn tại thì trả null.
```

**Bản chất.** `pull()` kết hợp đọc và xóa trong một API, nhưng atomic consume/độ nhất quán cạnh tranh phụ thuộc store implementation.

**Khi dùng.** Dùng cho ephemeral hint/token khi mất một lần đọc là chấp nhận được. Với claim exactly-once, dùng DB/lock protocol có ownership rõ.

> [!NOTE]
> Nếu hai consumer cùng claim một token, một consumer có thể xóa value trước khi consumer kia xử lý; cache failover còn có thể làm claim không bền. `pull()` phù hợp hint/nonce mất được, không thay inbox/outbox cho side effect bắt buộc.

#### `Cache::increment`

```php
$attempts = Cache::increment('login-attempts:'.$userId);
Cache::put('login-attempts:'.$userId, $attempts, now()->addMinutes(15));
// Output: counter tăng một đơn vị; TTL được đặt riêng sau increment nếu store không giữ TTL khi tạo key.
```

**Bản chất.** `increment()` là numeric operation phụ thuộc store; nó không tự áp TTL, không rollback khi downstream fail và không đại diện cho ledger transaction.

**Khi dùng.** Dùng cho metric, quota hint hoặc rate counter có lifecycle rõ. Với số dư/ledger, ghi database transaction thay vì cache counter.

> [!NOTE]
> Hai worker tăng đồng thời có thể cho counter atomic theo store nhưng vẫn không tạo audit trail hay business invariant. Đặt TTL ngay sau khi tạo key và chấp nhận race/loss nếu counter chỉ là telemetry.

#### `Cache::decrement`

```php
$remaining = Cache::decrement('quota:'.$tenantId.':remaining);
// Output: counter giảm một đơn vị; giá trị âm/underflow phải được xử lý theo policy của store và domain.
```

**Bản chất.** `decrement()` giảm numeric value hiện tại; nó không tự ngăn giá trị xuống dưới zero và không phải cơ chế reserve/consume có rollback.

**Khi dùng.** Dùng cho hint/quota đơn giản khi underflow chấp nhận được hoặc đã có conditional check khác. Với quota cần chính xác, dùng atomic Lua/transactional DB hoặc rate limiter có contract rõ.

> [!WARNING]
> Nếu request fail sau `decrement()`, quota cache có thể bị trừ vĩnh viễn; đừng dùng nó làm nguồn sự thật cho inventory, balance hoặc entitlement. Ghi reconciliation khi counter lệch source.

#### `Cache::touch($key, $ttl)`

```php
$refreshed = Cache::touch('session-hint:'.$sessionId, now()->addMinutes(30));
// Output: true khi TTL của key hiện hữu được gia hạn; value không bị đọc/ghi lại.
```

**Bản chất.** `touch()` chỉ gia hạn TTL của key hiện hữu, không tạo value mới và không đảm bảo driver nào cũng hỗ trợ giống nhau.

**Khi dùng.** Dùng cho lease hint/session marker khi store contract đã được kiểm tra. Không dùng để gia hạn lock; lock có owner/lease semantics riêng.

> [!NOTE]
> `touch()` trên key thiếu có thể trả `false` và không tạo marker; custom driver có thể khác về TTL precision. Nó chỉ kéo dài value thường, không giữ owner token, nên lock lease phải dùng `Cache::lock()`.

#### `Cache::flexible($key, [$fresh, $stale], $callback)`

```php
$summary = Cache::flexible('dashboard:'.$tenantId, [30, 180], function () use ($tenantId) {
    return DashboardSummary::forTenant($tenantId);
});
// Output: fresh trả ngay; stale có thể trả value cũ và defer refresh; quá stale thì tính lại đồng bộ.
```

**Bản chất.** `flexible()` là stale-while-revalidate: fresh window ưu tiên freshness, stale window ưu tiên latency. Callback refresh deferred không phải durable queue.

**Khi dùng.** Dùng cho dashboard/search facets chịu được stale. Không dùng cho permission, balance, stock hoặc state cần exact freshness.

> [!NOTE]
> Khi kiểm tra, fresh trả ngay value mới, stale trả value cũ và lên lịch refresh, expired chạy callback đồng bộ; callback exception không được biến thành value hợp lệ. Callback chỉ nên tạo value thuần, không gửi mail/charge hoặc mutate domain state.

#### `Cache::memo($store)`

```php
$cache = Cache::memo('redis');

$first = $cache->get('tenant:'.$tenantId.':plan');
$second = $cache->get('tenant:'.$tenantId.':plan');
// Output: lần đọc đầu có thể gọi backing store; lần đọc sau dùng memo trong cùng execution scope.
```

**Bản chất.** `memo()` bọc cache repository bằng lớp memoization trong request/job hiện tại. Nó giảm round-trip lặp lại trong cùng process nhưng không chia sẻ memory giữa request và không tự giải quyết cache miss đồng thời.

**Khi dùng.** Dùng khi một use case đọc cùng key nhiều lần qua nhiều service và muốn giữ một nguồn cache nhất quán trong execution scope. Chọn store backing rõ ràng; không dùng memo như nơi lưu state cần tồn tại qua request.

> [!NOTE]
> Khi kiểm tra, hai lần đọc cùng key trong một execution scope chỉ chạm backing store một lần, nhưng request/job scope mới phải đọc lại; `forget()` phải làm mất memoized value. Nếu state có thể thay đổi giữa hai lần đọc, memoization có thể trả snapshot cũ có chủ đích.

#### `Cache::tags([...])`

```php
$tenantCache = Cache::tags(['tenant:'.$tenantId, 'catalog']);
$tenantCache->put('products:featured', $products, now()->addMinutes(10));

Cache::tags(['tenant:'.$tenantId, 'catalog'])->flush();
// Output: các key gắn cùng tag bị invalidated theo semantics của cache store.
```

**Bản chất.** `tags()` tạo repository có namespace invalidation theo tag; `flush()` xóa các entry thuộc tag thay vì phải biết từng key. Hỗ trợ tag phụ thuộc driver và không nên mặc định là portable giữa mọi cache backend.

**Khi dùng.** Dùng khi nhiều key cùng phụ thuộc một aggregate/version và production driver hỗ trợ tags. Nếu cần portability, dùng versioned key hoặc explicit key registry thay vì khóa kiến trúc vào tags.

> [!WARNING]
> Khi kiểm tra, flush tenant A không làm mất key của tenant B dù cùng store; tag prefix phải ổn định và driver production phải hỗ trợ tag contract. Không dùng tag quá rộng hoặc store dùng chung với ứng dụng khác nếu không kiểm soát metadata.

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

Khác `remember()`, `memo()` không chịu trách nhiệm tính value khi miss và cũng không tạo entry dùng chung cho request sau. Dùng `remember()` khi cần read-through persistence; dùng `memo()` khi value đã được cache và cùng execution scope chỉ cần tránh nhiều lần đọc backing store. Nếu một service mutate/forget key, phải kiểm tra memoized repository đã invalidate local value trước khi đọc lại.

Giá trị dưới 30 giây là fresh; trong khoảng stale đến 180 giây Laravel có thể trả stale ngay và defer refresh để response không chờ truy vấn tính lại. Sau ngưỡng stale phải tính lại đồng bộ. Chọn được stale window theo domain: dashboard/search facets có thể chịu stale; balance/permission/stock không. Defer không phải queue bền vững; process có thể dừng. Nếu callback đắt hoặc nhiều request đồng thời, xem lock option API hiện hành và đo stampede trên đúng cache store. Cache callback chỉ nên tạo value, không gửi email/charge hay thực hiện side effect không idempotent.

### Prefix, tags và invalidation

- Prefix là namespace để tránh va chạm key giữa app/environment; `Cache::flush()` có thể xóa toàn store, không chỉ prefix app. Không flush cache dùng chung nếu không kiểm soát toàn bộ consumer.
- Tags tiện invalidate một nhóm key nhưng không có trên mọi store; thiết kế cần chạy được trên production driver, hoặc dùng versioned key khi portability quan trọng.
- `remember()` không đồng nghĩa atomic single-flight: nhiều request miss cùng lúc có thể cùng chạy callback. Ghép `Cache::lock()` hoặc stale-while-revalidate cho workload phù hợp, nhưng đừng biến cache lock thành invariant duy nhất.
- `Cache::add()` atomic theo contract/store cho thao tác insert-if-absent; với critical correctness vẫn cần DB unique constraint/conditional write.

## Atomic lock và concurrency limiter

#### `Cache::lock($key, $seconds)`

```php
$lock = Cache::lock('invoice:'.$invoiceId, 15);

if ($lock->get()) {
    try {
        $this->reconcileInvoice($invoiceId);
    } finally {
        $lock->release();
    }
}
// Output: chỉ một worker sở hữu lease được chạy phần reconcile trong thời hạn 15 giây.
```

**Bản chất.** `Cache::lock()` tạo một distributed lease với owner token trong cache store hỗ trợ atomic lock. `get()` không chờ; nếu lock đang bị giữ, nó trả `false` và callback/critical section không được chạy.

**Khi dùng.** Dùng để giảm xử lý đồng thời trên cùng resource như invoice, webhook hoặc rebuild projection. Chọn TTL dài hơn thời gian xử lý bình thường nhưng ngắn hơn thời gian cần bảo vệ khi worker chết.

> [!WARNING]
> Lease hết hạn không dừng process cũ. Nếu worker còn chạy sau khi TTL hết, worker mới có thể lấy lock và hai process vẫn cùng tạo side effect; correctness quan trọng phải có fencing/version/unique constraint hoặc idempotency ở downstream.

#### `$lock->get($callback)`

```php
$lock = Cache::lock('invoice:'.$invoiceId, 30);

$processed = $lock->get(function (): bool {
    $this->reconcileInvoice($this->invoiceId);

    return true;
});
// Output: callback trả về true khi acquire thành công; lock tự release sau callback.
```

**Bản chất.** Dạng callback kết hợp acquire, thực thi và release trong một scope. Nếu không acquire được, callback không chạy và kết quả thường là `false`; exception trong callback vẫn cần được để nổi lên để caller/worker xử lý.

**Khi dùng.** Dùng khi critical section ngắn và lifecycle lock nên được đóng gói. Nó giảm rủi ro quên `release()`, nhưng không biến side effect thành transaction nguyên tử.

> [!NOTE]
> Không gọi API bên ngoài với thời gian không giới hạn trong callback. Đặt timeout cho I/O và kiểm tra TTL đủ dài; nếu operation có thể kéo dài, dùng fencing hoặc thiết kế retry/reconciliation thay vì tăng TTL vô hạn.

#### `$lock->block($seconds, $callback)`

```php
$lock = Cache::lock('invoice:'.$invoiceId, 30);

$lock->block(5, function (): void {
    $this->reconcileInvoice($this->invoiceId);
});
// Output: worker chờ tối đa 5 giây để lấy lock; hết thời gian sẽ ném LockTimeoutException.
```

**Bản chất.** `block()` retry việc acquire trong một cửa sổ hữu hạn rồi mới chạy callback. Thời gian chờ này là contention budget, không phải thời gian TTL; lock sau khi acquire vẫn chỉ sống 30 giây trong ví dụ.

**Khi dùng.** Dùng khi bỏ qua ngay sẽ làm mất một cơ hội xử lý và mức chờ vài giây rẻ hơn việc release/requeue job. Với HTTP request, đặt wait ngắn để không biến lock contention thành thread exhaustion.

> [!WARNING]
> Bắt riêng `LockTimeoutException` và quyết định retry, trả conflict hoặc chuyển sang queue. Không nuốt exception rồi báo thành công, vì caller sẽ mất tín hiệu rằng critical section chưa chạy.

#### `$lock->owner()`

```php
$lock = Cache::lock('invoice:'.$invoiceId, 30);

if ($lock->get()) {
    $ownerToken = $lock->owner();
    DispatchInvoiceReconciliation::dispatch($invoiceId, $ownerToken);
}
// Output: owner token được đưa vào payload để process khác có thể quản lý đúng lease.
```

**Bản chất.** `owner()` lấy token gắn với lần acquire thành công. Token này là định danh quyền sở hữu lease, không phải business identifier và không nên bị thay bằng resource key.

**Khi dùng.** Dùng khi request chỉ claim lock rồi giao phần xử lý cho job/worker khác. Payload phải mang owner token cùng resource identity; job nhận token sẽ restore lock và release trong `finally` hoặc failure cleanup.

> [!WARNING]
> Token bị lộ cũng là quyền thao tác lock, nên không ghi log công khai. Nếu dispatch job thất bại sau khi acquire, phải có cleanup hoặc recovery để tránh giữ lease đến hết TTL.

#### `Cache::restoreLock($key, $owner)`

```php
public function handle(): void
{
    $lock = Cache::restoreLock('invoice:'.$this->invoiceId, $this->ownerToken);

    try {
        $this->reconcileInvoice();
    } finally {
        $lock->release();
    }
}
// Output: job dùng owner token đã chuyển giao để release đúng lock đã acquire.
```

**Bản chất.** `restoreLock()` dựng lại lock handle bằng owner token từ process khác; nó không acquire một lock mới. Nếu token không còn hợp lệ hoặc lease đã hết hạn, release không thể biến operation đã chạy thành exclusive.

**Khi dùng.** Dùng cho workflow claim ở request rồi xử lý ở queue worker, khi resource identity và owner token được truyền cùng nhau. Đặt failure cleanup và TTL đủ dài cho khoảng chờ giữa hai process.

> [!WARNING]
> Khi kiểm tra, chỉ token owner hợp lệ mới restore được lock, còn key giống nhau nhưng token khác phải bị từ chối; job đến trễ sau lease expiry không được xem là owner hiện tại. Với operation quan trọng, DB version/conditional update vẫn phải là hàng rào correctness.

#### `Redis::funnel($name)->limit($n)->then(...)`

```php
Redis::funnel('provider-api:'.$providerId)
    ->limit(2)
    ->then(function (): void {
        $this->callProvider();
    }, function (): void {
        $this->releaseOrRecordContention();
    });
// Output: tối đa 2 callback được phép theo limiter; nhánh thất bại xử lý contention.
```

**Bản chất.** `Redis::funnel()` biểu diễn giới hạn concurrency trên Redis; nó khác `Cache::lock()` ở chỗ cho phép nhiều slot đồng thời thay vì một owner duy nhất. Callback không chạy nếu không lấy được slot.

**Khi dùng.** Dùng để bảo vệ dependency có giới hạn đồng thời, như số request provider hoặc số tác vụ nặng theo tenant. Chọn key ổn định, shared store và failure path rõ ràng; nếu cần quota theo thời gian, cấu hình rate limiter phù hợp thay vì chỉ giới hạn slot.

> [!NOTE]
> Khi kiểm tra, tại một thời điểm chỉ có tối đa hai callback giữ slot trong điều kiện lease còn hiệu lực; store outage/timeout phải có outcome rõ thay vì treo vô hạn. `limit(2)` không đảm bảo provider chỉ nhận hai request nếu lease hết hạn; downstream vẫn cần timeout và idempotency.

| API | Ý nghĩa |
| --- | --- |
| `Cache::lock($key, $seconds)` | Tạo lease lock có owner token |
| `$lock->get($callback)` | Acquire ngay; chạy callback nếu lấy được; tự release khi callback hoàn tất |
| `$lock->block($seconds, $callback)` | Chờ hữu hạn để acquire, rồi chạy callback |
| `$lock->owner()` / `Cache::restoreLock(...)` | Chuyển owner token giữa process khi cần acquire/release có chủ đích |
| `Redis::funnel($name)->limit($n)->then(...)` | Giới hạn số callback đồng thời trên Redis |
| `WithoutOverlapping($key)` | Middleware job serialize cùng resource key |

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
// Output: job có cùng provider-status key dùng chung lock middleware; key khác vẫn có thể chạy song song.
```

Chỉ thêm `dontRelease()` nếu bỏ job mới không làm mất một thay đổi cần xử lý; với cập nhật trạng thái, debounce/versioned latest-state job thường phù hợp hơn việc bỏ tùy tiện.

## Worker lifecycle, backlog và failure recovery

#### `queue:work --timeout --max-jobs --max-time`

```shell
php artisan queue:work redis --queue=critical,default \
    --timeout=55 --max-jobs=1000 --max-time=3600
# Output: worker xử lý queue theo thứ tự ưu tiên và tự recycle theo giới hạn đã đặt.
```

**Bản chất.** `queue:work` là process sống lâu; `--timeout` giới hạn thời gian một job, còn `--max-jobs`/`--max-time` giới hạn vòng đời worker. Recycle không hủy side effect đã chạy dở và process manager phải khởi động worker thay thế.

**Khi dùng.** Dùng `--timeout` nhỏ hơn `retry_after`/visibility timeout để tránh broker giao lại khi worker cũ còn bị treo. Dùng max-jobs/max-time như guardrail memory/state drift, không thay health check hoặc graceful shutdown.

> [!WARNING]
> Nếu `--timeout` lớn hơn visibility timeout, hai worker có thể cùng xử lý một job. Nếu `block_for=0`, Redis worker có thể chờ vô hạn và không nhận signal deploy; đặt termination grace period và kiểm tra worker replacement.

#### `queue:monitor`

```php
Schedule::command('queue:monitor redis:critical,redis:mail --max=100')
    ->everyMinute();
// Output: Laravel phát QueueBusy khi backlog vượt ngưỡng; scheduler chỉ tạo signal, không tự scale worker.
```

**Bản chất.** `queue:monitor` kiểm tra backlog theo connection/queue và phát `QueueBusy`; nó không đo trực tiếp job age, provider latency hay đảm bảo queue đã được drain.

**Khi dùng.** Dùng làm alert/metric để kích hoạt runbook scale hoặc điều tra worker. Kết hợp queue depth với oldest-job age, throughput và downstream saturation để tránh alert giả khi queue có burst ngắn.

> [!NOTE]
> Khi kiểm tra, scheduler tạo cảnh báo khi pending size vượt threshold trên đúng connection/queue; scheduler dừng hoặc sai queue phải tạo tín hiệu vận hành riêng. `QueueBusy` chỉ nên ghi metric/metadata không chứa payload hoặc PII, không phải bằng chứng job thất bại.

#### `queue:restart`

```shell
php artisan queue:restart
# Output: worker đang chạy thoát mềm sau job hiện tại; Supervisor/Kubernetes phải start process mới.
```

**Bản chất.** `queue:restart` phát tín hiệu restart thông qua cache; worker không bị kill giữa job mà thoát sau khi hoàn tất vòng hiện tại. Lệnh không tự đảm bảo process manager đã khởi động worker mới.

**Khi dùng.** Chạy sau deploy để worker nạp code/config mới, đồng thời kiểm tra rollout thay thế process. Với Horizon, dùng lifecycle command của Horizon theo topology thay vì trộn lẫn với `queue:work`.

> [!WARNING]
> Nếu cache store không dùng chung hoặc worker không có quyền đọc restart signal, lệnh có thể “thành công” nhưng process cũ vẫn chạy. Ghi nhận worker generation/version để xác minh rollout thực tế.

#### `queue:retry-batch`

```shell
php artisan queue:retry-batch 8f9d2c1a-...
# Output: chỉ các job failed thuộc batch được đưa lại vào queue; job đã thành công không chạy lại.
```

**Bản chất.** `queue:retry-batch` replay các job failed của một batch theo metadata đã lưu. Nó không reset toàn bộ batch, không hoàn tác side effect đã chạy và không biến partial failure thành transaction atomic.

**Khi dùng.** Dùng sau khi dependency outage đã được khắc phục và failed-job policy cho phép replay. Trước khi retry, kiểm tra failed reason, attempt count, delivery key và trạng thái domain để tránh gửi/ghi trùng.

> [!WARNING]
> Không retry mù một batch chứa payment, email hoặc webhook không idempotent. Lưu operator/audit context và giới hạn batch replay theo failure class, không chỉ theo UUID.

#### `queue:prune-batches`

```shell
php artisan queue:prune-batches --hours=48 --unfinished=72 --cancelled=72
# Output: batch metadata cũ được dọn theo từng retention window; job đang điều tra có thể mất context nếu prune quá sớm.
```

**Bản chất.** `queue:prune-batches` xóa metadata batch theo tuổi của batch đã hoàn tất, unfinished hoặc cancelled. Pruning chỉ dọn trạng thái điều phối, không xóa side effect domain và không thay backup/audit store.

**Khi dùng.** Đặt retention theo thời gian cần điều tra/replay và dung lượng bảng batch. Chạy định kỳ ngoài giờ peak, theo dõi số record bị dọn và giữ delivery/reconciliation record riêng nếu batch có side effect quan trọng.

> [!NOTE]
> Khi kiểm tra, chỉ metadata quá retention bị xóa; batch unfinished/cancelled không bị prune ngoài policy đã chọn. Sau prune, không dùng việc thiếu metadata để kết luận job chưa từng chạy; cần log/metric hoặc workflow state bền vững.

#### `queue:prune-failed`

```shell
php artisan queue:prune-failed --hours=720
# Output: failed-job records cũ hơn khoảng retention bị xóa; payload/exception dùng cho điều tra có thể không còn trong Laravel.
```

**Bản chất.** `queue:prune-failed` dọn failed-job storage theo tuổi record. Nó không retry, không xóa delivery record bên ngoài và không bảo đảm payload đã được redacted trước khi retention.

**Khi dùng.** Chọn retention dựa trên SLA xử lý incident, compliance và khả năng replay; export metadata an toàn trước prune nếu cần điều tra dài hơn. Không log raw secret/PII chỉ để giữ được context khi record bị xóa.

> [!WARNING]
> Đừng đặt retention ngắn hơn thời gian triage/reconciliation. Khi failed payload chứa credential hoặc PII, ưu tiên redaction/encryption và policy xóa rõ ràng thay vì giữ vô thời hạn.

Queue được đọc theo thứ tự ưu tiên trong `--queue=high,default`; queue `high` luôn có việc có thể làm queue sau bị đói. Tách worker pool theo queue/SLO, theo dõi cả độ sâu lẫn tuổi job lâu nhất, và đặt concurrency theo giới hạn downstream thay vì chỉ tăng worker.

Batch dùng database cần retention đủ cho điều tra/replay; khi dùng Horizon, thao tác clear queue bằng `horizon:clear` theo topology Horizon thay vì `queue:clear`.

Trên Laravel 13, `QueueBusy::$connectionName` thay cho `$connection`; `JobAttempted::$exception` chứa exception hoặc `null` thay cho cờ boolean `$exceptionOccurred`. Nếu listener/telemetry đọc các event này, cập nhật property khi nâng version.

Failed-job metadata và batch metadata phải có retention/PII policy riêng; replay sau crash có thể lặp side effect đã xảy ra trước ACK, vì vậy delivery record/idempotency phải tồn tại lâu hơn queue metadata khi nghiệp vụ yêu cầu.

### SQS payload overflow và FIFO group

SQS giới hạn kích thước message; Laravel có `overflow` cấu hình trên connection để cất payload lớn (mặc định từ 1 MB khi bật) trong cache rồi gửi pointer. Store phải dùng chung giữa producer và worker, giữ payload đủ lâu cho delay/retry và tách riêng nếu bật `flush_on_clear` vì thao tác clear có thể flush cả store. Theo dõi orphan payload khi job bị xóa/failed/clear; mặc định payload được dọn sau khi job xử lý thành công. Tốt hơn vẫn là giảm payload job, lưu file/object ở storage và truyền key tham chiếu.

#### `->onGroup($group)`

```php
SendInvoiceEmail::dispatch($invoiceId)
    ->onConnection('sqs-fifo')
    ->onGroup('customer:'.$customerId);
// Output: message cùng customer giữ thứ tự trong một FIFO group; group khác có thể chạy song song.
```

**Bản chất.** `onGroup()` gán message vào FIFO message group của SQS. Ordering được bảo vệ trong cùng group, còn throughput bị giới hạn nếu quá nhiều message dồn vào một group nóng.

**Khi dùng.** Chọn group theo aggregate thực sự cần thứ tự như customer hoặc order. Nếu các customer độc lập, dùng group khác nhau để giữ concurrency; nếu không cần ordering, queue thường sẽ đơn giản hơn FIFO.

> [!WARNING]
> FIFO ordering không tạo exactly-once cho side effect consumer. SQS deduplication chỉ giới hạn duplicate trong cửa sổ broker; handler vẫn phải idempotent và xử lý visibility timeout/retry.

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
// Output: các event cùng debounce identity được gộp; handler đọc state hiện tại thay vì tin mọi event trung gian.
```

`maxWait` chặn việc liên tục nhận event làm listener bị hoãn vô thời hạn. Debounce làm mất các lần xử lý trung gian theo chủ đích; không dùng cho ledger, audit, thanh toán hoặc mỗi-event side effect. Handler nên đọc trạng thái hiện tại và vẫn idempotent. Queue/cache topology phải hỗ trợ coordination giữa worker; kiểm tra phiên bản framework và semantics của debounce trước khi thêm `ShouldBeUnique` (hai cơ chế không ghép cùng một listener/job).

#### `queue:pause --all` và `queue:resume --all`

```shell
php artisan queue:pause --all
php artisan queue:resume --all
# Output: queue mới không được lấy tiếp trong thời gian pause; job đang chạy không bị hủy.
```

**Bản chất.** Pause/resume thay đổi trạng thái nhận job của queue; nó không drain producer, không rollback job in-flight và không tự khởi động lại worker. `--all` mở rộng phạm vi lên mọi connection/queue mà command hỗ trợ.

**Khi dùng.** Dùng trước schema change hoặc incident containment khi cần ngăn worker nhận thêm job. Ghi audit người thực hiện, queue/connection bị ảnh hưởng và kế hoạch resume; nếu cần drain, phải có runbook riêng.

> [!WARNING]
> Pause không phải “đóng băng an toàn”: producer vẫn có thể tiếp tục enqueue và queue age tăng. Test quyền ops, resume khi deploy thất bại và xử lý job đang chạy trước khi dùng trong production.

Laravel 13 hỗ trợ pause/resume mọi connection và queue bằng `--all`; sự kiện `QueuesPaused`/`QueuesResumed` có thể dùng cho metric/audit. Pause không hủy job đang chạy; trước deploy/schema change phải xác định producer, job in-flight và quy trình resume.

### Tạm lỗi kết nối Redis

#### `REDIS_COMMAND_RETRIES`

```dotenv
REDIS_COMMAND_RETRIES=2
# Output: client được phép retry trong giới hạn cấu hình; không biến command ghi thành exactly-once.
```

```php
$value = Redis::get('feature:'.$tenantId);
// Output: PhpRedis có thể retry lệnh an toàn theo số lần cấu hình khi connection tạm thời lỗi.
```

**Bản chất.** `REDIS_COMMAND_RETRIES` điều chỉnh retry cho nhóm Redis command mà client/framework xem là an toàn; reconnect không cho biết command ghi đã chạy hay chưa nếu response bị mất.

**Khi dùng.** Chỉ tăng retry khi tổng retry budget vẫn nằm trong request/job deadline và command có semantics idempotent. Theo dõi retry count để phân biệt dependency chậm với application error.

> [!WARNING]
> Không áp dụng máy móc cho `INCR`, `LPUSH` hoặc workflow nhiều bước: Redis có thể đã thực thi trước khi client mất response, retry sẽ nhân đôi side effect. Dùng idempotency key hoặc transaction/protocol phù hợp.

PhpRedis có thể reconnect và retry một nhóm command an toàn; tổng retry budget vẫn phải ngắn hơn request/job deadline. Reconnect không thay circuit breaker, failover handling hoặc idempotency của command ghi.

## Event sau commit

#### `afterCommit()`

```php
DB::transaction(function () use ($order): void {
    $order->markPaid();

    ProcessPaymentReceipt::dispatch($order->id)->afterCommit();
});

// Output: job chỉ được enqueue sau commit; rollback thì job không được enqueue.
```

**Bản chất.** Event có thể implement `ShouldDispatchAfterCommit`; queued listeners/jobs có cấu hình `after_commit` hoặc gọi `afterCommit()`. Nếu transaction rollback, event/job đợi commit có thể bị loại bỏ.

**Khi dùng.** Dùng khi job đọc dữ liệu vừa ghi trong transaction. Nếu cần không mất intent khi process chết sau commit, ghi outbox row trong cùng transaction thay vì chỉ dựa vào `afterCommit()`.

> [!NOTE]
> `afterCommit()` chỉ mở dispatch sau commit; process có thể chết trong khoảng DB đã commit nhưng broker chưa nhận. Nếu mất intent là không chấp nhận được, ghi outbox row cùng transaction và retry publisher.

Chọn theo yêu cầu:

- Observer/handler đồng bộ: side effect ngắn, nhất quán ngay và fail cùng transaction/use case.
- Queued event sau commit: giảm latency, chấp nhận eventual consistency.
- Transactional outbox: cần lưu bền intent trong cùng transaction và publisher retry; xem [workflow tin cậy](../../topics/10-reliable-workflows/README.md).

## API mở rộng trong phiên bản hiện hành

#### `Queue::route(Job::class, connection: ..., queue: ...)`

```php
Queue::route(GenerateInvoicePdf::class, connection: 'redis', queue: 'invoices');
GenerateInvoicePdf::dispatch($invoiceId);
// Output: dispatch của class này mặc định đi qua redis/invoices nếu không bị override.
```

**Bản chất.** `Queue::route()` đặt routing mặc định theo job class; dispatch call hoặc job chain vẫn có thể override connection/queue.

**Khi dùng.** Dùng để tập trung routing policy thay vì lặp `onQueue()` ở mọi caller. Đây là config boundary, không nhận routing name tùy ý từ request.

> [!NOTE]
> Khi kiểm tra, dispatch không override dùng route mặc định của class, còn `onConnection()`/`onQueue()` thắng route mặc định cho lần dispatch đó. Kiểm tra worker thực tế đang lắng nghe đúng connection/queue; routing đúng không chứng minh job đã xử lý.

#### `debounceId()`

```php
public function debounceId(): string
{
    return 'product:'.$this->productId;
}
// Output: mọi event của cùng product dùng chung debounce identity.
```

**Bản chất.** `debounceId()` xác định nhóm event/job được gộp; identity sai scope có thể gộp hai resource khác nhau hoặc không gộp được burst mong muốn.

**Khi dùng.** Dùng key domain ổn định như tenant/resource ID, không dùng timestamp/random ID. Handler vẫn phải đọc state hiện tại và idempotent.

> [!NOTE]
> `debounceId()` sai scope có thể gộp event của hai tenant hoặc tách một aggregate thành nhiều stream. Key phải ổn định theo tenant/resource; vì intermediate event bị bỏ, không dùng cho ledger, audit hoặc mỗi-command side effect.

#### `is()`

```php
$same = $job->podcast->is($podcast);
// Output: true khi hai model cùng type và cùng primary key; không so sánh toàn bộ attribute.
```

**Bản chất.** Eloquent `is()` so model identity theo table/connection/key semantics, không chứng minh actor được authorize hoặc row đang có attribute mới nhất.

**Khi dùng.** Dùng trong fake assertion hoặc kiểm tra model identity sau serialization. Query lại state và chạy policy riêng khi correctness phụ thuộc dữ liệu hiện tại.

> [!NOTE]
> `is()` chỉ trả lời “cùng identity Eloquent” theo type/table/connection/key; hai object có cùng ID nhưng attribute stale vẫn trả true. Dùng `refresh()`/query và policy riêng khi quyết định phụ thuộc state hoặc quyền hiện tại.

#### `Queue::assertPushed(...)`

```php
Queue::assertPushed(ProcessPodcast::class, [
    'podcast' => $podcast,
    'status' => 'pending',
]);
// Output: assertion pass khi job ProcessPodcast có property khớp contract.
```

**Bản chất.** Queue/Bus/Event/Notification fakes cũng nhận array properties để match dispatched object; scalar được so strict và Eloquent model bằng `is()`. Đây là so khớp payload dispatch trong test, không phải assertion worker đã chạy.

**Khi dùng.** Dùng để assert invariant payload như tenant ID, status hoặc routing property trước khi tách test worker/provider. Với job cần kiểm tra closure/model predicate, dùng assertion callback để tránh so khớp object snapshot quá rộng.

Worker command `queue:work --memory=60%` (Laravel 13) nhận tỷ lệ trên PHP `memory_limit`, tiện đặt recycle threshold theo container; nó không phải giới hạn cứng cách ly memory mỗi job. Queue assertion không chứng minh worker xử lý thành công hay provider effect xảy ra.

> [!NOTE]
> Fake chỉ kiểm tra dispatch/payload; thêm test serialization, queue worker và provider effect riêng. `--memory` là ngưỡng recycle worker, không phải sandbox memory cho từng job.

- `Queue::route(Job::class, connection: ..., queue: ...)`: định tuyến mặc định tập trung theo job class.
- Attributes queue (`#[Tries]`, `#[Backoff]`, `#[Timeout]`, `#[FailOnTimeout]`, `#[RetryFor]`, `#[UniqueFor]`, `#[DebounceFor]`) được giải thích ở card retry/debounce; khi trộn với method/property/worker config phải kiểm tra precedence.
- `queue:pause --all` / `queue:resume --all`: pause/resume queue trên mọi connection; không drain hoặc hủy job đang chạy.
- `#[DebounceFor]` trên queued listener: gộp burst event theo `debounceId()`; chỉ dùng khi bỏ qua trạng thái trung gian là đúng nghiệp vụ.
- PhpRedis retry lệnh an toàn và `REDIS_COMMAND_RETRIES`: không áp dụng retry tùy tiện với lệnh ghi có thể chạy rồi mất response.
- `Cache::touch`: kéo dài TTL mà không get/put lại item.
- Cache default prefix và serialized object policy đổi khi upgrade 13; xem [catalog API khác](../QUICK_REFERENCE.md).
- Custom queue driver cần triển khai các inspection methods mới trên Queue contract: `pendingSize`, `delayedSize`, `reservedSize`, `creationTimeOfOldestPendingJob`.

## Ví dụ trọng tâm

Luồng này minh họa cách kết hợp dispatch sau commit với retry và trạng thái workflow bền vững.

```php
$job = SyncOrder::dispatch($order->id)->afterCommit();
Cache::put("order:{$order->id}", $order->status, now()->addMinutes(5));
// Output: job không chạy trước commit; cache TTL không phải nguồn sự thật.
```

## So sánh API gần nghĩa

| Lựa chọn | Chọn khi | Đổi lại / rủi ro |
| --- | --- | --- |
| `Bus::chain()` | Các bước phải chạy tuần tự và bước sau phụ thuộc bước trước | Failure dừng chain nhưng không rollback side effect đã hoàn tất |
| `Bus::batch()` | Fan-out nhiều job, cần progress/partial failure/cancel | Batch metadata cần retention; callback vẫn có thể retry và cần idempotency |
| `Cache::remember()` | Tính value khi miss rồi lưu vào backing cache | Nhiều request miss đồng thời có thể cùng chạy callback |
| `Cache::flexible()` | Chấp nhận stale window để giảm latency và stampede | Refresh deferred không durable; không phù hợp permission/balance/stock |
| `Cache::memo()` | Tránh đọc backing store lặp lại trong một request/job | Không chia sẻ giữa execution scope và có thể giữ snapshot cũ trong scope |
| `Cache::lock()` | Một owner duy nhất cần critical section ngắn | Lease expiry không fencing; side effect vẫn cần idempotency/version |
| `WithoutOverlapping` | Serialize queued job theo resource key | Lock contention có thể release/tiêu attempt hoặc tạo backlog |
| `RateLimited` / `Redis::funnel()` | Giới hạn quota hoặc concurrency của dependency | Không thay timeout/circuit breaker và không bảo đảm downstream exactly-once |
| Queue / outbox | Delivery intent cần retry và worker orchestration | Eventual consistency, duplicate/redelivery và chi phí vận hành |

## Lưu ý khi sử dụng

> [!WARNING]
> Queue là delivery mechanism có retry/redelivery; cache là optimization có thể stale/mất. Invariant nghiệp vụ phải nằm ở DB, version/unique constraint hoặc protocol idempotency; không đặt correctness vào TTL hay queue count.

## Tham khảo

- [Queues](https://laravel.com/docs/13.x/queues) · [Events](https://laravel.com/docs/13.x/events) · [Cache](https://laravel.com/docs/13.x/cache) · [Rate Limiting](https://laravel.com/docs/13.x/rate-limiting)
- [Queue monitoring, worker timeout và batch pruning](https://laravel.com/docs/13.x/queues#monitoring-your-queues) · [SQS overflow và FIFO groups](https://laravel.com/docs/13.x/queues#sqs-overflow-storage)
- [Queued relationships, missing models và failed-job retention](https://laravel.com/docs/13.x/queues) · [Laravel 13 upgrade: queue event/contract changes](https://laravel.com/docs/13.x/upgrade#queue)
- [Cache stale-while-revalidate](https://laravel.com/docs/13.x/cache#stale-while-revalidate)
- Mã nguồn: `Illuminate\Queue\Worker`, `Illuminate\Bus\Dispatcher`, `Illuminate\Cache\Repository`, `Illuminate\Cache\Lock`.

- [Tài liệu Laravel 13 — queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
