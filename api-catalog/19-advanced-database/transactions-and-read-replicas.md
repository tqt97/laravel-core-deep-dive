# Transactions, read replicas và consistency

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Transaction chỉ bao phủ database connection mà nó mở trên đó. Queue, HTTP provider, file, replica và database khác cần contract durability/consistency riêng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Các guarantee cần tách](#cac-guarantee-can-tach)
- [Transaction và lock](#transaction-va-lock)
- [Deadlock retry](#deadlock-retry)
- [Read-after-write](#read-after-write)
- [Dispatch và outbox](#dispatch-va-outbox)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Guarantee chính | Không giải quyết |
| --- | --- | --- |
| `DB::transaction()` | Commit/rollback closure trên một connection | External side effect hoặc distributed atomicity |
| `DB::beginTransaction()` | Mở transaction thủ công | Tự rollback mọi nhánh lỗi |
| `commit()` | Kết thúc transaction và persist DB work | Queue/provider delivery sau commit |
| `rollBack()` | Hủy DB work chưa commit | Undo email/HTTP/file đã chạy |
| `DB::transactionLevel()` | Đọc transaction nesting hiện tại | Không chứng minh outer transaction sẽ commit |
| `DB::transaction(..., attempts: N)` | Retry transaction khi deadlock phù hợp | Idempotency cho side effect trong closure |
| `lockForUpdate()` | Pessimistic row lock trong transaction | Index/condition đúng và lock trên replica |
| `sharedLock()` | Shared/read lock trong transaction | Không ngăn mọi kiểu write hoặc thay thế invariant |
| `useWritePdo()` | Đọc writer để tránh lag tức thời | Replica synchronization toàn hệ thống |
| `afterCommit()` | Dispatch sau DB commit | Exactly-once queue delivery |
| Outbox | Durable intent cùng business state | Consumer xử lý exactly-once |

## Các guarantee cần tách

```text
DB atomicity -> visibility/read-after-write -> durable delivery -> external side effect
# Output: mỗi guarantee có owner và failure mode riêng; transaction không tự bao phủ các mũi tên phía sau.
```

Một `DB::transaction()` có thể bảo vệ order và ledger trên cùng connection, nhưng không bảo vệ email đã gửi hoặc payment provider đã charge. `useWritePdo()` giúp một query thấy writer, nhưng không biến read replica thành synchronous. `afterCommit()` tránh job đọc row chưa commit, nhưng queue vẫn at-least-once.

> [!WARNING]
> Không dùng một API để tuyên bố “flow đã atomic”. Hãy ghi rõ state owner, connection, commit point, retry point và compensation path.

## Transaction và lock

#### `DB::transaction()`

```php
$order = DB::transaction(function () use ($orderId): Order {
    $order = Order::query()->lockForUpdate()->findOrFail($orderId);

    abort_if($order->status !== 'pending', 409, 'Order is not payable');

    $order->update(['status' => 'paid']);
    PaymentLedger::create([
        'order_id' => $order->id,
        'amount_minor' => $order->total_minor,
    ]);

    return $order->fresh();
});

// Output: order và ledger cùng commit hoặc cùng rollback trên connection này.
```

**Bản chất.** Closure return value được trả ra ngoài; exception trong closure khiến transaction rollback. Atomicity chỉ áp dụng cho database work thuộc đúng connection và transaction boundary.

**Khi dùng.** Giữ transaction ngắn, lock sau khi có predicate/index rõ và không gọi network/email/file bên trong. Domain invariant phải được kiểm tra trong transaction, không chỉ ở controller trước đó.

> [!IMPORTANT]
> Khi kiểm tra, ép lỗi sau khi ghi ledger nhưng trước khi closure kết thúc phải để cả order và ledger không tồn tại ở transaction đó; email/provider bên ngoài DB không được giả định rollback.

#### `DB::beginTransaction()`

```php
DB::beginTransaction();

try {
    $invoice->update(['status' => 'issued']);
    InvoiceNumber::create(['invoice_id' => $invoice->id]);
    DB::commit();
} catch (Throwable $exception) {
    DB::rollBack();
    throw $exception;
}

// Output: caller tự sở hữu mọi nhánh commit/rollback; exception không bị nuốt.
```

**Bản chất.** Manual transaction cho phép điều khiển nhiều phase/savepoint nhưng làm ownership/error path rõ ràng hơn ở caller. Trên long-lived worker, transaction không được để sót qua job boundary.

**Khi dùng.** Chỉ dùng khi closure abstraction không đủ hoặc cần savepoint/phase rõ. Với flow thông thường, `DB::transaction()` dễ audit hơn và giảm nguy cơ connection bị giữ transaction mở.

> [!WARNING]
> Khi kiểm tra, mọi exception path phải gọi rollback đúng connection; kiểm tra long-lived worker sau lỗi không còn transaction mở hoặc lock giữ lại cho job kế tiếp.

#### `commit()`

```php
DB::beginTransaction();

try {
    $invoice->markIssued();
    DB::commit();
} catch (Throwable $exception) {
    DB::rollBack();
    throw $exception;
}

// Output: commit làm thay đổi DB visibility; after-commit dispatch chỉ được xem là hợp lệ sau điểm này.
```

**Bản chất.** `commit()` kết thúc transaction hiện tại và làm các thay đổi thuộc connection đó visible theo isolation/driver. Nó không phát queue message, gửi email hay hoàn tác side effect ngoài database.

**Khi dùng.** Chỉ gọi khi caller chắc chắn mọi invariant đã đạt và transaction depth/connection đúng. Với flow thông thường, ưu tiên `DB::transaction()` để framework sở hữu commit point và exception handling.

> [!IMPORTANT]
> Khi kiểm tra, lỗi xảy ra trước `commit()` phải không làm business state visible; sau `commit()` không được giả định có thể rollback bằng cách ném exception ở code phía sau.

#### `rollBack()`

```php
DB::beginTransaction();

try {
    $invoice->markIssued();
    throw new DomainException('Validation failed');
} catch (Throwable $exception) {
    DB::rollBack();
    throw $exception;
}

// Output: thay đổi DB chưa commit bị hủy; exception vẫn được chuyển lên caller để quyết định response/retry.
```

**Bản chất.** `rollBack()` hủy thay đổi chưa commit của transaction hiện tại trên connection. Nó không xóa email, HTTP call, file hoặc event đã phát trước đó.

**Khi dùng.** Dùng trong manual transaction khi caller thực sự sở hữu mọi exception path. Không nuốt exception sau rollback; nếu có nested transaction/savepoint, phải hiểu driver và transaction depth đang được framework quản lý ra sao.

> [!WARNING]
> Khi kiểm tra, inject lỗi sau external side effect nhưng trước `rollBack()`; DB phải trở về state cũ nhưng side effect vẫn tồn tại và phải được xử lý bằng outbox/compensation, không phải rollback giả.

#### `DB::transactionLevel()`

```php
DB::transaction(function (): void {
    $outerLevel = DB::transactionLevel();

    $innerLevel = DB::transaction(function (): int {
        return DB::transactionLevel();
    });

    logger()->debug('transaction nesting', [
        'outer' => $outerLevel,
        'inner' => $innerLevel,
    ]);
});

// Output: level phản ánh nesting trên connection hiện tại; inner closure không tạo distributed transaction mới.
```

**Bản chất.** `transactionLevel()` trả về độ sâu transaction mà connection hiện tại đang quản lý. Laravel có thể dùng savepoint hoặc transaction depth tùy driver/cấu hình; con số này không phải số connection, không phải commit sequence và không cho biết outermost transaction sẽ commit.

**Khi dùng.** Dùng để debug ownership, guard code chỉ được gọi ở outer boundary hoặc xác định vì sao `afterCommit()` chưa chạy. Không dùng level như business authorization hoặc như cách tự quyết định gọi `commit()` trong service lồng nhau.

> [!NOTE]
> Khi kiểm tra, assert level trước/sau nested closure và inject exception ở inner layer. Phải xác định rõ exception có rollback toàn outer transaction hay chỉ rollback savepoint trên driver mục tiêu; đừng suy luận từ SQLite sang production database.

#### `lockForUpdate()`

```php
$order = DB::transaction(function () use ($tenantId, $orderId): Order {
    return Order::query()
        ->where('tenant_id', $tenantId)
        ->whereKey($orderId)
        ->lockForUpdate()
        ->firstOrFail();
});

// Output: row phù hợp bị khóa cho tới commit/rollback, với điều kiện query đang ở transaction hỗ trợ lock.
```

**Bản chất.** `lockForUpdate()` là pessimistic lock; database quyết định lock granularity và wait/deadlock behavior. Gọi ngoài transaction có thể không tạo guarantee mong muốn.

**Khi dùng.** Dùng cho state transition/counter cần serialize cạnh tranh. Giữ predicate hẹp, có index, lock theo thứ tự ổn định và đặt lock timeout; không lock cả dataset để che thiếu invariant.

> [!NOTE]
> Khi kiểm tra, chạy hai transaction cạnh tranh cùng row và đo wait/deadlock. Nếu query không dùng index phù hợp, lock scope có thể rộng hơn row business dự kiến.

#### `sharedLock()`

```php
$balance = DB::transaction(function () use ($accountId): int {
    return Account::query()
        ->whereKey($accountId)
        ->sharedLock()
        ->value('balance_minor');
});

// Output: read chạy với shared lock trong transaction hiện tại; concurrent write có thể phải chờ tùy driver/isolation.
```

**Bản chất.** `sharedLock()` yêu cầu database áp dụng read/shared lock cho các row được chọn, khác `lockForUpdate()` ở chỗ mục tiêu chính là bảo vệ lần đọc khỏi thay đổi đồng thời trong transaction. Exact lock compatibility và thời điểm nhả lock phụ thuộc engine/isolation.

**Khi dùng.** Dùng khi cần đọc một snapshot/row không bị writer thay đổi trước khi transaction hoàn tất nhưng chưa muốn tuyên bố service sở hữu quyền update. Nếu code sẽ đọc rồi ghi cùng row, `lockForUpdate()` thường diễn đạt intent rõ hơn.

> [!WARNING]
> Khi kiểm tra, chạy reader và writer cạnh tranh trên database production-like; xác nhận shared lock có giữ tới commit và không biến thành full-table lock do thiếu index. Không coi `sharedLock()` là authorization, unique constraint hoặc guarantee chống mọi race.

## Deadlock retry

#### `DB::transaction()` với `attempts`

```php
$result = DB::transaction(function () use ($orderId): string {
    $order = Order::query()->lockForUpdate()->findOrFail($orderId);
    $order->update(['status' => 'paid']);

    return $order->status;
}, attempts: 3);

// Output: transaction có thể được chạy lại khi framework nhận diện deadlock; closure phải repeat-safe.
```

**Bản chất.** `attempts` dành cho transaction failure phù hợp như deadlock, không phải retry mọi exception hoặc retry business rejection.

**Khi dùng.** Mọi statement trong closure phải có thể chạy lại mà không gửi duplicate side effect. Cải thiện thứ tự lock, index và transaction duration trước khi tăng attempts; metric deadlock là tín hiệu query design có vấn đề.

> [!IMPORTANT]
> Không dispatch job, gửi email, charge provider hoặc gọi webhook bên trong closure retry nếu side effect chưa có idempotency.

> [!WARNING]
> Khi kiểm tra, inject deadlock ở attempt đầu và kiểm tra closure chạy lại không tạo duplicate row/side effect. Business exception hoặc validation failure không được bị retry như deadlock.

## Read-after-write

#### `useWritePdo()`

```php
$order->update(['status' => 'paid']);

$fresh = Order::query()
    ->useWritePdo()
    ->whereKey($order->id)
    ->firstOrFail();

// Output: critical read đi writer trong topology read/write; không phải replica đã được đồng bộ.
```

**Bản chất.** `useWritePdo()` ép query dùng writer connection thay vì read PDO. Nó xử lý một read-after-write point, không thay đổi transaction isolation hay replica lag toàn hệ thống.

**Khi dùng.** Dùng cho redirect detail, idempotency response hoặc read cần thấy commit vừa xảy ra. Với UX chấp nhận eventual consistency, pending state/sticky connection có thể ít tốn writer hơn.

> [!WARNING]
> Rải `useWritePdo()` khắp codebase chỉ để che stale read sẽ làm mất capacity writer mà không giải quyết thiết kế consistency.

> [!NOTE]
> Đo writer/replica route và lag trước khi chọn API. Nếu dữ liệu cần historical/eventual semantics, pending state hoặc version check rõ hơn việc ép mọi request về writer.

## Dispatch và outbox

#### `afterCommit()`

```php
DB::transaction(function () use ($order): void {
    $order->update(['status' => 'paid']);
    OrderPaid::dispatch($order->id)->afterCommit();
});

// Output: job chỉ được phát sau khi transaction commit thành công.
```

**Bản chất.** `afterCommit()` trì hoãn dispatch qua transaction boundary hiện tại. Nó ngăn worker đọc state chưa commit nhưng không đảm bảo queue publish exactly-once hoặc consumer side effect exactly-once.

**Khi dùng.** Dùng job có thể load model theo ID sau commit. Theo dõi dispatch failure và cân nhắc outbox khi mất job giữa commit và queue broker là unacceptable.

> [!WARNING]
> Khi kiểm tra, rollback transaction phải không phát job; commit thành công nhưng queue unavailable phải được monitoring/outbox phát hiện, vì `afterCommit()` không tạo durable queue handoff.

#### `Outbox record`

```php
DB::transaction(function () use ($order): void {
    $order->update(['status' => 'paid']);

    OutboxMessage::create([
        'type' => 'order.paid',
        'aggregate_id' => $order->id,
        'dedupe_key' => 'order:'.$order->id.':paid',
        'status' => 'pending',
    ]);
});

// Output: business state và delivery intent cùng durable trong một DB commit.
```

**Bản chất.** Outbox ghi intent trong cùng transaction với state owner; relay đọc `pending`, publish/retry và cập nhật trạng thái. Đây là durable handoff, không phải distributed transaction.

**Khi dùng.** Dùng khi mất event sau commit gây hậu quả lớn. Relay/consumer cần lease, retry, dead-letter, dedupe và reconciliation; cleanup outbox phải dựa trên retention/evidence, không xóa ngay sau một lần publish.

> [!IMPORTANT]
> Khi kiểm tra, cố ý làm broker publish fail sau DB commit; relay phải retry cùng `dedupe_key`, còn consumer chạy lại không được tạo thêm business side effect.

## Ví dụ trọng tâm

```php
$order = DB::transaction(function () use ($tenantId, $orderId): Order {
    $order = Order::query()
        ->where('tenant_id', $tenantId)
        ->whereKey($orderId)
        ->lockForUpdate()
        ->firstOrFail();

    abort_if($order->status !== 'pending', 409, 'Invalid state');
    $order->update(['status' => 'paid']);

    OutboxMessage::create([
        'type' => 'order.paid',
        'aggregate_id' => $order->id,
        'dedupe_key' => 'order:'.$order->id.':paid',
        'status' => 'pending',
    ]);

    return $order->fresh();
}, attempts: 3);

$visible = Order::query()
    ->useWritePdo()
    ->whereKey($order->id)
    ->firstOrFail();

// Output: DB invariant/lock, durable intent và read-after-write được xử lý ở các boundary riêng.
```

## So sánh API gần nghĩa

| API/contract | Guarantee chính | Khi không đủ |
| --- | --- | --- |
| `DB::transaction()` | Atomic trên một connection | External side effect/nhiều DB |
| Manual begin/commit/rollback | Control phase/savepoint | Dễ sót rollback/commit |
| `transactionLevel()` | Debug/guard transaction ownership | Không dự đoán được commit của outer scope |
| `lockForUpdate()` | Serialize cạnh tranh trên row | Không thay invariant/index |
| `sharedLock()` | Bảo vệ lần đọc trong transaction | Lock compatibility phụ thuộc driver/isolation |
| `attempts` | Retry deadlock phù hợp | Không retry side effect an toàn |
| `useWritePdo()` | Read writer sau mutation | Không sửa replica lag toàn hệ thống |
| `afterCommit()` | Dispatch sau commit | Không exactly-once queue |
| Outbox | Durable delivery intent | Consumer vẫn cần idempotency |

## Lưu ý khi sử dụng

> [!WARNING]
> Không đặt HTTP/email/file side effect trong transaction và không coi SQLite local là bằng chứng cho MySQL/PostgreSQL locking, isolation hoặc replica behavior.

> [!NOTE]
> Transaction test có thể tạo cảm giác atomic giả nếu test dùng cùng connection/SQLite trong memory khác production topology.

- Ghi rõ connection, isolation, lock order, commit point và retry point.
- Đo deadlock, lock wait, transaction duration, replica lag và outbox age.
- Đảm bảo unique constraint/invariant ở database, không chỉ check ở PHP.
- Không nuốt exception sau rollback; caller cần biết state transition thất bại.
- Test worker crash, queue publish failure, duplicate consumer và read-after-write trên topology thật.

## Tham khảo

- [Laravel Database Transactions](https://laravel.com/docs/13.x/database#database-transactions)
- [Laravel Query Builder](https://laravel.com/docs/13.x/queries)
- [Laravel Queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
