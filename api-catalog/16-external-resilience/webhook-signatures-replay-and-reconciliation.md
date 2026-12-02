# Webhook: xác minh chữ ký, chống replay và đối soát

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Webhook là boundary không tin cậy: giữ raw body, xác minh chữ ký trước khi parse, ghi inbox bằng unique key và thiết kế idempotency trước khi dispatch side effect.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Mô hình xử lý](#mo-hinh-xu-ly)
- [Xác minh payload](#xac-minh-payload)
- [Inbox và idempotent processing](#inbox-va-idempotent-processing)
- [Dispatch và retry](#dispatch-va-retry)
- [Reconciliation](#reconciliation)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Vai trò | Không thay thế cho |
| --- | --- | --- |
| `$request->getContent()` | Lấy đúng raw bytes provider đã ký | `$request->json()` trong bước verify |
| `hash_hmac()` | Tạo MAC từ secret và payload | TLS, authentication và authorization |
| `hash_equals()` | So sánh MAC constant-time | Kiểm tra timestamp/replay window |
| `DB::transaction()` | Commit inbox/business state atomically | Exactly-once delivery tới provider |
| Unique `(provider, event_id)` | Enforce idempotency tại DB | Payload conflict detection nếu cùng ID khác body |
| `afterCommit()` | Chỉ dispatch sau khi receipt commit | Durable receipt nếu insert thất bại |
| `ShouldQueue` | Tách xử lý nặng khỏi HTTP request | Dedup side effect và retry policy |
| Reconciliation job | Sửa trạng thái mất/mơ hồ | Retry mù không có source of truth |

## Mô hình xử lý

```text
raw request -> verify signature/timestamp -> insert inbox unique
            -> commit -> ACK provider -> queue handler
            -> conditional state transition -> reconcile unknown/conflict
# Output: chỉ ACK sau durable receipt; worker và reconciliation là các bước hậu xử lý riêng.
```

HTTP 2xx chỉ nên được trả khi hệ thống đã lưu durable receipt hoặc đã xác định duplicate hợp lệ. Nó không có nghĩa business action đã hoàn tất. Ngược lại, 5xx khi chưa ghi receipt là tín hiệu để provider retry.

> [!WARNING]
> “Đã nhận webhook” và “đã hoàn tất business side effect” là hai trạng thái khác nhau; không gộp chúng vào một cột `processed = true`.

## Xác minh payload

#### `$request->getContent()`

```php
$raw = $request->getContent();
$payload = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

// Output: payload được parse từ đúng chuỗi bytes đã nhận; raw body vẫn còn để verify/audit hash.
```

**Bản chất.** `getContent()` đọc raw request body. Chữ ký thường được tạo trên raw bytes, nên parse rồi encode lại trước khi verify có thể thay đổi whitespace, escaping hoặc thứ tự key.

**Khi dùng.** Đọc một lần ở boundary, giữ raw body đủ lâu để verify và tạo `payload_hash`; chỉ parse sau khi đã có cơ chế xác minh phù hợp với provider.

> [!IMPORTANT]
> Không dùng `$request->json()` hoặc `$request->all()` làm input ký nếu provider ký raw body.

#### `hash_hmac()`

```php
$signed = $timestamp.'.'.$raw;
$expected = hash_hmac(
    'sha256',
    $signed,
    config('services.provider.webhook_secret'),
);

// Output: tạo MAC hex từ timestamp + raw body; format phải khớp tài liệu provider.
```

**Bản chất.** `hash_hmac()` tạo message authentication code từ secret và message. Algorithm, encoding hex/base64, prefix và canonical message là contract của provider, không được tự đoán.

**Khi dùng.** Secret lấy từ config/secret manager, không hard-code trong controller. Tách parser header provider-specific khỏi service verify để dễ test rotation và nhiều signature version.

> [!IMPORTANT]
> Khi kiểm tra, cùng một `timestamp` và raw body phải tạo đúng cùng MAC; chỉ cần đổi một byte whitespace hoặc dùng nhầm hex/base64 là verify phải fail. Secret rotation phải thử secret cũ trong thời gian chuyển tiếp có giới hạn.

#### `hash_equals()`

```php
if (! hash_equals($expected, $providedSignature)) {
    abort(400, 'Invalid webhook signature');
}

// Output: request bị từ chối khi MAC không khớp mà không so sánh chuỗi theo early-exit thông thường.
```

**Bản chất.** `hash_equals()` so sánh hai string theo cách giảm timing leakage. Nó không kiểm tra timestamp, replay window, secret rotation hoặc provider identity.

**Khi dùng.** Chuẩn hóa encoding và kiểm tra format trước khi gọi; nếu provider gửi nhiều signature, thử từng signature hợp lệ trong rotation window nhưng không log chúng.

> [!WARNING]
> HMAC đúng chỉ chứng minh người giữ secret tạo payload; nó không chứng minh event còn mới hoặc nghiệp vụ được phép thực hiện.

## Inbox và idempotent processing

#### `DB::transaction()`

```php
$receipt = DB::transaction(function () use ($provider, $eventId, $payload, $raw) {
    $receipt = WebhookInbox::create([
        'provider' => $provider,
        'event_id' => $eventId,
        'payload_hash' => hash('sha256', $raw),
        'payload' => $payload,
        'status' => 'received',
    ]);

    ProcessWebhook::dispatch($receipt->id)->afterCommit();

    return $receipt;
});

// Output: receipt commit nguyên tử; job chỉ được dispatch sau commit.
```

**Bản chất.** Transaction gom inbox receipt và các thay đổi DB liên quan thành một commit boundary. Nó không rollback email, HTTP call, file hoặc charge đã thực hiện bên ngoài database.

**Khi dùng.** Giữ transaction ngắn, ghi trạng thái cần cho worker rồi dispatch sau commit. Không gọi provider bên trong transaction để tránh giữ lock trong lúc network chậm.

> [!WARNING]
> Transaction chỉ atomic với database connection đang dùng. Nếu callback đã gửi email hoặc charge trước khi transaction rollback, rollback không hoàn tác được side effect đó; hãy ghi receipt trước và xử lý ngoài transaction.

#### `Unique(provider, event_id)`

```php
Schema::create('webhook_inboxes', function (Blueprint $table): void {
    $table->id();
    $table->string('provider');
    $table->string('event_id');
    $table->string('payload_hash', 64);
    $table->string('status');
    $table->json('payload');
    $table->unique(['provider', 'event_id']);
});

// Output: hai request đồng thời cùng event không thể cùng tạo hai receipt hợp lệ.
```

**Bản chất.** Unique constraint là invariant cuối cùng tại database. `exists()` rồi `insert()` không đủ vì hai request đồng thời đều có thể thấy record chưa tồn tại.

**Khi dùng.** Khi bắt duplicate key, đọc receipt hiện có và so sánh `payload_hash`. Cùng event ID nhưng payload khác là conflict cần quarantine/alert, không trả ACK như duplicate bình thường.

> [!IMPORTANT]
> Idempotency key phải có phạm vi provider; event ID trùng giữa hai provider không nhất thiết là cùng event.

## Dispatch và retry

#### `afterCommit()`

```php
WebhookReceived::dispatch($receipt->id)->afterCommit();

return response()->json(['accepted' => true], 202);
// Output: worker chỉ nhận receipt sau khi transaction đã commit; không có job trỏ vào row chưa tồn tại.
```

**Bản chất.** `afterCommit()` trì hoãn dispatch cho tới khi transaction hiện tại commit. Nó bảo vệ read-after-dispatch đối với database receipt, nhưng không làm queue delivery exactly-once.

**Khi dùng.** Dùng với job chỉ cần ID receipt và có thể retry. Nếu transaction rollback, job không nên được phát; nếu dispatch sau commit thất bại, cần outbox/dispatch monitoring cho độ bền cao hơn.

> [!NOTE]
> `afterCommit()` giải quyết race “job chạy trước khi row commit”, không giải quyết mất job sau commit. Muốn kiểm chứng độ bền, mô phỏng queue unavailable ngay sau commit và kiểm tra outbox/monitoring có phát hiện receipt chưa được dispatch.

#### `ShouldQueue`

```php
final class ProcessWebhook implements ShouldQueue
{
    public function __construct(public int $receiptId) {}

    public function handle(): void
    {
        WebhookProcessor::fromReceipt($this->receiptId)->process();
    }
}

// Output: HTTP request chỉ ghi receipt; business side effect chạy ở worker có retry/monitoring.
```

**Bản chất.** `ShouldQueue` tách xử lý nặng khỏi request lifecycle. Worker có thể chết sau side effect nhưng trước khi ghi trạng thái hoàn tất, nên handler phải idempotent và state transition phải có điều kiện.

**Khi dùng.** Job tải receipt theo ID, lock/claim trạng thái `received -> processing`, kiểm tra duplicate và ghi `processed` sau side effect. Cấu hình retry/backoff/dead-letter theo loại lỗi; không retry validation/conflict vô hạn.

> [!WARNING]
> Queue retry là at-least-once execution. Nó không tự ngăn charge, email hoặc fulfillment bị lặp.

## Reconciliation

#### `Reconciliation job`

```php
$remote = $provider->getEvent($receipt->event_id);

if ($remote->status !== $receipt->remote_status) {
    $receipt->update([
        'remote_status' => $remote->status,
        'reconciled_at' => now(),
    ]);
}

// Output: local state được so với provider khi delivery bị mất hoặc kết quả request là unknown.
```

**Bản chất.** Reconciliation lấy source of truth bên ngoài hoặc canonical business state để giải quyết khoảng mơ hồ; nó không phải retry mù cùng một request.

**Khi dùng.** Cần giới hạn thời gian, rate limit, correlation ID, audit reason và conflict policy. Chỉ tự động sửa state khi invariant đã rõ; trường hợp payload khác, amount khác hoặc provider không trả event phải chuyển manual review.

> [!IMPORTANT]
> Reconciliation phải idempotent: chạy cùng một cửa sổ nhiều lần không được tạo thêm refund, fulfillment hoặc ledger entry. Khi kiểm tra, số side effect mới bằng 0 khi receipt đã ở trạng thái terminal hợp lệ.

## Ví dụ trọng tâm

```php
$raw = $request->getContent();
$timestamp = (int) $request->header('Provider-Timestamp');
$provided = $request->header('Provider-Signature', '');

abort_if(abs(now()->timestamp - $timestamp) > 300, 400, 'Expired webhook');

$expected = hash_hmac(
    'sha256',
    $timestamp.'.'.$raw,
    config('services.provider.webhook_secret'),
);

abort_unless(hash_equals($expected, $provided), 400, 'Invalid signature');

$payload = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);

try {
    $receipt = DB::transaction(fn () => WebhookInbox::create([
        'provider' => 'provider',
        'event_id' => $payload['id'],
        'payload_hash' => hash('sha256', $raw),
        'payload' => $payload,
        'status' => 'received',
    ]));
} catch (QueryException $exception) {
    $receipt = WebhookInbox::query()
        ->where('provider', 'provider')
        ->where('event_id', $payload['id'])
        ->firstOrFail();

    abort_if($receipt->payload_hash !== hash('sha256', $raw), 409, 'Event conflict');
}

return response()->json(['accepted' => true], 202);
// Output: verify trước parse/side effect; duplicate hợp lệ không dispatch lại; conflict bị giữ lại để điều tra.
```

Flow này vẫn cần bảo đảm `QueryException` thực sự là duplicate violation trước khi coi request là duplicate; lỗi connection/schema không được nuốt. Trong code production nên tách parser/provider adapter, exception classifier và inbox service để test từng boundary.

## So sánh API gần nghĩa

| Cơ chế | Bảo vệ | Giới hạn |
| --- | --- | --- |
| Signature/HMAC | Payload do holder của secret tạo | Không chống replay một mình |
| Timestamp window | Giảm replay cũ | Không ngăn duplicate trong window |
| Unique inbox key | Idempotency ở ingress | Không đảm bảo downstream exactly-once |
| `afterCommit()` | Không dispatch trước receipt commit | Không đảm bảo queue delivery |
| Queue retry | Khôi phục lỗi tạm thời | Có thể lặp side effect |
| Reconciliation | Sửa trạng thái mất/mơ hồ | Cần source of truth và policy sửa |

## Lưu ý khi sử dụng

> [!WARNING]
> Không parse rồi serialize lại body trước khi verify; không dùng `exists()` thay unique index; không coi HTTP 2xx là bằng chứng payment đã settled.

> [!NOTE]
> Raw body, payload và provider response có thể chứa PII/secret. Lưu tối thiểu cần thiết, mã hóa/giới hạn retention và redact log.

- ACK sau durable receipt, không ACK sau khi đã bắt đầu side effect không thể rollback.
- Dùng state machine có điều kiện thay cho cờ boolean đơn giản.
- Phân biệt duplicate cùng payload với conflict cùng event ID khác payload.
- Ghi attempt ID, correlation ID, provider event ID và trạng thái retry để đối soát.
- Test signature rotation, clock skew, body whitespace, duplicate concurrent request, worker crash và provider retry.

## Tham khảo

- [Laravel HTTP Requests](https://laravel.com/docs/13.x/requests)
- [Laravel Database Transactions](https://laravel.com/docs/13.x/database#database-transactions)
- [Laravel Queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
