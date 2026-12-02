# Model events, observers và dispatch

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Model event là Eloquent lifecycle hook; domain event là business fact; job là work execution. Ba lớp này khác nhau về ownership, timing, retry và durability.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn đúng boundary](#chon-dung-boundary)
- [Model lifecycle events](#model-lifecycle-events)
- [Observer và quiet mode](#observer-va-quiet-mode)
- [After commit và domain dispatch](#after-commit-va-domain-dispatch)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Vai trò | Boundary cần kiểm soát |
|---|---|---|
| `creating` | Sửa/validate model trước INSERT | Chưa có primary key và transaction chưa commit |
| `created` | Phản ứng sau INSERT thành công | Không chứng minh transaction nghiệp vụ đã commit |
| `updating` | Kiểm tra/sửa model trước UPDATE | `isDirty()` là state chưa persist |
| `updated` | Phản ứng sau UPDATE thành công | Không chạy cho mọi bulk update path |
| `saving` / `saved` | Hook bao phủ cả create và update | Không đồng nghĩa transaction đã commit |
| `deleting` / `deleted` | Hook trước/sau delete hoặc soft delete | Bulk delete và force/soft semantics phải tách |
| `restoring` / `restored` | Hook cho khôi phục SoftDeletes | Chỉ có ý nghĩa với model dùng SoftDeletes |
| `retrieved` / `replicating` | Hook khi hydrate hoặc clone model | Không phải persistence event và không nên tạo side effect |
| `trashed` / `forceDeleting` / `forceDeleted` | Phân biệt soft-delete và hard-delete lifecycle | Chỉ có ý nghĩa với SoftDeletes và path delete tương ứng |
| `Model::observe()` | Đăng ký observer cho lifecycle | Registration phải deterministic, không tạo auth decision |
| `saveQuietly()` | Lưu model không phát model events | Có thể bỏ audit/search/cache side effect |
| `withoutEvents()` | Tắt events trong callback scope | Scope rộng, dễ làm mất invariant/cleanup |
| `ShouldHandleEventsAfterCommit` | Listener chỉ chạy sau DB commit | Vẫn at-least-once, cần idempotency/retry |
| `event()` / domain event | Publish business fact | Sync/queue/durability phụ thuộc listener/dispatch path |
| `dispatchAfterResponse()` | Chạy việc nhẹ sau response | Không durable nếu process chết trước khi chạy |

## Chọn đúng boundary

```text
model state change -> model event/observer -> domain fact -> after-commit/outbox
                   -> queued job/listener -> external side effect/reconciliation
# Output: model lifecycle giữ invariant cục bộ; durable integration side effect đi qua after-commit/outbox và consumer retry.
```

Model event phù hợp invariant cục bộ của Eloquent aggregate. Observer phù hợp gom hook theo model nhưng không nên trở thành nơi ẩn workflow nghiệp vụ. Domain event mô tả fact đã xảy ra; job/listener xử lý work có retry. Outbox hoặc after-commit cần thiết khi event không được phát trước khi database commit.

> [!WARNING]
> `created`/`updated` chạy sau SQL statement, không đồng nghĩa dữ liệu đã commit. Nếu listener gọi provider trước transaction commit, downstream có thể thấy side effect dù DB rollback.

## Model lifecycle events

#### `creating`

```php
protected static function booted(): void
{
    static::creating(function (Invoice $invoice): void {
        $invoice->number ??= InvoiceNumber::nextForTenant($invoice->tenant_id);
    });
}

$invoice = Invoice::create(['tenant_id' => $tenantId]);
// Output: number được gán trước INSERT; lỗi trong hook chặn create và không tạo row.
```

**Bản chất.** `creating` chạy trước INSERT khi model còn dirty và có thể chưa có primary key. Hook có thể chuẩn hóa attribute hoặc chặn persistence bằng exception.

**Khi dùng.** Dùng cho invariant cục bộ, default cần dựa model state hoặc chuẩn hóa field. Nếu tạo số cần uniqueness dưới cạnh tranh, vẫn phải có database unique constraint và retry collision; event không thay constraint.

> [!WARNING]
> Khi kiểm tra, hai request tạo cùng candidate phải vẫn bị database unique constraint xử lý; `creating` không được xem là lock hoặc guarantee chống race.

#### `created`

```php
static::created(function (Invoice $invoice): void {
    AuditLog::record('invoice.created', [
        'invoice_id' => $invoice->getKey(),
    ]);
});

// Output: hook thấy primary key sau INSERT; audit call vẫn nằm trong transaction hiện tại nếu có.
```

**Bản chất.** `created` chạy sau INSERT thành công và model có identity. Nếu outer transaction rollback sau đó, hook đã chạy nhưng row/audit DB có thể không còn.

**Khi dùng.** Dùng cho phản ứng DB-local có thể rollback cùng transaction. Với email, webhook, search sync hoặc provider call, ghi outbox/dispatch after commit thay vì gọi trực tiếp.

> [!IMPORTANT]
> Khi kiểm tra, tạo model trong transaction rồi rollback; hook có thể đã chạy nhưng row không còn. External side effect không được coi `created` là bằng chứng commit.

#### `updating`

```php
static::updating(function (Order $order): void {
    if ($order->isDirty('status') && $order->status === 'paid') {
        $order->paid_at ??= now();
    }
});

$order->update(['status' => 'paid']);
// Output: isDirty() kiểm tra thay đổi trước khi UPDATE; paid_at được thêm vào cùng statement persistence.
```

**Bản chất.** `updating` chạy trước UPDATE và có thể thay đổi model attributes. `isDirty()` phản ánh state trong memory so với original snapshot, không phải database row sau commit.

**Khi dùng.** Dùng để enforce invariant nhỏ trong model lifecycle. Với state transition quan trọng, kết hợp transaction/lock/Policy/database constraint; không dựa event để bảo vệ bulk update hoặc concurrent writer.

> [!WARNING]
> `isDirty()` chỉ là snapshot trong memory của model hiện tại. Hai writer đồng thời có thể cùng thấy state cũ; invariant cạnh tranh cần lock/constraint/domain transition.

#### `updated`

```php
static::updated(function (Order $order): void {
    if ($order->wasChanged('status')) {
        OrderStatusChanged::dispatch($order->getKey(), $order->status);
    }
});

// Output: wasChanged() đọc diff sau UPDATE; dispatch vẫn cần after-commit/idempotency nếu đang trong transaction.
```

**Bản chất.** `updated` chạy sau UPDATE thành công; `wasChanged()` phản ánh attributes đã được persist trong statement. Nó không chạy cho `Order::where(...)->update(...)` theo per-model lifecycle vì model không được hydrate.

**Khi dùng.** Dùng cho invalidation hoặc phát intent có kiểm soát. Bulk path phải tự phát event/invalidation hoặc dùng domain service; đừng giả định observer bao phủ mọi write path.

> [!NOTE]
> Khi kiểm tra, test cả `$model->update()` và `Model::where(...)->update(...)`; chỉ path hydrate model mới có lifecycle event per record, bulk path phải có contract riêng.

#### `saving` và `saved`

```php
static::saving(function (Invoice $invoice): void {
    $invoice->normalized_customer = Str::lower(trim($invoice->customer_name));
});

static::saved(function (Invoice $invoice): void {
    AuditLog::record('invoice.persisted', ['invoice_id' => $invoice->getKey()]);
});
// Output: saving chạy trước cả INSERT/UPDATE; saved chạy sau statement persistence cho cả hai path.
```

**Bản chất.** `saving`/`saved` bao phủ cả create và update, trong khi `creating`/`updating` chỉ nhắm một loại write. `saving` có thể chặn persistence bằng exception; `saved` chỉ chứng minh statement đã thành công, không chứng minh outer transaction đã commit.

**Khi dùng.** Dùng cho normalization hoặc instrumentation chung cho cả insert/update. Nếu logic chỉ áp dụng create/update hoặc cần biết field nào đổi, chọn event hẹp hơn; không gọi external provider trong `saved` trước commit.

> [!WARNING]
> Khi kiểm tra, test cả create và update, exception ở `saving`, rollback sau `saved` và bulk update. Bulk query không hydrate từng model nên không được coi là đã chạy `saving`/`saved`.

#### `deleting` và `deleted`

```php
static::deleting(function (User $user): void {
    if ($user->isForceDeleting()) {
        AuditLog::record('user.hard_delete_requested', ['user_id' => $user->getKey()]);
    }
});

static::deleted(function (User $user): void {
    SearchIndexIntent::record('user.deleted', $user->getKey());
});
// Output: hook phân biệt được delete lifecycle; soft/hard delete cần được xử lý theo policy riêng.
```

**Bản chất.** `deleting` chạy trước thao tác delete và có thể chặn; `deleted` chạy sau thao tác model delete. Với `SoftDeletes`, delete thường là update `deleted_at`, không phải xóa vật lý; `isForceDeleting()` cho biết path hard delete.

**Khi dùng.** Dùng cho cleanup/invalidation gắn với lifecycle của từng model. Với dữ liệu bắt buộc audit hoặc external cleanup, ghi intent/outbox sau commit; bulk `delete()` và raw SQL cần path riêng.

> [!IMPORTANT]
> Khi kiểm tra, tách soft delete, force delete, rollback và bulk delete; không giả định mọi path đều tạo cùng event hoặc đã xóa dữ liệu vật lý. External cleanup phải retry/idempotent.

#### `retrieved` và `replicating`

```php
static::retrieved(function (Invoice $invoice): void {
    Metrics::increment('invoice.retrieved');
});

static::replicating(function (Invoice $invoice): void {
    $invoice->setAttribute('number', null);
});

$copy = $invoice->replicate();
// Output: retrieved chạy khi model được hydrate; replicating chạy trước clone và chưa INSERT bản copy.
```

**Bản chất.** `retrieved` chạy khi Eloquent hydrate model từ query; `replicating` chạy trước `replicate()` tạo bản sao chưa persist. Cả hai không chứng minh model đã được lưu và không nên phát external side effect cho mỗi lần đọc/clone.

**Khi dùng.** Dùng `retrieved` cho instrumentation nhẹ, read metrics hoặc metadata nằm ngoài model state; tuyệt đối không set attribute persisted trong hook đọc. Dùng `replicating` cho chuẩn hóa field không được copy sang bản mới. Tránh query thêm trong `retrieved` vì list lớn sẽ tạo N+1.

> [!WARNING]
> Khi kiểm tra, query builder hydrate model mới phát `retrieved`, còn `toBase()`/raw query không có model event; `replicate()` chưa tạo row cho tới khi caller gọi `save()`. Không dùng hai hook này làm audit “đã ghi”.

#### `trashed`, `forceDeleting` và `forceDeleted`

```php
static::trashed(function (User $user): void {
    SearchIndexIntent::record('user.trashed', $user->getKey());
});

static::forceDeleting(function (User $user): void {
    AuditLog::record('user.hard_delete_started', ['user_id' => $user->getKey()]);
});

static::forceDeleted(function (User $user): void {
    AuditLog::record('user.hard_deleted', ['user_id' => $user->getKey()]);
});
// Output: soft-delete phát trashed; hard-delete đi qua forceDeleting/forceDeleted.
```

**Bản chất.** `trashed` đánh dấu SoftDeletes đã chuyển record sang trạng thái deleted; `forceDeleting`/`forceDeleted` bao quanh thao tác xóa vật lý. Đây là lifecycle signal, không tự bảo đảm transaction commit hoặc external cleanup đã hoàn tất.

**Khi dùng.** Dùng để phân biệt policy retention, projection và audit giữa soft-delete/hard-delete. Ghi intent/outbox cho integration sau commit; không xóa object storage hay gọi provider trực tiếp trong hook trước commit.

> [!IMPORTANT]
> Khi kiểm tra, soft-delete không được bị ghi nhận như hard-delete và ngược lại; test rollback, bulk delete, `forceDelete()` và retry cleanup. Event không thay thế authorization hoặc retention policy.

#### `restoring` và `restored`

```php
static::restoring(function (Post $post): void {
    if (! $post->restored_by) {
        throw new DomainException('restore actor is required');
    }
});

static::restored(function (Post $post): void {
    SearchIndexIntent::record('post.restored', $post->getKey());
});

$post->restored_by = $actorId; // set after authorization, before restore()
$post->restore();
// Output: deleted_at được khôi phục về null; restoring chạy trước và restored sau persistence.
```

**Bản chất.** `restoring`/`restored` là lifecycle riêng của model dùng `SoftDeletes`; chúng bao quanh việc đưa record trở lại trạng thái active. `restored` không tự authorize người khôi phục và không đảm bảo search/index đã cập nhật.

**Khi dùng.** Dùng để kiểm tra policy, cập nhật projection hoặc ghi intent khi restore từng model. Authorization phải chạy trước `restore()`; nếu restore hàng loạt, xác định rõ query path có hydrate model hay cần phát intent riêng.

> [!WARNING]
> Khi kiểm tra, user không có quyền không được restore; rollback không được để projection ngoài DB tưởng record đã active. Test single restore, bulk restore và model không dùng `SoftDeletes` với error contract rõ.

## Observer và quiet mode

#### `Model::observe()`

```php
final class UserObserver
{
    public function created(User $user): void
    {
        SearchIndexIntent::record('user.created', $user->getKey());
    }
}

User::observe(UserObserver::class);
// Output: observer được đăng ký cho User lifecycle trong application process hiện tại.
```

**Bản chất.** `observe()` map các method tên lifecycle vào model events. Registration nên nằm ở provider boot deterministic; gọi lặp trong request/test có thể đăng ký side effect lặp.

**Khi dùng.** Dùng để tách hook khỏi model lớn và test observer riêng. Observer không phải authorization layer; không tự biết caller có quyền tạo/sửa model và không nên resolve request-specific mutable state từ singleton.

> [!WARNING]
> Khi kiểm tra, boot application/test nhiều lần không được nhân đôi listener. Nếu một create tạo hai audit/index event, registration đang không deterministic hoặc bị gọi lặp.

#### `saveQuietly()`

```php
$user->forceFill(['last_seen_at' => now()])->saveQuietly();
// Output: UPDATE chạy nhưng model events/observer không được phát cho lần save này.
```

**Bản chất.** `saveQuietly()` chỉ tắt model event dispatch cho operation save hiện tại. Nó không tắt database trigger, không rollback external side effect và không tự tạo audit thay thế.

**Khi dùng.** Dùng trong maintenance/internal metadata khi đã có audit hoặc invalidation path khác. Không dùng trong request thường để né observer vì có thể làm stale search/cache hoặc mất compliance record.

> [!IMPORTANT]
> Khi kiểm tra, quiet save phải có replacement audit/invalidation assertion; nếu DB đổi nhưng projection/cache không đổi, đây là mất side effect có chủ đích chứ không phải tối ưu vô hại.

#### `withoutEvents()`

```php
User::withoutEvents(function (): void {
    User::query()
        ->where('tenant_id', $tenantId)
        ->update(['legacy_flag' => false]);
});

// Output: events bị tắt trong scope callback; mọi listener phụ thuộc model event cũng bị bỏ qua.
```

**Bản chất.** `withoutEvents()` có scope rộng hơn `saveQuietly()`, bao phủ model operations trong callback. Đây là opt-out lifecycle, không phải optimization vô hại.

**Khi dùng.** Chỉ dùng khi inventory được observer/listener và replacement path đã xử lý audit/index/cache. Scope callback phải ngắn; không để service/user input quyết định bật quiet mode.

> [!IMPORTANT]
> Quiet mode có thể làm mất invariant vận hành dù SQL vẫn thành công. Luôn ghi lý do và hậu quả trong maintenance code.

> [!WARNING]
> Scope test phải chứng minh event bị tắt chỉ trong callback; operation sau callback phải dispatch bình thường, nếu không event suppression đã rò ra ngoài scope.

## After commit và domain dispatch

#### `ShouldHandleEventsAfterCommit`

```php
final class SendInvoiceCreatedMail implements ShouldQueue, ShouldHandleEventsAfterCommit
{
    public function __construct(public int $invoiceId) {}

    public function handle(): void
    {
        Mail::to(Invoice::findOrFail($this->invoiceId)->customer)
            ->queue(new InvoiceCreatedMail($this->invoiceId));
    }
}

// Output: queued listener chỉ được xử lý sau transaction commit; retry vẫn có thể lặp mail nếu không dedupe.
```

**Bản chất.** Interface yêu cầu queued event listener chờ transaction commit trước khi được xử lý. Nếu transaction rollback, listener không được dispatch theo after-commit semantics.

**Khi dùng.** Dùng khi listener đọc row cần transaction commit. Listener vẫn cần idempotency, retry policy, unique notification/dedupe và failure handling; after-commit không phải exactly-once.

> [!WARNING]
> Khi kiểm tra, rollback không để listener xử lý row như đã committed; queue retry sau worker crash phải không gửi duplicate mail ngoài dedupe contract.

#### `event()` với domain event

```php
event(new OrderPaid(
    orderId: $order->getKey(),
    occurredAt: now(),
));
// Output: event được publish tới listener; sync hay queue phụ thuộc listener contract.
```

**Bản chất.** `event()` publish một object event tới listeners đã đăng ký. Domain event nên là business fact nhỏ, serializable và versionable, không phụ thuộc trực tiếp vào Eloquent callback.

**Khi dùng.** Phát sau khi domain state transition hợp lệ; nếu đang trong transaction và event phải durable sau commit, dùng dispatch after commit hoặc outbox. Không đưa raw model/request vào payload.

> [!NOTE]
> Khi kiểm tra, event payload phải deserialize được ở worker/replay path và có version; listener sync/queued phải được phân biệt trong test vì delivery/durability khác nhau.

#### `dispatchAfterResponse()`

```php
dispatchAfterResponse(new RebuildSmallCache($user->getKey()));
// Output: callback/job bắt đầu sau khi response gửi; process chết trước đó có thể làm work bị mất.
```

**Bản chất.** API trì hoãn work trong process hiện tại sau response. Nó giảm user-visible latency nhưng không có durability như queue broker và không phù hợp work critical.

**Khi dùng.** Chỉ dùng cho cache warm nhỏ, logging phụ hoặc cleanup có thể bỏ qua/chạy lại. Email, payment, search indexing, webhook và audit quan trọng cần queue/outbox durable.

> [!WARNING]
> Khi kiểm tra, kill process sau response nhưng trước callback; work có thể mất và phải được xem là expected limitation, vì vậy không dùng API này cho side effect critical.

## Ví dụ trọng tâm

```php
DB::transaction(function () use ($orderId): void {
    $order = Order::query()->lockForUpdate()->findOrFail($orderId);
    abort_if($order->status !== 'pending', 409);

    $order->update(['status' => 'paid']);

    OutboxMessage::create([
        'type' => 'order.paid',
        'aggregate_id' => $order->id,
        'dedupe_key' => 'order:'.$order->id.':paid',
        'status' => 'pending',
    ]);
});

// Output: model event/invariant chạy trong DB boundary; integration event được relay sau commit.
```

## So sánh API gần nghĩa

| Cơ chế | Boundary | Delivery/side-effect guarantee |
|---|---|---|
| `creating`/`updating` | Trước SQL model write | Có thể chặn/sửa persistence |
| `created`/`updated` | Sau statement | Chưa chắc transaction commit |
| Observer | Gom model lifecycle hook | Chỉ chạy ở model-event path |
| `saveQuietly()` | Một save không events | Dễ bỏ audit/cache/search |
| `withoutEvents()` | Scope nhiều operations | Blast radius lớn hơn quiet save |
| Domain `event()` | Business fact | Sync/queue tùy listener |
| After-commit listener | Đọc state sau commit | Vẫn at-least-once |
| `dispatchAfterResponse()` | Work phụ sau response | Có thể mất khi process chết |
| Outbox | Durable integration intent | Consumer vẫn cần idempotency |

## Lưu ý khi sử dụng

> [!WARNING]
> Bulk `update/delete`, raw SQL và một số package path có thể không hydrate model nên không phát đầy đủ model events. Inventory mọi write path trước khi dựa vào observer.

> [!NOTE]
> Test rollback, nested transaction, bulk write, quiet mode, worker retry, duplicate listener và external provider failure; một test `Model::create()` không đủ chứng minh lifecycle toàn hệ thống.

- Không gọi external provider trực tiếp trong model event trước commit.
- Không đặt authorization/business workflow lớn trong observer.
- Payload event/job chỉ chứa ID/scalar/version; load canonical state khi handle.
- Ghi correlation ID và dedupe key; redact exception/payload trước log.
- Khi observer thay đổi data, bảo đảm recursion/re-entrancy không tạo loop vô hạn.

## Tham khảo

- [Laravel Eloquent Events](https://laravel.com/docs/13.x/eloquent#events)
- [Laravel Events](https://laravel.com/docs/13.x/events)
- [Laravel Queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
