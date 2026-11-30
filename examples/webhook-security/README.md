# Lab: xác thực webhook, chống replay và lưu inbox bền vững

> Laravel 13.44.1 · PHP 8.3+ · MySQL/PostgreSQL. Dùng payload giả và một format HMAC minh họa; format thật phải theo tài liệu provider. Chưa kết nối provider hoặc chạy runtime trong repo.

## Mục tiêu và trust boundary

Webhook thường không có session user. Không thay auth bằng “biết URL bí mật” hoặc allowlist IP đơn thuần. Chỉ tin payload sau khi xác minh chữ ký trên **raw body chính xác**, kiểm tra timestamp/replay window, kiểm tra schema, rồi ghi inbox + ý định xử lý vào cùng transaction. Trả 2xx sau khi DB commit; business handler chạy async.

```mermaid
sequenceDiagram
    participant P as Provider
    participant A as Laravel endpoint
    participant DB as Inbox + outbox DB
    participant R as Relay/worker
    P->>A: raw body + timestamp + HMAC
    A->>A: size → timestamp → HMAC → schema
    A->>DB: unique(provider,event_id) + outbox intent
    DB-->>A: COMMIT
    A-->>P: 202 accepted / duplicate acknowledged
    R->>DB: claim outbox
    R->>R: business handler idempotent
```

## 1. Secret và schema

Trong config, đọc secrets qua `config()`, không gọi `env()` trong route:

```php
// config/services.php
'partner' => [
    'webhook_current' => env('PARTNER_WEBHOOK_SECRET'),
    'webhook_previous' => env('PARTNER_WEBHOOK_SECRET_PREVIOUS'),
],
```

Giữ current/previous secret trong secret manager khi rotation có overlap; sau thời gian chuyển tiếp xóa secret cũ. Không log signature, raw payload, token hay secret. Cấu hình proxy/body-size/timeouts ở edge để request lớn bị từ chối trước khi vào PHP.

Migration inbox:

```php
Schema::create('webhook_inbox', function (Blueprint $table): void {
    $table->id();
    $table->string('provider', 80);
    $table->string('event_id', 255);
    $table->char('payload_hash', 64);
    $table->timestamp('received_at');
    $table->unique(['provider', 'event_id']);
});
```

Thêm `webhook_outbox` theo [outbox relay lab](../outbox-relay/README.md) hoặc tạo bảng có `message_id`, `provider`, `source_event_id`, `event_type`, payload tối thiểu, `available_at`, claim/attempt fields và `published_at`; đặt unique `(provider, source_event_id)` để không tạo intent hai lần. Inbox/outbox phải cùng database connection với nhau.

## 2. Verify raw bytes trước khi parse JSON

Ví dụ này định nghĩa header riêng `X-Partner-Signature: t=<unix>,v1=<hex>` và chuỗi ký `<timestamp>.<raw-body>`. Provider thật có thể ký method/path/headers khác; dùng SDK chính thức hoặc implement đúng canonicalization đã công bố, không copy format mẫu một cách máy móc.

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use JsonException;

Route::post('/webhooks/partner', function (Request $request) {
    $raw = $request->getContent();

    if (strlen($raw) > 1_048_576) {
        return response()->json(['message' => 'Payload quá lớn.'], 413);
    }

    $header = (string) $request->header('X-Partner-Signature', '');
    if (! preg_match('/\At=(\d{10}),v1=([a-f0-9]{64})\z/i', $header, $matches)) {
        return response()->json(['message' => 'Chữ ký không hợp lệ.'], 401);
    }

    $timestamp = (int) $matches[1];
    $provided = strtolower($matches[2]);
    if (abs(now()->timestamp - $timestamp) > 300) {
        return response()->json(['message' => 'Webhook quá hạn.'], 401);
    }

    $signed = $timestamp . '.' . $raw;
    $valid = false;
    foreach (array_filter([
        config('services.partner.webhook_current'),
        config('services.partner.webhook_previous'),
    ]) as $secret) {
        $expected = hash_hmac('sha256', $signed, $secret);
        $valid = hash_equals($expected, $provided) || $valid;
    }

    if (! $valid) {
        return response()->json(['message' => 'Chữ ký không hợp lệ.'], 401);
    }

    try {
        $event = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return response()->json(['message' => 'JSON không hợp lệ.'], 400);
    }

    if (! is_array($event) || array_is_list($event)) {
        return response()->json(['message' => 'Webhook phải là JSON object.'], 400);
    }

    // Xác thực schema/type/id sau HMAC; chỉ cho phép event cần xử lý.
    $validated = validator($event, [
        'id' => ['required', 'string', 'max:255'],
        'type' => ['required', 'in:invoice.paid,invoice.failed'],
        'data.invoice_id' => ['required', 'integer', 'min:1'],
    ])->validate();

    // Phần transaction inbox/outbox ở bước tiếp theo.
});
```

Route này cố ý không dùng `auth:sanctum`: provider chứng minh nguồn qua HMAC. Thêm rate limiting/monitoring, nhưng không rate-limit thấp đến mức chặn provider retry. `hash_equals()` dùng so sánh constant-time; timestamp giới hạn cửa sổ ký nhưng **không thay inbox dedupe**. Không parse rồi re-encode JSON trước khi verify, vì whitespace/key order làm đổi raw bytes.

Nếu provider hỗ trợ nhiều chữ ký `v1`, header lặp hoặc secret rotation theo key ID, parser phải cho phép đúng format đó và giới hạn số candidate để không tạo CPU DoS. Không viết parser permissive chấp nhận nhiều cấu trúc mơ hồ.

## 3. Inbox + outbox trong cùng transaction

Sau khi payload hợp lệ, sinh payload hash và attempt insert vào inbox bằng unique `(provider,event_id)`. `insertOrIgnore` có thể nuốt constraint error khác duplicate trên một số engine; nếu insert trả 0, locking read phải tìm được row cùng unique key, nếu không thì fail closed và alert.

```php
use Illuminate\Support\Facades\DB;
use RuntimeException;

$result = DB::transaction(function () use ($validated, $raw) {
    $now = now();
    $payloadHash = hash('sha256', $raw);
    $inserted = DB::table('webhook_inbox')->insertOrIgnore([
        'provider' => 'partner',
        'event_id' => $validated['id'],
        'payload_hash' => $payloadHash,
        'received_at' => $now,
    ]);

    if ($inserted === 0) {
        $existing = DB::table('webhook_inbox')
            ->where('provider', 'partner')
            ->where('event_id', $validated['id'])
            ->lockForUpdate()
            ->first();

        if (! $existing) {
            throw new RuntimeException('Inbox insert failed without a matching duplicate.');
        }

        if (! hash_equals($existing->payload_hash, $payloadHash)) {
            return 'event_id_payload_conflict';
        }

        return 'duplicate';
    }

    DB::table('webhook_outbox')->insert([
        'message_id' => (string) Str::uuid(),
        'provider' => 'partner',
        'source_event_id' => $validated['id'],
        'event_type' => $validated['type'],
        'payload' => json_encode($validated['data'], JSON_THROW_ON_ERROR),
        'available_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    return 'accepted';
});

if ($result === 'event_id_payload_conflict') {
    Log::critical('webhook.event_id_payload_mismatch', ['event_id' => $validated['id']]);
    return response()->json(['message' => 'Event ID đã nhận với nội dung khác.'], 409);
}

return response()->noContent($result === 'accepted' ? 202 : 200);
```

Đây là ghép đoạn: import `Str` và `Log`, tạo migration outbox đủ cột/timestamps/index/claim fields, có unique `(provider, source_event_id)`, rồi đặt phần response trong route. Không thêm raw body vào outbox nếu worker chỉ cần payload con; hash cho phép phát hiện cùng event ID nhưng bytes khác nhau. Chọn response duplicate theo provider contract: nhiều provider muốn 2xx để dừng retry; response 409/5xx có thể kích hoạt retry liên tục.

Worker xử lý outbox theo [lab relay](../outbox-relay/README.md), dùng event ID làm dedupe key. Inbox ghi nhận “đã nhận bền vững”; không đồng nghĩa business side effect đã hoàn tất. Nếu xử lý đồng bộ thay outbox, giữ inbox insert và business state trong cùng transaction khi cùng database.

## 4. Tạo chữ ký và chạy thủ công

Đặt secret giả trong `.env` local. Trong Tinker tạo đúng raw JSON (không thêm newline) và ký:

```php
$raw = '{"id":"evt_lab_001","type":"invoice.paid","data":{"invoice_id":42}}';
$timestamp = now()->timestamp;
$signature = hash_hmac('sha256', $timestamp . '.' . $raw, config('services.partner.webhook_current'));
"t={$timestamp},v1={$signature}";
```

Gửi chính xác body/header in ra (PowerShell):

```powershell
$Body = '{"id":"evt_lab_001","type":"invoice.paid","data":{"invoice_id":42}}'
curl.exe -i -X POST http://127.0.0.1:8000/api/webhooks/partner `
  -H "Content-Type: application/json" `
  -H "X-Partner-Signature: t=TIMESTAMP,v1=SIGNATURE" `
  --data-binary $Body
```

Kỳ vọng: request hợp lệ tạo đúng một inbox + outbox và trả 202; gửi lại cùng timestamp/body trả 200, không tạo row mới. Thay một byte body giữ signature cũ → 401. Tạo timestamp cũ hơn 5 phút → 401. Ký hợp lệ cùng event ID nhưng payload khác → 409 + alert. Thay secret cũ/mới để diễn tập rotation overlap. Kiểm tra provider thực tế retry policy trước khi chốt status code.

## 5. Failure/security review

- Replay timestamp có thể bị gửi lại nhiều lần trong cửa sổ; unique inbox là dedupe bền vững.
- HMAC chứng minh possession của secret, không chứng minh payload đúng nghiệp vụ; validate type, amount, account/merchant binding và state transition.
- Không mark invoice paid chỉ vì webhook nói vậy; reconcile ID/amount/currency với dữ liệu server/provider API và transition hợp lệ.
- Giới hạn raw body ở reverse proxy/PHP và app; tránh parse JSON khổng lồ trước khi verify.
- Rotation cần overlap có thời hạn, alert khi dùng secret cũ và quy trình revoke khẩn cấp.
- Ghi metric accepted/duplicate/invalid signature/stale timestamp/payload conflict, nhưng log event ID/hash thay vì body/secret.
- Bắt buộc HTTPS/TLS trên toàn đường truyền; không dùng IP allowlist thay chữ ký vì provider IP thay đổi và proxy chain dễ cấu hình sai.
- Với nhiều database, không tách inbox và outbox sang connection khác rồi vẫn gọi đó là atomic.

### Tài liệu liên quan

- [HTTP/API boundaries](../../topics/11-api-boundaries/README.md) · [Reliable workflows](../../topics/10-reliable-workflows/README.md) · [Outbox relay lab](../outbox-relay/README.md).
- [Laravel HTTP requests](https://laravel.com/docs/13.x/requests) · [Laravel validation](https://laravel.com/docs/13.x/validation) · [Laravel database transactions](https://laravel.com/docs/13.x/database#database-transactions).

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by webhook security. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với webhook security, cố ý tạo body mutation, replay or secret rotation. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của webhook security là raw bytes, clock window, dedupe and reconcile. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
