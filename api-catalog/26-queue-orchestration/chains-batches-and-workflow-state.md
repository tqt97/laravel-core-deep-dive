# Chains, batches và workflow state

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Chain/batch là queue orchestration primitive. Chúng không tự tạo distributed transaction, exactly-once side effect hay business workflow state machine hoàn chỉnh.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Hai execution model](#hai-execution-model)
- [Chain lifecycle](#chain-lifecycle)
- [Batch lifecycle](#batch-lifecycle)
- [Failure và persisted workflow state](#failure-va-persisted-workflow-state)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `Bus::chain()` | Chạy job tuần tự theo dependency | Job sau không chạy khi chain fail; side effect vẫn at-least-once |
| `PendingChain::catch()` | Xử lý chain failure | Callback phải idempotent và không assume transaction |
| `Bus::batch()` | Fan-out nhiều job và lưu batch metadata | Progress là job progress, không phải business commit |
| `allowFailures()` | Cho batch tiếp tục khi một job fail | Final state phải phân biệt partial success |
| `then()` / `catch()` / `finally()` | Batch callbacks theo lifecycle | Callback chạy async và có thể retry/duplicate |
| `Batch::cancel()` / `cancelled()` | Request/observe cancellation | Job đang chạy phải tự dừng an toàn |
| `Batch::add()` | Thêm job động vào batch | Chỉ thêm từ batch job phù hợp, quota phải được kiểm soát |
| `Batch::progress()` / `failedJobs` | Đọc tiến độ/failure | Không thay domain workflow state |
| `SkipIfBatchCancelled` | Bỏ qua job batch đã bị hủy | Không rollback side effect đã chạy |

## Hai execution model

| Model | Dependency | Failure semantics | Khi dùng |
| --- | --- | --- | --- |
| Chain | Tuần tự, job sau phụ thuộc job trước | Fail chặn phần còn lại | Pipeline import/prepare → finalize |
| Batch | Fan-out, job độc lập hoặc partial dependency | Có thể partial success/cancel | Xử lý nhiều item/reindex/export |

Queue delivery thường là at-least-once. Một job có thể retry sau timeout hoặc worker crash; callback có thể chạy sau state đã thay đổi. Vì vậy job/handler cần idempotency key, state transition có điều kiện và side effect external có dedupe/reconciliation.

> [!WARNING]
> `Bus::chain()` hoặc `Bus::batch()` không phải transaction bao trùm database, queue broker, email, HTTP provider và file storage.

## Chain lifecycle

#### `Bus::chain()`

```php
Bus::chain([
    new PrepareImport($importId),
    new StoreImportRows($importId),
    new FinalizeImport($importId),
])->dispatch();

// Output: job sau chỉ được dispatch khi job trước hoàn tất thành công theo chain semantics.
```

**Bản chất.** Chain lưu dependency giữa các job và dispatch tuần tự. Payload của từng job phải serialize được; chain failure chặn phần còn lại cho tới khi có recovery/replay policy.

**Khi dùng.** Dùng khi thứ tự là invariant: prepare trước process, process trước finalize. Mỗi job phải repeat-safe vì retry một job không đồng nghĩa toàn chain được rollback.

> [!WARNING]
> Khi kiểm tra, làm job giữa fail sau khi job trước đã commit; chain phải chặn job sau nhưng không được giả định side effect của job trước biến mất.

#### `PendingChain::catch()`

```php
Bus::chain([
    new ChargeOrder($orderId),
    new FulfillOrder($orderId),
])->catch(function (Throwable $exception) use ($orderId): void {
    OrderWorkflow::markFailed($orderId, $exception->getMessage());
})->dispatch();

// Output: failure callback nhận lỗi chain; callback phải chịu được retry/duplicate và không gửi alert lặp vô hạn.
```

**Bản chất.** `catch()` đăng ký failure callback cho chain. Nó không compensate side effect đã hoàn tất ở job trước và không chạy trong cùng transaction với job gây lỗi.

**Khi dùng.** Chỉ ghi workflow state/outbox hoặc schedule compensation idempotent. Redact exception trước khi lưu/log; phân biệt lỗi retryable với business rejection.

> [!IMPORTANT]
> Khi kiểm tra, callback chạy lại với cùng chain failure không được tạo duplicate notification/compensation; exception phải map thành retryable hay terminal state rõ ràng.

## Batch lifecycle

#### `Bus::batch()`

```php
$batch = Bus::batch([
    new RebuildProductSearch($productIds[0]),
    new RebuildProductSearch($productIds[1]),
])
    ->name('rebuild-products')
    ->dispatch();

// Output: batch record lưu total/pending/processed/failed state và các job có thể chạy song song.
```

**Bản chất.** Batch tạo persisted metadata và fan-out jobs. Order giữa các job không phải guarantee trừ khi application tự thiết kế dependency.

**Khi dùng.** Dùng cho independent items, reindex, export chunks hoặc fan-out work. Giới hạn batch size/concurrency theo DB/provider capacity; business completion cần state riêng nếu partial success quan trọng.

> [!WARNING]
> Khi kiểm tra, hai job trong cùng batch không được được coi là ordered; nếu domain cần thứ tự, phải dùng chain/dependency hoặc state transition riêng.

#### `allowFailures()`

```php
$batch = Bus::batch($jobs)
    ->name('send-statements')
    ->allowFailures()
    ->finally(fn (Batch $batch) => StatementRun::record($batch->id, $batch->failedJobs));

$batch->dispatch();
// Output: job lỗi không tự hủy các job còn lại; finalizer phải phân biệt partial success.
```

**Bản chất.** `allowFailures()` thay đổi batch failure policy: batch tiếp tục khi job fail. Nó không biến failed job thành successful và không tự retry business failure.

**Khi dùng.** Dùng khi mỗi item độc lập và cần xử lý phần còn lại. Ghi failed IDs/reason, retry có chọn lọc và quyết định domain state `completed`, `partial` hay `failed` rõ ràng.

> [!IMPORTANT]
> Khi kiểm tra, một item fail không được làm mất failed ID/reason; final state phải khác nhau giữa all-success, partial-success và all-failed, không chỉ dựa vào batch `finished()`.

#### `then()`

```php
Bus::batch($jobs)
    ->then(function (Batch $batch): void {
        ExportRun::markCompleted($batch->id);
    })
    ->dispatch();

// Output: callback chỉ chạy khi batch hoàn tất theo failure policy, không phải khi mọi business side effect đã verified.
```

**Bản chất.** `then()` là success callback của batch. “All jobs successful” chỉ là queue state; provider acceptance, file durability hoặc downstream settlement có thể còn chưa được verify.

**Khi dùng.** Dùng để chuyển workflow state hoặc dispatch bước verify, không gửi irreversible side effect mà không có idempotency. Callback phải ngắn và có thể chạy lại.

> [!WARNING]
> `then()` chỉ chứng minh queue bookkeeping đạt success policy. Provider settlement, file durability hoặc downstream index vẫn cần verification riêng trước khi mark business completed.

#### `catch()` và `finally()` của batch

```php
Bus::batch($jobs)
    ->catch(function (Batch $batch, Throwable $exception): void {
        ExportRun::recordFailure($batch->id, $exception->getMessage());
    })
    ->finally(function (Batch $batch): void {
        ExportRun::recordTerminalMetrics($batch->id, $batch->failedJobs);
    })
    ->dispatch();

// Output: catch xử lý failure path; finally chạy ở terminal lifecycle để ghi metrics/audit.
```

**Bản chất.** Callback được serialize/chạy qua queue lifecycle và có thể gặp retry. Không capture request, DB connection, authenticated user hoặc mutable service state từ lúc dispatch.

**Khi dùng.** Truyền batch ID, load state canonical trong callback và dùng unique/dedupe key cho notification/outbox. Không assume callback nằm trong transaction của các job.

> [!NOTE]
> Khi kiểm tra, `finally()` phải ghi terminal metrics một lần theo dedupe key dù `catch()` hoặc worker callback retry; không capture request/user/DB connection từ lúc dispatch.

## Failure và persisted workflow state

#### `Batch::cancel()`

```php
$batch = Bus::findBatch($batchId);

if ($batch && $batch->pendingJobs > 0) {
    $batch->cancel();
}
// Output: batch được đánh dấu cancelled; job đang chạy không tự rollback hoặc bị kill giữa side effect.
```

**Bản chất.** `cancel()` chuyển batch state sang cancelled để job chưa chạy có thể bị bỏ qua theo worker semantics. Job đã bắt đầu vẫn phải tự xử lý cancellation an toàn.

**Khi dùng.** Dùng khi user/admin hủy workflow hoặc circuit breaker dừng fan-out. Ghi actor/reason, cleanup partial output và giữ audit; không coi cancel là compensation.

> [!WARNING]
> Khi kiểm tra, cancel trước khi job bắt đầu phải skip work; cancel trong lúc side effect phải để handler kết thúc/reconcile, không giả định `cancel()` kill process hay rollback mutation.

#### `Batch::cancelled()`

```php
public function handle(): void
{
    if ($this->batch()?->cancelled()) {
        return;
    }

    $this->processChunkIdempotently();
}
// Output: job không bắt đầu work mới khi batch đã cancelled; side effect trước check vẫn cần reconcile.
```

**Bản chất.** `cancelled()` là read của persisted batch state tại thời điểm job kiểm tra. Có race giữa check và side effect, nên đây không phải lock/atomic cancellation.

**Khi dùng.** Check trước và trong loop dài, chunk work nhỏ, idempotent và có state transition. Nếu cancellation phải ngăn tuyệt đối mutation, cần domain lock/lease ngoài batch flag.

> [!IMPORTANT]
> Race tiêu chí kiểm chứng: cancellation xảy ra giữa `cancelled()` và commit phải được xử lý bằng domain state/lease; boolean check đơn lẻ không phải atomic cancellation guarantee.

#### `Batch::add()`

```php
public function handle(): void
{
    $batch = $this->batch();

    if ($batch && ! $batch->cancelled()) {
        $batch->add(
            collect($this->nextPageIds())->map(
                fn (int $id) => new RebuildProductSearch($id)
            )->all()
        );
    }
}
// Output: batch mở rộng động theo discovered work; cần cap tổng job và chống enqueue trùng.
```

**Bản chất.** `add()` bổ sung job vào batch đang chạy, phù hợp discover/paginate work. Nó làm progress denominator thay đổi và tăng rủi ro runaway fan-out.

**Khi dùng.** Chỉ add từ batch job phù hợp, kiểm tra cancellation, giới hạn page/total/tenant và dedupe ID. Persist discovery cursor để retry không add cùng job vô hạn.

> [!WARNING]
> Khi kiểm tra, retry discovery từ cùng cursor không được enqueue trùng; tổng job phải bị giới hạn và khi quota đạt phải chuyển workflow sang terminal/error state rõ.

#### `Batch::progress()` và `failedJobs`

```php
$batch = Bus::findBatch($batchId);

return [
    'progress' => $batch?->progress(),
    'failed_jobs' => $batch?->failedJobs,
    'pending_jobs' => $batch?->pendingJobs,
];
// Output: UI/ops thấy queue progress; chưa thể suy ra số record business đã commit.
```

**Bản chất.** Batch metrics phản ánh job bookkeeping. Một job có thể process nhiều record, partial fail hoặc external side effect chưa settled.

**Khi dùng.** Expose qua admin/ops với authorization, thêm domain counters/checkpoints và tránh polling không giới hạn. `failedJobs` là signal điều tra, không phải error message public.

> [!NOTE]
> Khi kiểm tra, progress UI phải phân biệt job processed với record committed/verified; một job xử lý 1.000 record không được hiển thị như 1.000 business item nếu chưa có domain counter.

#### `SkipIfBatchCancelled`

```php
public function middleware(): array
{
    return [new SkipIfBatchCancelled];
}
// Output: job được bỏ qua khi batch đã cancelled theo middleware semantics.
```

**Bản chất.** Middleware giúp skip job batch cancelled trước khi handler chạy. Nó không undo side effect của job đã chạy và không thay domain cleanup.

**Khi dùng.** Dùng cho job thuần batch work có thể bỏ qua an toàn. Với job cần mark cancellation, release lease hoặc cleanup, xử lý explicit trong handler/workflow service.

> [!WARNING]
> Skip chỉ ngăn handler chạy theo middleware semantics; nó không phát compensation, không release external lease và không xóa output đã tạo bởi attempt trước.

## Ví dụ trọng tâm

```php
$batch = Bus::batch([])
    ->name('rebuild-tenant-search')
    ->allowFailures()
    ->catch(fn (Batch $batch, Throwable $e) =>
        SearchRun::markFailed($batch->id, $e->getMessage())
    )
    ->finally(fn (Batch $batch) =>
        SearchRun::recordMetrics($batch->id, $batch->failedJobs)
    )
    ->dispatch();

$batch->add(
    Product::query()
        ->where('tenant_id', $tenantId)
        ->orderBy('id')
        ->pluck('id')
        ->map(fn (int $id) => new RebuildProductSearch($id))
        ->all()
);

// Output: batch state persisted, partial failure được ghi rõ và job rebuild cần idempotency/retry policy riêng.
```

Trong production, domain workflow nên có record riêng (`pending`, `running`, `partial`, `completed`, `failed`, `cancelled`) cùng correlation ID. Batch metadata là queue orchestration evidence, không nên là source duy nhất cho business state hoặc audit.

## So sánh API gần nghĩa

| API/strategy | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| `Bus::chain()` | Dependency tuần tự | Không rollback job trước khi job sau fail |
| `Bus::batch()` | Fan-out và progress | Không đảm bảo ordering giữa jobs |
| `allowFailures()` | Partial success chấp nhận được | Cần failed-item/retry policy |
| `then()` | Batch success callback | Queue success không phải business settlement |
| `catch()` | Failure callback | Không tự compensation |
| `cancel()`/`cancelled()` | Stop work chưa chạy | Có race với job đang chạy |
| `add()` | Discover job động | Cần cap/dedupe/checkpoint |
| Workflow state table | Domain lifecycle | Nên là source of truth ngoài batch metadata |

## Lưu ý khi sử dụng

> [!WARNING]
> Chain tuần tự, batch fan-out và workflow state là ba khái niệm khác nhau. Không dùng batch progress thay cho business completion hoặc dùng cancel thay cho rollback.

> [!NOTE]
> Test worker crash, retry duplicate, callback retry, cancellation race, dynamic add failure, queue visibility timeout và partial external side effect.

- Job payload dùng ID/scalar/versioned fields; tránh serialize raw model/closure/request.
- Mọi side effect cần idempotency key hoặc state transition có điều kiện.
- Callback load state canonical theo batch/workflow ID và redact exception trước audit/log.
- Giới hạn batch size, dynamic fan-out, concurrency và downstream rate để tránh self-inflicted overload.
- Định nghĩa replay/dead-letter/reconciliation trước khi cho phép operator retry batch.

## Tham khảo

- [Tài liệu Laravel 13 — Job Chaining](https://laravel.com/docs/13.x/queues#job-chaining)
- [Tài liệu Laravel 13 — Job Batching](https://laravel.com/docs/13.x/queues#job-batching)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
