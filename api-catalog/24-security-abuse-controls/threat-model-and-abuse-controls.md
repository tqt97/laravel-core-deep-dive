# Threat model và abuse controls

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Threat model không phải danh sách checkbox security. Mỗi threat cần actor, asset, entry point, control, failure mode, evidence và owner rõ ràng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Cách đọc threat model](#cach-doc-threat-model)
- [Identity và resource boundary](#identity-va-resource-boundary)
- [Capability URL và replay](#capability-url-va-replay)
- [Abuse budget và input boundary](#abuse-budget-va-input-boundary)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/control | Ngăn hoặc giảm threat | Không thay thế cho |
| --- | --- | --- |
| `RateLimiter::for()` | Gắn policy quota vào operation/actor | Authorization, payload validation, capacity planning |
| `Limit::perMinute()` | Giới hạn attempts trong time window | Burst smoothing, global outage policy |
| `URL::temporarySignedRoute()` | Capability URL có expiry và integrity | Resource authorization/one-time use |
| `$request->hasValidSignature()` | Xác minh signed URL query | Authentication, ownership, replay protection |
| `$this->authorize()` | Policy decision trên resource/action | Rate limit, input validation |
| `$request->validate()` | Giới hạn shape/type/size input | Business invariant và database constraint |
| `Http::timeout()` | Giảm SSRF/resource exhaustion impact | URL allowlist, DNS rebinding, egress firewall |
| `Http::preventStrayRequests()` | Chặn outbound HTTP ngoài allowlist trong test | Production egress control |
| Request/body/file caps | Giảm memory/disk/CPU exhaustion | Rate limit và queue capacity |
| Redaction/audit evidence | Giảm log/forensic leakage | Encryption/access control/retention policy |

## Cách đọc threat model

Mỗi feature nên bắt đầu bằng ma trận nhỏ:

| Threat | Actor/path | Asset bị ảnh hưởng | Control | Evidence |
| --- | --- | --- | --- | --- |
| IDOR/cross-tenant | User đổi resource ID | Record/PII | scoped query + Policy | negative test 403/404 |
| Replay | Attacker gửi lại URL/webhook | Download/action | expiry + nonce/idempotency | duplicate fixture |
| SSRF | User-controlled URL | Network/internal metadata | allowlist + egress + timeout | redirect/private-IP test |
| Exhaustion | Anonymous/bot/upload | CPU/memory/disk/DB | quota + size/page/time cap | 413/429/timeout metrics |
| Credential abuse | Password/token attempts | Account/session | throttle/MFA/rotation | auth failure/audit metrics |
| Leakage | Logs/errors/exports | Secret/PII | redaction/minimal capture | secret scan/log snapshot |

> [!WARNING]
> Rate limit, CSRF, CORS, signed URL và validation đều là control hẹp. Không có control nào tự biến một endpoint thành “secure”.

## Identity và resource boundary

#### `$this->authorize()`

```php
public function download(Request $request, Report $report): BinaryFileResponse
{
    $this->authorize('view', $report);

    abort_unless($report->tenant_id === $request->user()->tenant_id, 404);

    return response()->download($report->path);
}
// Output: actor và tenant được kiểm tra trước khi resolve file; signed URL/rate limit không thay Policy.
```

**Bản chất.** `authorize()` gọi Policy/Gate cho một action/resource và ném authorization exception khi bị từ chối. Đây là decision về quyền nghiệp vụ, không phải authentication hay abuse budget.

**Khi dùng.** Gọi sau khi route/model binding đã resolve đúng tenant boundary hoặc dùng scoped binding. Kiểm tra ownership/state ngay trước side effect; không dựa vào ID client, hidden field hoặc capability URL như bằng chứng quyền.

> [!WARNING]
> Khi kiểm tra, authenticated user đổi resource ID sang tenant khác phải nhận 403/404 theo contract và không tạo file access/audit side effect; signed URL hợp lệ không được bypass Policy.

#### `$request->validate()`

```php
$data = $request->validate([
    'file' => ['required', 'file', 'max:10240'],
    'title' => ['required', 'string', 'max:120'],
]);

// Output: input sai bị từ chối trước business action; size limit cần đi cùng web-server/body limit.
```

**Bản chất.** Validation kiểm tra shape, type, format và một số rule input. Nó không tự enforce authorization, uniqueness race, quota toàn account hoặc database invariant.

**Khi dùng.** Đặt max length, max file/page, enum allowlist, URL scheme và array cardinality. Rule phải tương ứng với resource budget; validation 10MB không có nghĩa Nginx/PHP/queue cũng chịu được payload đó.

> [!IMPORTANT]
> Khi kiểm tra, input vượt từng lớp body/web-server/PHP/framework phải fail trước khi tốn DB/queue; validation pass không có nghĩa quota hoặc business invariant đã đạt.

#### `Request/body/file caps`

```php
Route::post('/imports', ImportController::class)
    ->middleware('throttle:imports');

// nginx/PHP/application đều đặt giới hạn body/file; job import tiếp tục có row/chunk budget riêng.
// Output: request quá lớn bị chặn trước khi chiếm memory/disk/worker không kiểm soát.
```

**Bản chất.** Body/file caps là defense-in-depth ở nhiều lớp: web server, PHP, framework, storage và worker. Một validation rule đơn lẻ không bảo vệ toàn bộ pipeline.

**Khi dùng.** Đặt limit theo operation, kiểm tra compressed/archive expansion, số file, page size, chunk size và disk quota. Ghi rõ lớp nào trả 413/422 và metric nào chứng minh cap được áp dụng.

> [!WARNING]
> Khi kiểm tra, payload lớn hơn từng cap phải bị chặn ở lớp dự kiến; archive nén nhỏ nhưng giải nén lớn và nhiều file phải không vượt storage/CPU budget.

## Capability URL và replay

#### `URL::temporarySignedRoute()`

```php
$url = URL::temporarySignedRoute(
    'exports.download',
    now()->addMinutes(10),
    ['export' => $export->getKey()],
);

// Output: URL có signature và expires query; URL không tự trở thành one-time hoặc ownership grant.
```

**Bản chất.** Temporary signed route bảo vệ integrity của URL parameters và thời hạn. Người có URL trong thời gian hợp lệ vẫn có thể replay/share nó nếu không có thêm nonce/consumption policy.

**Khi dùng.** Dùng cho capability download/action giới hạn thời gian, nhưng vẫn authorize resource/tenant tại endpoint. Không đưa secret/PII vào query string nếu URL có thể xuất hiện trong history, referrer hoặc log.

> [!WARNING]
> Khi kiểm tra, sửa path/query được ký phải fail; cùng URL hợp lệ vẫn có thể replay trong expiry window nếu không có nonce/consumed state.

#### `$request->hasValidSignature()`

```php
abort_unless($request->hasValidSignature(), 403);

$export = Export::query()->findOrFail($request->integer('export'));
$this->authorize('download', $export);

// Output: signature/expiry hợp lệ trước, sau đó resource policy vẫn được thực thi.
```

**Bản chất.** Method xác minh signature và expiration của request URL. Nó không biết URL đã bị dùng chưa, actor hiện tại là ai hoặc resource có bị revoke/đổi tenant không.

**Khi dùng.** Dùng cùng authorization và trạng thái resource. Nếu cần one-time link, lưu nonce/consumed-at hoặc token record có unique constraint; không cố giải quyết replay chỉ bằng cách giảm TTL.

> [!IMPORTANT]
> Signed URL là integrity/capability control, không phải authentication và không phải authorization đầy đủ.

> [!NOTE]
> Sửa path/query được ký phải fail; cùng URL hợp lệ vẫn có thể replay trong expiry window nếu không có nonce/consumed state.

## Abuse budget và input boundary

#### `RateLimiter::for()`

```php
RateLimiter::for('exports', function (Request $request): Limit {
    $actor = $request->user()?->getAuthIdentifier() ?? 'guest';
    $tenant = $request->user()?->tenant_id ?? 'public';

    return Limit::perMinute(10)->by($tenant.'|'.$actor.'|exports');
});

// Output: policy quota gắn theo tenant + actor + operation, không dùng một global key gây noisy-neighbor.
```

**Bản chất.** `RateLimiter::for()` đăng ký named limiter, tách policy khỏi route/controller. Key dimension quyết định fairness, bypass risk và blast radius.

**Khi dùng.** Chọn key theo threat model: user, tenant, IP, device hoặc resource; có thể kết hợp nhiều Limit cho actor và global cap. Anonymous fallback phải có policy riêng để tránh account enumeration và shared-IP false positive.

> [!WARNING]
> Khi kiểm tra, một actor không được chiếm hết quota tenant nếu fairness yêu cầu; đổi IP/user-agent không được bypass bucket khi identity đã biết.

#### `Limit::perMinute()`

```php
$limit = Limit::perMinute(10)
    ->by($request->user()?->getAuthIdentifier() ?? $request->ip())
    ->response(function (Request $request, array $headers) {
        return response()->json([
            'code' => 'rate_limited',
            'retry_after' => $headers['Retry-After'] ?? null,
        ], 429, $headers);
    });

// Output: vượt quota trả 429 với Retry-After; response policy không cấp quyền và không làm request an toàn hơn.
```

**Bản chất.** `Limit::perMinute()` định nghĩa quota/window và `by()` định danh bucket. Fixed window có thể tạo boundary burst; backend/cache driver và atomicity ảnh hưởng semantics.

**Khi dùng.** Trả 429 nhất quán, metric theo limiter/key class và cap expensive operation trước khi queue. Với payment/export, rate limit chỉ là lớp admission; vẫn cần idempotency, authorization và concurrency limit.

> [!NOTE]
> Fixed window có thể tạo burst ở ranh giới phút. Test boundary, cache backend failure và concurrent requests; `Retry-After` phải khớp policy client có thể thực thi.

#### `Http::timeout()` cho outbound abuse

```php
$response = Http::connectTimeout(1)
    ->timeout(3)
    ->get($allowlistedUrl);

// Output: outbound request không giữ worker vô hạn; URL allowlist và egress policy vẫn là control bắt buộc.
```

**Bản chất.** Timeout giới hạn resource consumption của outbound call, nhưng không ngăn request tới private IP, redirect độc hại hoặc DNS rebinding.

**Khi dùng.** Kết hợp scheme/host/IP allowlist, redirect policy, response-size cap, DNS/egress firewall và audit URL. Không đưa URL user vào HTTP client chỉ vì đã đặt timeout.

> [!WARNING]
> Khi kiểm tra, private IP, redirect ra private IP, DNS rebinding và response quá lớn phải bị chặn bởi lớp tương ứng; timeout chỉ giới hạn thời gian giữ worker.

#### `Http::preventStrayRequests()`

```php
Http::preventStrayRequests();

Http::fake([
    'https://api.example.test/*' => Http::response(['ok' => true]),
]);

// Output: test fail nếu code gọi outbound URL chưa được fake/allowlist.
```

**Bản chất.** API bảo vệ test suite khỏi network call ngoài dự kiến. Nó không phải production SSRF firewall; production vẫn cần egress network policy và URL validation.

**Khi dùng.** Bật trong test bootstrap, khai báo fake theo host/path và assert request method/body/header. Test redirect, private IP và malformed URL ở application validator riêng.

> [!IMPORTANT]
> Khi kiểm tra, test phải fail khi URL ngoài allowlist hoặc HTTP method/header bất ngờ; pass của API này không phải bằng chứng production egress đã an toàn.

#### `Redaction/audit evidence`

```php
logger()->warning('abuse_control_triggered', [
    'control' => 'exports_rate_limit',
    'actor_hash' => hash('sha256', (string) $request->user()?->getAuthIdentifier()),
    'request_id' => (string) request()->header('X-Request-Id'),
]);

// Output: audit giữ đủ correlation/control evidence nhưng không lưu token, signed URL đầy đủ hoặc payload nhạy cảm.
```

**Bản chất.** Redaction/audit evidence là observability control: ghi lại control nào kích hoạt, ai/flow nào bị ảnh hưởng và khi nào, với dữ liệu tối thiểu cần điều tra.

**Khi dùng.** Chuẩn hóa field, hash/pseudonymize actor, retention, access control và secret scanning. Tách security event khỏi raw request log; evidence phải hỗ trợ điều tra mà không tạo thêm kho PII/credential.

> [!WARNING]
> Khi kiểm tra, log snapshot phải không chứa bearer token, signed URL nguyên vẹn, password, raw file/body hoặc secret; đồng thời vẫn truy được control hit và correlation ID.

## Ví dụ trọng tâm

```php
Route::get('/exports/{export}/download', function (Request $request, Export $export) {
    abort_unless($request->hasValidSignature(), 403);
    abort_if($export->expires_at?->isPast(), 410);

    Gate::authorize('download', $export);

    return response()->download($export->path);
})->middleware('throttle:exports');

// Output: signature, resource state, authorization và abuse budget đều là control độc lập.
```

Ma trận evidence cho flow này phải có: expired/tampered signature, cross-tenant export, repeated download, missing file, rate-limit 429, log redaction và policy khi export đã bị revoke.

## So sánh API gần nghĩa

| Control | Bảo vệ chính | Không bảo vệ |
| --- | --- | --- |
| `RateLimiter::for()` | Quota/admission theo key | IDOR/authorization |
| `Limit::perMinute()` | Windowed request budget | Burst toàn hệ thống/capacity |
| `temporarySignedRoute()` | Integrity + expiry của URL | One-time use/ownership |
| `hasValidSignature()` | Verify signed request | Authentication/resource policy |
| `authorize()` | Actor-resource permission | DoS/rate limit |
| `validate()` | Input shape/type/size | DB race/business invariant |
| `Http::timeout()` | Worker/resource budget | SSRF allowlist/egress |
| `preventStrayRequests()` | Unexpected HTTP trong test | Production network security |

## Lưu ý khi sử dụng

> [!WARNING]
> Security control phải đi kèm evidence. Một route có throttle và signed URL nhưng thiếu tenant Policy vẫn có thể là IDOR; một URL allowlist nhưng không có timeout vẫn có thể làm cạn worker.

> [!NOTE]
> Log/audit cần đủ correlation để điều tra nhưng không được lưu token, signed URL đầy đủ, PII hoặc raw payload nếu không có retention/access policy.

- Test anonymous, authenticated-but-forbidden, cross-tenant, replay, burst, large input, redirect/private-IP và concurrent requests.
- Ghi owner/expiry/version của control; tránh policy “ẩn” trong controller khó audit.
- Rate limit cần metric hit/blocked/remaining và behavior khi cache backend lỗi.
- Signed URL cần revoke/one-time policy nếu action nhạy cảm hơn download thông thường.
- Security review phải bao phủ HTTP, job, command, export, webhook, storage và internal endpoint.

## Tham khảo

- [Tài liệu Laravel 13 — Rate Limiting](https://laravel.com/docs/13.x/routing#rate-limiting)
- [Tài liệu Laravel 13 — URLs](https://laravel.com/docs/13.x/urls#signed-urls)
- [Tài liệu Laravel 13 — HTTP Client](https://laravel.com/docs/13.x/http-client)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
