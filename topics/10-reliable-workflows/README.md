# Quy trình tin cậy: outbox, idempotency và xử lý bất đồng bộ

> Laravel 13.44.1 · PHP 8.3+ · Đối chiếu queue/database docs 13.x ngày 29-11-2026 · Mô hình và mã giả chưa chạy cùng broker/DB thật.

> **Phạm vi bài học:** nguồn sự thật, delivery guarantees, idempotency, outbox/inbox, ordering và recovery qua nhiều hệ thống. Tra queue/transaction APIs trong [API Catalog · Eloquent](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md) và [Queue](../../api-catalog/03-queues-events/queues-and-cache.md); xem [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Bài toán hai hệ thống

Một use case thường phải ghi database rồi gửi queue, email, webhook hoặc gọi cổng thanh toán. Database transaction chỉ điều khiển connection của chính database; nó không thể commit atomic cùng broker hay HTTP provider.

```mermaid
sequenceDiagram
    participant API as Laravel use case
    participant DB as Database
    participant O as Outbox publisher
    participant Q as Queue/broker
    participant C as Consumer/worker
    participant X as External service
    API->>DB: BEGIN; cập nhật order + outbox event
    DB-->>API: COMMIT
    O->>DB: đọc và claim event chưa gửi
    O->>Q: publish event (có thể timeout)
    Q-->>C: giao event ít nhất một lần
    C->>DB: BEGIN; ghi inbox/claim idempotency key
    C->>X: thực hiện side effect
    X-->>C: success/transient failure
    C->>DB: COMMIT consumer state
```

Sơ đồ là mục tiêu kiến trúc, không hứa exactly-once. Publisher có thể publish thành công rồi crash trước khi đánh dấu sent; consumer có thể side effect xong nhưng mất ACK. Vì vậy duplication là behavior cần thiết kế, không phải ngoại lệ hiếm.

## Bảo đảm theo tầng

| Tầng | Bảo đảm cần đạt | Cơ chế thường dùng |
|---|---|---|
| Command từ client | Gửi lại cùng command không tạo thêm order | Idempotency key + unique scope + response snapshot |
| Ghi DB và phát intent | Không commit state mà quên intent | Transactional outbox cùng DB transaction |
| Publisher → broker | Có thể gửi lặp, không mất intent vĩnh viễn | Claim lease, retry, sent timestamp, monitoring |
| Broker → consumer | Giao at-least-once | ACK sau commit; visibility/lock timeout hợp lý |
| Consumer → DB | Không áp dụng cùng event hai lần | Inbox/processed-event unique key trong transaction |
| Consumer → provider | Retry không tạo tác động trùng | Provider idempotency key hoặc reconciliation |

At-least-once + idempotent consumer thường thực tế hơn “exactly-once”. Unique key chỉ idempotent trong scope, retention và resource mà nó bảo vệ; cần nêu rõ cả ba.

## Idempotency tại ranh giới HTTP command

Một bảng idempotency thường có unique `(actor_id, operation, key_hash)`, `request_hash`, trạng thái, resource ID/response snapshot, `expires_at` và timestamps. Không lưu raw key nếu không cần; giới hạn độ dài, scope theo actor + operation và so hash của canonical payload.

Quy trình:

1. Authenticate/authorize trước; validate input và tính giá/tenant từ nguồn server-side.
2. Chuẩn hóa payload theo contract (thứ tự item, numeric format, defaults); hash payload chuẩn hóa.
3. Trong transaction, claim key bằng unique constraint; nếu key đã tồn tại thì so payload hash.
4. Cùng key/cùng payload: trả kết quả đã commit trước đó. Cùng key/khác payload: conflict.
5. Tạo resource và lưu response snapshot/ID trong cùng transaction.
6. Dispatch side effect sau commit hoặc ghi outbox event ngay trong transaction.

Nếu response có dữ liệu nhạy cảm theo quyền hiện tại, không replay snapshot cũ mù quáng: xác thực lại quyền và lọc field phù hợp. Quy định retention, expired key, actor bị xóa, operation version và concurrent collision.

## Transactional outbox

```text
orders
  id, status, version, ...

outbox_messages
  id (UUID), aggregate_type, aggregate_id, aggregate_version,
  event_type, payload_json, occurred_at, available_at,
  claimed_until, attempts, published_at, last_error
```

Trong cùng transaction:

```php
DB::transaction(function () use ($order, $eventId) {
    $order->update(['status' => 'paid', 'version' => $order->version + 1]);

    DB::table('outbox_messages')->insert([
        'id' => $eventId,
        'aggregate_type' => 'order',
        'aggregate_id' => $order->id,
        'aggregate_version' => $order->version,
        'event_type' => 'OrderPaid.v1',
        'payload_json' => json_encode(['order_id' => $order->id], JSON_THROW_ON_ERROR),
        'occurred_at' => now(),
        'available_at' => now(),
        'attempts' => 0,
    ]);
});
```

Code minh họa phải được điều chỉnh theo schema, serialization và clock strategy. Payload event nên là contract versioned, nhỏ và không chứa bí mật; consumer nạp dữ liệu hiện hành khi phù hợp. Nếu cần snapshot lịch sử, ghi rõ semantics snapshot.

### Claim và publish message

Publisher lấy lô event `published_at IS NULL AND available_at <= now AND (claimed_until IS NULL OR claimed_until < now)`, claim bằng lease/lock, commit claim, gửi message, rồi ghi `published_at`. Không giữ DB transaction mở trong khi gọi broker lâu. Nếu crash sau publish trước khi đánh dấu, event sẽ gửi lại; broker/consumer xử lý theo event ID.

Chọn cơ chế claim theo engine: `FOR UPDATE SKIP LOCKED` có hỗ trợ/version semantics riêng; phương án update có điều kiện + affected-row count có thể portable hơn. Lease cần dài hơn timeout publish dự kiến nhưng hữu hạn; job chậm có thể bị claim lại. Đo backlog age, attempts, expired claims và oldest unpublished event.

Mỗi claim nên có `claim_token`/generation riêng và cập nhật kết quả bằng `WHERE id = ? AND claim_token = ?`. Nếu lease cũ hết hạn, worker mới claim row; worker cũ thức dậy không được đánh dấu event của worker mới là published. Đây là fencing cho cập nhật trạng thái publisher, không thu hồi message đã gửi broker. Khi payload lớn, lưu object reference có checksum/version và giữ object đủ lâu theo retention; tránh để outbox trỏ tới file đã xóa.

### Inbox và consumer xử lý lặp an toàn

Bảng inbox/processed events có unique `(consumer_name, event_id)`. Consumer bắt đầu transaction, insert event ID, áp dụng thay đổi DB, rồi commit và ACK. Nếu insert xung đột, consumer đã xử lý: không áp dụng lại business effect.

Nếu consumer gọi provider ngoài DB, inbox transaction không thể bao phủ provider. Dùng provider idempotency key ổn định từ event ID, ghi trạng thái intent/result và reconciliation khi timeout mơ hồ. Timeout không cho biết provider có hoàn tất hay chưa.

## Thứ tự, version và event cũ

Queue thường chỉ bảo đảm ordering trong phạm vi backend/partition cụ thể. Nếu cùng aggregate phải tuần tự:

- Partition/queue theo aggregate key nếu broker hỗ trợ.
- Đính kèm aggregate version/sequence; consumer bỏ qua event cũ hoặc phát hiện gap.
- Serialize bằng lock nếu cần, nhưng theo dõi contention.
- Thiết kế event có thể áp dụng độc lập khi thứ tự không quan trọng.

Không dựa vào timestamp để total-order tuyệt đối giữa node; clock skew và precision làm thứ tự không chắc chắn. Nếu version tăng trong DB transaction, nó thường là bằng chứng tốt hơn thứ tự thời gian.

Consumer gặp version lớn hơn `current + 1` cần phân biệt gap với event cũ: giữ để retry/reorder, fetch authoritative state hoặc đưa aggregate vào reconciliation. Không âm thầm áp phiên bản mới rồi bỏ event giữa nếu event đó có side effect bắt buộc. Delta cần sequence liên tục; snapshot chỉ cho phép bỏ phiên bản trung gian khi contract bảo đảm snapshot thay thế hoàn toàn.

## Retry, dead letter và lỗi mơ hồ

Phân loại lỗi trước khi retry:

- **Transient**: timeout, throttling, tạm mất kết nối → exponential backoff + jitter, giới hạn attempts/deadline.
- **Permanent**: schema/payload sai, resource không hợp lệ, quyền bị thu hồi → fail fast, ghi dead-letter/failed state, cảnh báo có owner.
- **Ambiguous**: request provider timeout sau khi gửi → tra cứu trạng thái hoặc retry cùng provider idempotency key.
- **Poison message**: cùng payload luôn crash → giới hạn retry, cô lập payload và không chặn các message khác.

Laravel queue retry/backoff hỗ trợ vận hành attempt; retry không tự đảm bảo idempotency. `ShouldBeUnique` giảm dispatch trùng theo lock backend nhưng không thay unique constraint, inbox hay provider idempotency.

Đặt retry budget theo deadline nghiệp vụ, không chỉ số attempt: tổng backoff + timeout có thể vượt hạn reservation/token. DLQ cần owner, metric tuổi message, runbook kiểm tra payload và redrive có kiểm soát; giữ event ID để dedupe khi replay, hoặc tạo operation ID mới có liên kết nếu cố ý chạy lại side effect.

## Saga và compensation

Saga phù hợp khi workflow xuyên nhiều service không có distributed transaction. Mỗi bước commit cục bộ và phát event tiếp; nếu bước sau thất bại, chạy compensation nghiệp vụ (ví dụ giải phóng reservation), không “rollback” side effect đã gửi.

```mermaid
stateDiagram-v2
    [*] --> Pending
    Pending --> InventoryReserved: reserve accepted
    InventoryReserved --> PaymentAuthorized: payment accepted
    PaymentAuthorized --> Confirmed: commit order
    InventoryReserved --> CancelRequested: payment rejected/timeout
    PaymentAuthorized --> CancelRequested: later step failed
    CancelRequested --> Compensating: release inventory / void payment
    Compensating --> Cancelled: compensation confirmed
    Compensating --> ManualReview: compensation failed
```

Mỗi transition cần command/event ID, timeout, retry policy, idempotent handler, trạng thái quan sát được và manual recovery. Compensation có thể thất bại; thiết kế trạng thái `needs_review`/reconciliation thay vì tuyên bố mọi lỗi đều tự rollback được.

## Ánh xạ vào Laravel

| Khái niệm | Laravel primitive | Giới hạn |
|---|---|---|
| Không dispatch trước commit | `afterCommit()`, queue `after_commit`, `ShouldDispatchAfterCommit` | Không đóng khoảng hở DB commit ↔ broker publish |
| Queue retry | `$tries`, `backoff()`, retry deadline/attributes phù hợp version | Không xử lý duplicate business side effect |
| Chặn enqueue trùng | `ShouldBeUnique`, shared cache atomic lock | Không bảo vệ DB invariant hoặc handler sau lock hết hạn |
| Persisted intent | Table + Eloquent/Query Builder transaction | Cần publisher, claim/retry, monitoring và retention tự thiết kế |
| Idempotent consumer | Unique index + transaction | Provider ngoài cần idempotency/reconciliation riêng |

`afterCommit` giải quyết visibility/order, không thay outbox durability. Dùng outbox khi mất dispatch giữa commit và broker là rủi ro không chấp nhận được.

## Ma trận lỗi cần diễn tập

| Điểm crash | Kết quả có thể có | Cách khôi phục |
|---|---|---|
| Trước DB commit | Không order/outbox | Client retry cùng key |
| Sau commit, trước broker publish | Outbox còn pending | Publisher quét lại |
| Sau publish, trước mark published | Broker có message, outbox vẫn pending | Publish lại; consumer dedupe event ID |
| Consumer trước commit | Không inbox/business update; broker giao lại | Retry cùng event ID |
| Consumer sau commit, trước ACK | DB đã xử lý, broker giao lại | Inbox unique ngăn apply lần hai |
| Provider nhận request, response timeout | Kết quả chưa biết | Retry cùng provider key hoặc query/reconcile |
| Compensation lỗi | Workflow ở trạng thái chưa kết thúc | Retry bounded + cảnh báo/manual queue |

## Bản đồ mã nguồn và thực hành liên quan

- `Illuminate\Database\Concerns\ManagesTransactions`: transaction boundary và retry behavior theo patch.
- `Illuminate\Queue\Worker`, queue contracts và driver: reserve/ack/release/timeout.
- `Illuminate\Bus\Dispatcher`: dispatch/job middleware/after-commit integration.
- Ứng dụng: schema outbox/inbox, publisher/consumer, provider adapter và metrics là code nghiệp vụ, không phải feature hoàn chỉnh tự sinh từ Laravel.
- Tiếp tục với [Database/Eloquent](../05-database-eloquent/README.md), [hệ thống ứng dụng](../06-application-systems/README.md), [lab concurrency](../../examples/labs/database-concurrency/README.md), [lab queue](../../examples/labs/production-systems/README.md) và [lab transactional outbox relay](../../examples/labs/outbox-relay/README.md).

## Câu hỏi tự kiểm tra

1. Vì sao `dispatch()->afterCommit()` vẫn có thể mất intent nếu process chết ngay sau commit?
2. Publisher publish thành công nhưng update `published_at` lỗi; điều gì ngăn side effect lặp ở consumer?
3. Điều gì xảy ra nếu idempotency record hết hạn nhưng client retry request cũ?
4. Provider timeout sau khi đã nhận charge; vì sao retry với key mới nguy hiểm?
5. Compensation hoàn tiền thất bại; workflow state nào và ai chịu trách nhiệm xử lý?

## Tài liệu tham khảo

- [Laravel Queues](https://laravel.com/docs/13.x/queues) · [Database Transactions](https://laravel.com/docs/13.x/database#database-transactions)
- [Laravel Events: dispatch after commit](https://laravel.com/docs/13.x/events#dispatching-events-after-database-transactions)
- [Laravel Cache Locks](https://laravel.com/docs/13.x/cache#atomic-locks) · [Testing](https://laravel.com/docs/13.x/testing)
