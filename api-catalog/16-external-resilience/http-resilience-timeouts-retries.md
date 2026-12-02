# HTTP resilience: timeout, retry và circuit budget

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> HTTP Client chỉ cung cấp các primitive như timeout, retry và response handling. Deadline tổng, idempotency, circuit breaker và compensation vẫn là application contract.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Mô hình deadline](#mo-hinh-deadline)
- [Thiết lập timeout](#thiet-lap-timeout)
- [Retry và phân loại lỗi](#retry-va-phan-loai-loi)
- [Xử lý response và unknown outcome](#xu-ly-response-va-unknown-outcome)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Vai trò | Ranh giới cần kiểm soát |
| --- | --- | --- |
| `connectTimeout()` | Giới hạn thời gian thiết lập kết nối | Không bao phủ thời gian provider xử lý request |
| `timeout()` | Giới hạn một request attempt | Không phải deadline tổng của toàn bộ retry workflow |
| `retry()` | Lặp request theo policy | Chỉ an toàn khi lỗi transient hoặc operation có idempotency |
| `throw()` | Chuyển HTTP failure thành exception | Không thay thế việc phân loại timeout/transport và business error |
| `onError()` | Chạy callback khi response không thành công | Callback không được nuốt lỗi hoặc log secret |
| `withToken()` | Gửi bearer token tới provider | Không tự refresh token, scope hoặc retry auth an toàn |
| `Http::pool()` | Chạy nhiều request song song | Tăng concurrency và áp lực downstream; cần bulkhead/budget |

## Mô hình deadline

Một outbound call cần có ngân sách tổng:

```text
caller deadline >= attempts * attempt timeout + backoff + serialization + response handling
# Output: đây là công thức ngân sách; không phải API tự động áp dụng deadline tổng.
```

`connectTimeout()` chỉ bao phủ giai đoạn kết nối. `timeout()` bao phủ một attempt. `retry()` có thể tạo thêm nhiều attempt, nên tổng thời gian không thể suy ra từ một giá trị timeout đơn lẻ.

> [!WARNING]
> Retry không tạo thêm độ tin cậy miễn phí. Nếu mỗi request mất 5 giây và retry 3 lần, caller/queue worker có thể bị giữ lâu hơn visibility timeout hoặc user-facing deadline.

Trước khi retry, cần xác định:

- lỗi là transport, timeout, HTTP 429/5xx hay business rejection;
- provider đã nhận/commit side effect hay chưa;
- request có idempotency key hoặc dedupe key không;
- queue retry có chồng lên HTTP retry không;
- `Retry-After`, rate limit và downstream capacity được tôn trọng ra sao.

## Thiết lập timeout

#### `connectTimeout()`

```php
$response = Http::connectTimeout(2)
    ->timeout(8)
    ->get($endpoint);

// Output: kết nối phải thiết lập trong 2 giây; toàn bộ attempt không vượt quá 8 giây.
```

**Bản chất.** `connectTimeout()` giới hạn thời gian mở kết nối TCP/TLS tới provider. Nó không đảm bảo provider đã nhận request hoặc response sẽ quay về trong cùng khoảng thời gian.

**Khi dùng.** Đặt giá trị thấp hơn attempt timeout để fail nhanh khi DNS/network/provider unreachable. Điều chỉnh theo topology proxy, TLS handshake và vùng địa lý; không dùng một giá trị cứng cho mọi provider.

> [!NOTE]
> Khi kiểm tra, khi connect bị treo, `connectTimeout(2)` phải kết thúc attempt gần mốc 2 giây; nếu request vẫn chờ tới 8 giây thì phần chậm nằm sau connect phase và cần đo bằng timeout tổng.

#### `timeout()`

```php
$response = Http::connectTimeout(2)
    ->timeout(8)
    ->post($endpoint, $payload);

// Output: mỗi attempt bị hủy khi vượt quá 8 giây; provider có thể đã xử lý request trước khi client timeout.
```

**Bản chất.** `timeout()` giới hạn thời gian chờ của một request attempt. Timeout ở client là trạng thái “không biết kết quả”, không phải bằng chứng provider chưa commit.

**Khi dùng.** Chọn timeout theo latency SLO của provider và caller. Với mutation, truyền idempotency key và lưu attempt state để có thể query/reconcile sau timeout.

> [!IMPORTANT]
> Không tự động retry một POST chỉ vì `timeout()` ném exception; provider có thể đã tạo side effect.

## Retry và phân loại lỗi

#### `retry()`

```php
$response = Http::retry(
    [200, 500, 1000],
    throw: false,
)->get($endpoint);

// Output: tối đa bốn attempt với backoff định trước; response cuối cùng được trả thay vì tự ném exception.
```

**Bản chất.** `retry()` điều phối nhiều attempt và khoảng nghỉ giữa chúng. Mảng delay tạo backoff theo từng lần retry; tổng budget phải tính cả delay và thời gian xử lý response.

**Khi dùng.** Dùng cho lỗi transient như connection reset, timeout, 429 hoặc 5xx khi policy cho phép. Thêm jitter ở lớp orchestration nếu nhiều worker cùng retry; tôn trọng `Retry-After` thay vì áp delay mù.

**Không nên dùng.** Không retry validation/auth failure hoặc mutation không có idempotency/dedupe. HTTP status 500 không tự chứng minh operation chưa thành công.

> [!WARNING]
> Khi kiểm tra, nếu fake response trả 503 hai lần rồi 200, kiểm tra số lần request và tổng delay; nếu provider nhận mutation nhưng client mất response, test phải kết luận `unknown`, không kết luận `failed`.

#### `retry()` với policy callback

```php
$response = Http::retry(3, 250, function ($exception, $request) {
    return $exception instanceof ConnectionException
        || ($exception instanceof RequestException
            && $exception->response->status() === 429);
}, throw: false)->get($endpoint);

// Output: chỉ retry lỗi kết nối hoặc rate limit; lỗi validation/4xx khác không bị lặp mù.
```

**Bản chất.** Callback là policy boundary để quyết định attempt tiếp theo dựa trên exception, response và request. Đây là nơi phân biệt transport failure với provider business response.

**Khi dùng.** Giữ callback thuần quyết định, không thực hiện side effect hoặc query DB nặng. Với 429, đọc `Retry-After` nếu provider hỗ trợ; với 5xx, giới hạn attempt và chuyển failure sang queue/reconciliation.

> [!WARNING]
> Callback retry phải quan sát cả exception và response. Một response 409 có thể là duplicate đã xử lý thành công, không nên coi như lỗi để retry vô hạn.

## Xử lý response và unknown outcome

#### `throw()`

```php
$response = Http::timeout(3)
    ->throw()
    ->get($endpoint);

$data = $response->json();
// Output: response 4xx/5xx chuyển thành RequestException; response 2xx tiếp tục được đọc.
```

**Bản chất.** `throw()` biến HTTP failure thành exception sau khi request hoàn tất. Nó không biến timeout/connection failure thành một HTTP response và không phân loại business error trong body JSON.

**Khi dùng.** Dùng ở service boundary khi caller muốn flow exception rõ ràng. Bắt exception ở lớp có đủ context để quyết định retry, fallback hoặc mark unknown; không bắt rồi trả `null` làm mất nguyên nhân.

> [!NOTE]
> `throw()` phù hợp với flow fail-fast, còn policy retry nên đặt trước hoặc ở lớp orchestration. Test riêng `4xx`, `5xx`, `ConnectionException` và response 2xx có body lỗi nghiệp vụ.

#### `onError()`

```php
$response = Http::onError(function ($response) use ($requestId): void {
    logger()->warning('provider_http_error', [
        'request_id' => $requestId,
        'status' => $response->status(),
    ]);
})->get($endpoint);

// Output: callback chạy khi response không thành công; response vẫn được trả để caller quyết định bước tiếp theo.
```

**Bản chất.** `onError()` là hook quan sát response failure; nó không tự retry, không tự throw và không được coi là recovery policy.

**Khi dùng.** Dùng để ghi metric/correlation ID đã redacted hoặc thêm telemetry. Không ghi bearer token, request body chứa PII hay toàn bộ response secret vào log; không để callback làm thay đổi business state trước khi caller phân loại lỗi.

> [!WARNING]
> Nếu callback increment counter nghiệp vụ hoặc cập nhật order, cùng một response lỗi có thể tạo side effect lặp khi caller retry; callback chỉ nên quan sát và phát metric có khóa dedupe.

#### `withToken()`

```php
$response = Http::withToken($accessToken)
    ->acceptJson()
    ->get($endpoint);

// Output: request có Authorization: Bearer ...; token hết hạn vẫn có thể trả 401.
```

**Bản chất.** `withToken()` chỉ thêm bearer credential vào request. Nó không quản lý refresh token, scope, audience, clock skew hoặc retry 401.

**Khi dùng.** Dùng token ngắn hạn đã được resolve ở auth boundary. Nếu retry sau refresh, phải bảo đảm chỉ một flow refresh token hợp lệ và không retry vô hạn khi provider tiếp tục trả 401.

> [!IMPORTANT]
> Không đưa token vào URL, exception message hoặc log request. Với 401, phân biệt token hết hạn với thiếu scope; refresh token không sửa được lỗi authorization cố định.

#### `Http::pool()`

```php
$responses = Http::pool(function (Pool $pool) use ($urls) {
    return collect($urls)
        ->map(fn (string $url) => $pool->as($url)->timeout(2)->get($url))
        ->all();
});

// Output: nhiều request chạy song song; từng response có thể thành công/thất bại độc lập.
```

**Bản chất.** Pool tăng throughput bằng concurrency, nhưng tổng số request đồng thời có thể vượt capacity của provider hoặc connection pool của app.

**Khi dùng.** Giới hạn kích thước pool, đặt timeout từng request, xử lý partial failure và giữ thứ tự/identity bằng key. Không dùng pool để biến nhiều mutation độc lập thành một transaction phân tán.

> [!WARNING]
> Khi kiểm tra, với pool gồm `n` URL, downstream phải thấy tối đa `n` request đồng thời trong một batch; một response lỗi không được làm mất kết quả của các key khác hoặc khiến toàn batch bị coi là atomic.

## Ví dụ trọng tâm

```php
$idempotencyKey = (string) Str::uuid();

try {
    $response = Http::connectTimeout(2)
        ->timeout(5)
        ->withToken($token)
        ->withHeaders(['Idempotency-Key' => $idempotencyKey])
        ->retry([250, 750], function ($exception, $request) {
            return $exception instanceof ConnectionException
                || ($exception instanceof RequestException
                    && ($exception->response->status() === 429
                        || $exception->response->serverError()));
        }, throw: false)
        ->post($endpoint, $payload);

    if ($response->successful()) {
        return $response->json();
    }

    if ($response->status() === 409) {
        return $provider->lookupByIdempotencyKey($idempotencyKey);
    }

    throw new ProviderRequestFailed($response->status());
} catch (ConnectionException $exception) {
    $reconciliation->schedule($idempotencyKey, $exception->getMessage());
    throw $exception;
}
// Output: retry có điều kiện; timeout/transport được đánh dấu unknown thay vì tự coi là failed.
```

Flow này chỉ an toàn nếu provider thực sự hỗ trợ idempotency key hoặc endpoint lookup tương ứng. Nếu không có, mutation sau timeout phải đi qua reconciliation hoặc business-specific dedupe, không thể được “sửa” bằng cách tăng retry.

## So sánh API gần nghĩa

| API/chiến lược | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| `connectTimeout()` | Provider không reachable | Chỉ giới hạn connect phase |
| `timeout()` | Provider xử lý quá lâu | Chỉ giới hạn một attempt |
| `retry()` | Lỗi transient hoặc operation idempotent | Có thể nhân side effect và kéo dài deadline |
| `throw()` | Caller cần exception flow | Không xử lý transport unknown outcome |
| `onError()` | Telemetry cho HTTP failure | Không retry, không recovery |
| `Http::pool()` | Nhiều read độc lập cần song song | Không phải transaction/distributed commit |
| Circuit breaker | Provider đang unhealthy | Không phải primitive tự động của HTTP Client |

## Lưu ý khi sử dụng

> [!WARNING]
> Timeout, retry, circuit breaker, bulkhead và compensation là các lớp khác nhau. Có retry không có nghĩa đã có resilience hoàn chỉnh.

> [!NOTE]
> Fake HTTP chỉ chứng minh request/response orchestration. Nó không chứng minh DNS, TLS, connection pool, provider latency, rate limit hoặc unknown outcome.

- Phân biệt request timeout, connection exception, 429/5xx và business error trong response body.
- Đặt tổng deadline ở caller/queue layer; không để HTTP retry vượt visibility timeout của job.
- Mutation cần idempotency key, dedupe record hoặc reconciliation path.
- Redact token, authorization header, PII và payload nhạy cảm trong log/telemetry.
- Circuit breaker/bulkhead cần state, metric và policy riêng; không giả định Laravel HTTP Client tự cung cấp chúng.

## Tham khảo

- [Tài liệu Laravel 13 — HTTP Client](https://laravel.com/docs/13.x/http-client)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
