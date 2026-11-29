# HTTP Client và HTTP Response

> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · Ví dụ chưa chạy trong ứng dụng của repo. HTTP Client là wrapper quanh Guzzle; không nhầm với Request nhận vào.

## Outgoing HTTP: xây `PendingRequest`

| API | Object | Kết quả | Ghi chú |
| --- | --- | --- | --- |
| `Http::baseUrl($url)` | Facade/PendingRequest | Cấu hình base URL | Dùng adapter riêng theo provider; xác minh slash/path join |
| `acceptJson()` / `asJson()` | PendingRequest | Header Accept/Content-Type tương ứng | Accept là response mong muốn; content type mô tả body gửi đi |
| `withToken($token)` | PendingRequest | Authorization Bearer header | Không log token; lấy từ secret store/credential provider |
| `withHeaders($headers)` | PendingRequest | PendingRequest mới/cấu hình | Không chia sẻ credential giữa tenant/request |
| `timeout($seconds)` | PendingRequest | Giới hạn tổng chờ response | Timeout ném `ConnectionException`; chọn theo deadline nghiệp vụ |
| `connectTimeout($seconds)` | PendingRequest | Giới hạn bắt tay kết nối | Khác timeout tổng; cần cân nhắc proxy/DNS |
| `retry($times, $sleep, $when, $throw)` | PendingRequest | Response hoặc exception sau retry | POST không an toàn có thể bị lặp; chỉ retry khi idempotent/key phù hợp |
| `withOptions($options)` | PendingRequest | Truyền Guzzle options | Coupling tới transport; whitelist options, không để client tự cấu hình tùy ý |
| `withBody($body, $contentType)` | PendingRequest | Gửi raw body | Dùng cho protocol cụ thể; tự đảm bảo encoding/content type |
| `attach($name, $contents, $filename, $headers)` | PendingRequest | Multipart upload | Ưu tiên stream file lớn; đóng stream đúng vòng đời |
| `withUrlParameters($params)` / `withQueryParameters($params)` | PendingRequest | Mở rộng URI template/thêm query parameters | Chỉ nhận host/path từ cấu hình tin cậy; allowlist identifier động |
| `withRequestMiddleware()` / `withResponseMiddleware()` | PendingRequest | Middleware Guzzle theo request | Middleware nhận PSR-7 object; giữ side effect nhỏ và thứ tự rõ |
| `globalOptions()` / global middleware | HTTP Factory | Mặc định cho mọi outbound request | Đăng ký lúc boot; tránh gắn token/tenant mutable toàn cục |
| `Http::macro()` | HTTP Factory | Tạo builder theo provider | Chỉ gom cấu hình lặp; không giấu retry/idempotency policy quan trọng |
| `pool($callback, concurrency: n)` | Facade | Mảng responses/connection exceptions | Concurrent outbound calls; pool không chain được các cấu hình PendingRequest chung |
| `batch($callback)` (Laravel 13) | Facade → Batch | Results + callback theo vòng đời | Hợp với fan-out cần progress/failure/completion hooks; gọi `send()` một lần |

```php
use Illuminate\Support\Facades\Http;

$response = Http::baseUrl(config('services.billing.url'))
    ->acceptJson()
    ->withToken($token)
    ->connectTimeout(2)
    ->timeout(5)
    ->withHeaders(['Idempotency-Key' => $operationId])
    ->post('/charges', $payload);

if ($response->successful()) {
    return $response->json('data.id');
}

return $this->mapProviderFailure($response->status(), $response->json());
```

Laravel HTTP Client **không tự ném exception chỉ vì status 4xx/5xx**. Kiểm tra status hoặc gọi `throw()` nếu boundary muốn exception. Lỗi connection/timeout là exception riêng.

## URI templates và query parameters

```php
$response = Http::withUrlParameters([
    'endpoint' => config('services.docs.base_url'),
    'version' => '13.x',
    'topic' => 'http-client',
])->get('{+endpoint}/docs/{version}/{topic}');

$response = Http::withQueryParameters([
    'page' => 2,
    'include' => 'author',
])->get($trustedApiUrl);
```

URI template tuân theo RFC 6570; `{+endpoint}` là reserved expansion nên giữ nhiều ký tự của URI. Không cho input client quyết định scheme/host hoặc mở rộng thành URL tùy ý—đó có thể thành SSRF. Với path/query động, validate type/format và allowlist field; query builder hỗ trợ encode nhưng không quyết định API authorization hay filter policy.

Kiểm tra cả redirect chain: host ban đầu hợp lệ vẫn có thể trả `Location` tới host khác hoặc địa chỉ nội bộ. Với endpoint nhận URL bên ngoài, tắt auto-follow (`withOptions(['allow_redirects' => false])`) hoặc dùng redirect policy kiểm tra lại scheme/host/IP ở từng hop; chỉ allowlist hostname ban đầu là chưa đủ.

## Middleware, defaults và macro của HTTP factory

Middleware theo request dùng khi một integration cần signing, correlation header hoặc biến đổi response riêng. Đăng ký `globalRequestMiddleware`, `globalResponseMiddleware` và `globalOptions` trong provider `boot()` khi đó thực sự là chính sách chung cho mọi outbound call:

```php
// AppServiceProvider::boot()
Http::globalRequestMiddleware(fn ($request) => $request->withHeader(
    'User-Agent', config('app.name').'/'.config('app.version')
));

Http::globalOptions(['allow_redirects' => false]);

Http::macro('billing', fn () => Http::baseUrl(config('services.billing.url'))
    ->acceptJson()
    ->connectTimeout(2)
    ->timeout(5));
```

Macro giúp chuẩn hóa builder (`Http::billing()->post(...)`), nhưng nên để retry, idempotency key và lỗi domain lộ rõ ở call site/service. Global options/middleware ảnh hưởng cả provider khác; không đặt Bearer token, locale hoặc tenant hiện hành vào global mutable state. Redirect policy là quyết định bảo mật/compatibility riêng; tắt redirect toàn cục có thể phá OAuth/provider flows nên chỉ cấu hình khi phù hợp toàn ứng dụng.

Laravel phát `RequestSending`, `ResponseReceived` và `ConnectionFailed` events. Dùng listener để ghi metric/trace nhẹ theo host allowlist, method, status và correlation; nếu cần duration thì tự đo giữa event gửi/nhận hoặc dùng middleware/instrumentation phù hợp. Đừng log Authorization, full query string, body hay PII. `ResponseReceived` không đồng nghĩa response 2xx—vẫn kiểm tra status; `ConnectionFailed` không có HTTP response để lấy status. Với quan sát sâu hơn, ưu tiên instrumentation có sampling thay vì listener đồng bộ tốn I/O trên mọi request.

## Retry có ý nghĩa nghiệp vụ

`retry(3, 100)` có nghĩa tối đa ba lần thử theo API hiện hành; tham số sleep có thể là số milliseconds hoặc callback/array. Có thể truyền callback quyết định lỗi nào retry. `RequestException` có thể được ném sau khi hết retry; lỗi connection vẫn có thể ném dù tắt throw của retry.

Trước khi bật retry:

1. Xác định method/operation có idempotent không; POST charge cần cùng provider idempotency key ổn định qua các attempt.
2. Phân biệt lỗi transient (429/5xx/connection) với permanent (validation/authorization).
3. Giới hạn tổng deadline: timeout mỗi attempt × attempts + backoff phải nhỏ hơn deadline của request/job.
4. Xử lý `Retry-After`/rate limit nếu provider yêu cầu; thêm jitter/backoff phù hợp.
5. Ghi metric attempts/status/latency nhưng không log token, body nhạy cảm hoặc full URL có credential.

Không retry không điều kiện trong `Http::retry` nếu action không có idempotency semantics.

### Phân loại failure trước khi map sang domain

| Kết quả | API kiểm tra | Cách xử lý thường gặp |
| --- | --- | --- |
| 2xx nhưng JSON thiếu field | `successful()` + schema/`json('data.id')` | Provider contract lỗi; không mặc định payload hợp lệ |
| 4xx validation/auth | `clientError()`, `status()`, `json()` | Không retry; map lỗi an toàn hoặc mở circuit theo policy |
| 429 | `status()`, `header('Retry-After')` | Tôn trọng quota/backoff; giới hạn deadline tổng |
| 5xx | `serverError()` | Retry chỉ với operation idempotent; ghi metric provider |
| DNS/connect/timeout | `ConnectionException` | Không có Response; phân loại network failure riêng |

```php
try {
    $data = $response->throw()->json();
} catch (\Illuminate\Http\Client\RequestException $exception) {
    // Có Response; map status/body đã sanitize sang lỗi nội bộ.
    reportProviderFailure($exception->response->status());
} catch (\Illuminate\Http\Client\ConnectionException $exception) {
    // Không có HTTP response; đây là lỗi transport.
    reportProviderTimeout();
}
```

Giữ response body đầy đủ trong log có thể làm lộ dữ liệu nhạy cảm; chỉ giữ status, correlation ID và fingerprint đã lọc.

## Đọc `Illuminate\Http\Client\Response`

| API | Ý nghĩa |
| --- | --- |
| `status()`, `successful()`, `ok()`, `created()` | Kiểm tra mã/trạng thái HTTP |
| `clientError()`, `serverError()`, `failed()` | Phân loại response lỗi |
| `json($key = null)` | Decode JSON; dữ liệu không hợp lệ/null cần xử lý |
| `body()`, `object()`, `collect()` | Lấy body dưới dạng string/object/Collection tùy payload |
| `header($name)` / `headers()` | Đọc response headers |
| `throw()` / `throwIf(...)` / `throwUnlessStatus(...)` | Ném `RequestException` theo status/điều kiện |
| `onError($callback)` | Chạy callback khi response failed; không thay mapping domain error |
| `toException()` | Tạo exception tương ứng khi response lỗi |

`throw()` giữ response trong exception để boundary đọc status/body; chỉ expose phần lỗi đã sanitize cho client nội bộ. Không gọi `json()` rồi giả định provider luôn trả đúng schema.

## Pooled/concurrent requests

```php
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

$responses = Http::pool(fn (Pool $pool) => [
    $pool->as('profile')->timeout(3)->get($profileUrl),
    $pool->as('limits')->timeout(3)->get($limitsUrl),
], concurrency: 2);
```

Mỗi phần tử có thể là `Response` hoặc `ConnectionException`. Pooled calls không tự có all-or-nothing semantics; nếu một dependency fail, quyết định fallback/degrade theo use case. Không dùng concurrency vô hạn hoặc pool size không phù hợp quota.

### `Http::batch()`: callback theo vòng đời fan-out

Khi chỉ cần thu tất cả response, `pool()` thường ngắn gọn hơn. `batch()` phù hợp khi cần theo dõi từng response thành công, kết quả tổng, lỗi hoặc thời điểm bắt đầu/kết thúc:

```php
use Illuminate\Http\Client\Batch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

$results = Http::batch(fn (Batch $batch) => [
    $batch->as('profile')->timeout(3)->get($profileUrl),
    $batch->as('limits')->timeout(3)->get($limitsUrl),
])
    ->concurrency(2)
    ->progress(function (Batch $batch, int|string $key, Response $response): void {
        // Chỉ metric/log đã lọc; không ghi raw body hay credential.
    })
    ->catch(function (
        Batch $batch,
        int|string $key,
        Response|RequestException|ConnectionException $failure,
    ): void {
        // Gắn lỗi với key để áp dụng fallback theo dependency.
    })
    ->finally(function (Batch $batch, array $results): void {
        // Cleanup/telemetry best-effort, không thực hiện side effect nghiệp vụ.
    })
    ->send();
```

`then()` là hook khi toàn bộ requests hoàn tất thành công; `catch()` nhận failure theo key, còn `finally()` chạy khi batch kết thúc. Trong callback có thể đọc `$batch->totalRequests`, `$batch->pendingRequests`, `$batch->failedRequests`, `processedRequests()`, `finished()` và `hasFailures()` để phát metric. Đặt `concurrency()` theo quota và tổng deadline, không chỉ theo số request. Sau khi `send()` bắt đầu, không thể thêm request vào batch; tạo batch mới khi cần chạy tập request khác. Laravel HTTP Client mặc định không ném exception chỉ vì status 4xx/5xx, nên kiểm tra `Response::failed()` hoặc chọn `throw()` ở boundary phù hợp. Batch không rollback request đã chạy nếu request khác thất bại, không chia sẻ transaction và không đảm bảo durability; dùng queue/workflow có lưu trạng thái nếu cần resume/retry bền vững.

Nếu chỉ cần chạy outbound calls sau khi trả HTTP response, `defer()` hoãn thực thi batch:

```php
Http::batch(fn (Batch $batch) => [
    $batch->post($auditEndpoint, $event),
])->then(fn (Batch $batch, array $results) => reportBatchResult($results))
  ->defer();
```

`defer()` vẫn phụ thuộc process hiện tại; deploy/crash/termination có thể làm công việc chưa chạy. Dùng cho best-effort call ngắn, còn side effect cần retry/recovery phải đi qua queue/outbox. Không dùng defer để trì hoãn charge, gửi receipt bắt buộc hoặc commit một phần của workflow.

## `Http::fake()` và chặn network ngoài ý muốn

```php
Http::preventStrayRequests();
Http::fake([
    'billing.example.test/*' => Http::response(['data' => ['id' => 'ch_1']], 201),
]);

$response = Http::post('https://billing.example.test/charges', ['amount' => 500]);

Http::assertSent(fn (\Illuminate\Http\Client\Request $request) =>
    $request->url() === 'https://billing.example.test/charges'
    && $request['amount'] === 500
);
```

`Http::fake()` với pattern chưa match có thể vẫn gửi request thật nếu không có wildcard fallback hoặc `preventStrayRequests()`. Trong test suite, chặn stray requests giúp test không gọi nhà cung cấp thật ngoài ý muốn. Assertion request cũng nên kiểm tra header idempotency/timeout path khi đó là contract.

### Response sequence để mô phỏng retry

```php
Http::preventStrayRequests();
Http::fake([
    'billing.example.test/*' => Http::sequence()
        ->push(['error' => 'temporary'], 503)
        ->push(['data' => ['id' => 'ch_1']], 201),
]);

$response = Http::retry(2, 0)->post(
    'https://billing.example.test/charges',
    ['amount' => 500],
);

Http::assertSentCount(2);
$pairs = Http::recorded();
[$firstRequest, $firstResponse] = $pairs[0];
[$secondRequest, $secondResponse] = $pairs[1];
```

`Http::sequence()` lần lượt trả các response đã khai báo; khi cạn sequence, request tiếp theo ném exception trừ khi đặt `whenEmpty()`. Trong test retry, để sequence cạn có chủ ý hoặc assert sent count để phát hiện retry quá số lần; `whenEmpty(Http::response())` chỉ nên dùng khi response mặc định là hành vi mong muốn. `Http::recorded()` trả collection các cặp `[Request, Response]`, hoặc nhận callback để lọc cặp; đây là dữ liệu test, không phải production audit log. Response 503 tự nó không làm Laravel HTTP Client retry nếu chưa bật `retry()` và điều kiện retry phù hợp.

## Response trả cho client

| API | Dùng khi | Lưu ý |
| --- | --- | --- |
| `response()->json($data, $status, $headers)` | JSON API | Chuẩn hóa schema/resource; không trả raw model có hidden policy khó kiểm soát |
| `response()->noContent()` | Thành công không có body | Thường 204; không gửi JSON body cùng status này |
| `response()->redirectToRoute(...)` | Redirect tới named route | Dùng route nội bộ; tránh open redirect |
| `response()->download($path, $name, $headers)` | File tồn tại trên filesystem server | Authorization trước khi phát response; filename cần tương thích client |
| `response()->file($path, $headers)` | Hiển thị file inline như ảnh/PDF | Dùng absolute path tin cậy; authorization và `Content-Type`/cache policy rõ |
| `response()->streamDownload($callback, $name)` | Sinh file khi truyền | Callback có thể chạy khi response được gửi; handle lỗi/stream và không giữ cả file trong memory |
| `response()->streamJson($data)` | Stream JSON lớn | Client phải đọc streaming; kiểm tra semantics partial response nếu stream lỗi giữa chừng |
| `response()->markdown($markdown)` (Laravel 13) | Trả `text/markdown` cùng status/headers tùy chọn | Không render HTML hoặc sanitize nội dung Markdown tự động |
| `$request->wantsMarkdown()` (Laravel 13) | Kiểm tra client ưu tiên Markdown theo Accept | Content negotiation không được quyết định quyền truy cập |
| `cache.headers:...;etag` middleware | Áp Cache-Control/ETag cho route group | Chỉ dùng `public` cho representation không phụ thuộc user/tenant/credential |
| `response()->withHeaders([...])` | Gắn nhiều headers | Tránh header injection từ dữ liệu client |
| `withoutHeader($name)` | Xóa header khỏi response | Không dùng thay cấu hình bảo mật server/proxy |

Tên file cho `download()` cần ASCII theo Symfony HttpFoundation; không truyền nguyên filename do client gửi. Chọn tên từ dữ liệu đã validate hoặc map server-side và đặt `Content-Disposition`/content type phù hợp. `response()->file()` hiển thị nội tuyến nên chỉ dùng với file được phép mở trong browser; với upload user-controlled, ưu tiên private storage, authorize trước khi resolve path và cân nhắc `Content-Disposition: attachment`/`nosniff` để giảm browser render nội dung không tin cậy.

### Cache policy và ETag cho response

`cache.headers` middleware có thể gắn Cache-Control và `etag` cho nhóm route. Ví dụ chỉ áp cho nội dung công khai, ít thay đổi:

```php
Route::middleware('cache.headers:public;max_age=30;s_maxage=300;stale_while_revalidate=600;etag')
    ->group(function (): void {
        Route::get('/legal/privacy', PrivacyController::class);
        Route::get('/legal/terms', TermsController::class);
    });
```

`etag` tạo validator từ nội dung response; Cache-Control vẫn phải khớp độ nhạy và cách thay đổi dữ liệu. Không gắn `public`/shared cache cho response phụ thuộc user, tenant, cookie hoặc Authorization header nếu chưa thiết kế `private`/`Vary`/invalidation chính xác. Không đặt cache middleware công khai lên route token, profile riêng, HTML có session hoặc streamed response chỉ vì muốn giảm tải; với dữ liệu nhạy cảm cân nhắc `private, no-store` theo threat model.

Với `streamDownload()`/`streamJson()`, lỗi xảy ra sau khi headers hoặc bytes đã gửi không thể đổi thành response JSON lỗi mới; thiết kế format có thể phát hiện partial output (NDJSON/event stream khi phù hợp), logging/cancellation và timeout cho consumer. Nginx/CDN/compression middleware có thể buffer output, nên xác minh cấu hình end-to-end thay vì suy ra streaming chỉ từ API Laravel.

## Tài liệu tham khảo

- [HTTP Client](https://laravel.com/docs/13.x/http-client) · [HTTP Responses](https://laravel.com/docs/13.x/responses) · [Requests](https://laravel.com/docs/13.x/requests)
- [URI Templates](https://laravel.com/docs/13.x/http-client#uri-templates) · [Guzzle Middleware](https://laravel.com/docs/13.x/http-client#guzzle-middleware) · [Macros](https://laravel.com/docs/13.x/http-client#macros) · [HTTP Client Events](https://laravel.com/docs/13.x/http-client#events)
- [HTTP request batching](https://laravel.com/docs/13.x/http-client#request-batching)
- [HTTP Responses: cache control middleware](https://laravel.com/framework/docs/13.x/responses#cache-control-middleware)
- [Deferred HTTP batches](https://laravel.com/docs/13.x/http-client#deferring-batches)
- [Response sequences và recorded requests](https://laravel.com/docs/13.x/http-client#faking-response-sequences)
- Mã nguồn: `Illuminate\Http\Client\PendingRequest`, `Response`, `Factory`, `Illuminate\Routing\ResponseFactory`.
