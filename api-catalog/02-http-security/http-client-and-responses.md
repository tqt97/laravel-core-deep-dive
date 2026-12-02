# HTTP Client và HTTP Response


> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải phân biệt transport failure, HTTP status, retry safety, response representation và outbound side effect trước khi chọn API.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Outgoing HTTP: xây `PendingRequest`](#outgoing-http-xay-pendingrequest)
- [URI templates và query parameters](#uri-templates-va-query-parameters)
- [Middleware, defaults và macro của HTTP factory](#middleware-defaults-va-macro-cua-http-factory)
- [Retry có ý nghĩa nghiệp vụ](#retry-co-y-nghia-nghiep-vu)
- [Đọc `Illuminate\Http\Client\Response`](#doc-illuminatehttpclientresponse)
- [Pooled/concurrent requests](#pooledconcurrent-requests)
- [`Http::fake()` và chặn network ngoài ý muốn](#httpfake-va-chan-network-ngoai-y-muon)
- [Response trả cho client](#response-tra-cho-client)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Http::baseUrl()` / `PendingRequest` | Tạo request builder theo provider | Tách adapter/provider config; không chia sẻ mutable credential giữa request |
| `acceptJson()` / `asJson()` | Khai báo response muốn nhận và body gửi đi | `Accept` khác `Content-Type` |
| `timeout()` / `connectTimeout()` | Đặt deadline tổng và deadline kết nối | Timeout không tự giải quyết retry/idempotency |
| `retry()` / `throw()` | Retry có policy và chuyển HTTP failure thành exception | 4xx/5xx không tự throw; POST cần idempotency |
| `pool()` / `batch()` | Fan-out outbound calls | Cần concurrency/deadline/backpressure và partial failure policy |
| `Http::fake()` | Fake outbound network trong test | Thêm fallback prevent stray request để không gọi network thật |
| `Response::status()` / `successful()` | Phân loại HTTP result | Chọn predicate theo contract provider |
| `Response::json()` / `header()` | Đọc body/header | Validate schema trước khi dùng field quan trọng |
| `response()->json()` / `streamJson()` | Trả JSON từ ứng dụng | Đặt status/header/cache policy rõ |

## Outgoing HTTP: xây `PendingRequest`

#### `PendingRequest`

```php
use Illuminate\Support\Facades\Http;

$request = Http::baseUrl('https://billing.example.test')
    ->acceptJson()
    ->timeout(5);
$response = $request->get('/invoices/42');
// Output: PendingRequest giữ cấu hình; request chỉ chạy khi get() được gọi.
```

**Bản chất.** `PendingRequest` là builder giữ cấu hình cho outbound call; nó chưa phải network operation và không đại diện cho response thành công.

**Khi dùng.** Dùng để gom base URL, auth, timeout và headers của một integration; tạo instance mới khi credential hoặc tenant thay đổi.

> [!NOTE]
> `PendingRequest` chưa tạo network call nên unit test builder chỉ chứng minh cấu hình được ghép. Phải assert request ở terminal call/fake hoặc integration boundary để biết URL, header, timeout và retry thực sự đi ra như contract.

#### `Http::baseUrl($url)`

```php
use Illuminate\Support\Facades\Http;

$billing = Http::baseUrl('https://billing.example.test');
$response = $billing->get('/invoices/42');
// Output: relative URI được resolve dưới billing base URL.
```

**Bản chất.** `baseUrl()` tạo default URL cho PendingRequest; nó không validate endpoint, DNS, TLS hay provider contract.

**Khi dùng.** Dùng cho integration có host ổn định; không nối URL từ input user và không dùng base URL để bỏ qua outbound allowlist.


> [!NOTE]
> Test cả base URL có/không có trailing slash và path absolute/relative vì cách join có thể đổi endpoint cuối. Ở môi trường thật, xác minh DNS/TLS/proxy và allowlist host; `baseUrl()` không kiểm tra provider route.

#### `acceptJson()`

```php
$response = Http::acceptJson()->get($endpoint);
// Output: request gửi Accept: application/json; request body không bị đổi.
```

**Bản chất.** `acceptJson()` chỉ đặt `Accept: application/json`; nó không serialize request body và không ép response hợp lệ là JSON.

**Khi dùng.** Dùng khi provider có content negotiation rõ; vẫn kiểm tra status/content-type trước khi gọi `json()`.

> [!NOTE]
> Test provider trả JSON, HTML lỗi và `Content-Type` sai để bảo đảm caller không gọi `json()` mù quáng. `acceptJson()` chỉ đặt `Accept`; muốn encode request body JSON phải dùng `asJson()` và vẫn cần validate response schema.

#### `asJson()`

```php
$response = Http::asJson()->post($endpoint, ['amount' => 500]);
// Output: payload được encode JSON và Content-Type là application/json.
```

**Bản chất.** `asJson()` định dạng request body; nó không biến 4xx/5xx thành exception và không đảm bảo schema response.

**Khi dùng.** Dùng cho provider nhận JSON; không dùng khi endpoint yêu cầu multipart/form-data hoặc stream upload.

> [!NOTE]
> Snapshot payload cho null, backed enum, timezone/date và numeric precision; cùng một PHP value có thể tạo JSON khác contract provider mong đợi. Assert cả `Content-Type` và body bytes/shape ở fake hoặc sandbox, không chỉ assert request đã được gửi.

#### `withToken($token)`

```php
$response = Http::withToken($token)->get($endpoint);
// Output: Bearer token nằm trong Authorization header, không nằm trên query string.
```

**Bản chất.** `withToken()` gắn bearer token vào request header; nó không refresh token, kiểm tra audience hay redact token trong log.

**Khi dùng.** Dùng cho integration bearer auth; quản lý expiry/rotation ở credential layer và không đưa token vào query string.

> [!NOTE]
> Token phải được cấp ở outbound adapter boundary và bị redact trước mọi log/trace. Tạo test capture cho request để xác nhận `Authorization` không xuất hiện trong log, exception message hoặc retry metadata; thử cả timeout và HTTP 4xx/5xx vì các nhánh lỗi thường được ghi lại khác nhau.

#### `withHeaders($headers)`

```php
$response = Http::withHeaders(['Idempotency-Key' => $operationId])->post($endpoint, $payload);
// Output: custom header được gửi cùng request; token/log policy vẫn do caller kiểm soát.
```

**Bản chất.** `withHeaders($headers)` hợp nhất header vào outbound request; nó không mã hóa, refresh hoặc tự redact secret. Header do client gửi không được copy nguyên trạng.

**Khi dùng.** Dùng cho correlation ID, idempotency key hoặc content negotiation do application kiểm soát.

> [!NOTE]
> Assert header cuối cùng sau khi middleware và retry đã chạy: header trùng tên có thể bị replace, còn header nhạy cảm có thể bị chuyển sang provider ngoài ý muốn. Không copy toàn bộ `$request->headers` vào outbound call; chỉ allowlist correlation ID, idempotency key và content-negotiation header do application sinh.

#### `timeout($seconds)`

```php
$response = Http::timeout(3)->get($endpoint);
// Output: request fail khi vượt tổng thời gian 3 giây; side effect provider vẫn cần reconciliation.
```

**Bản chất.** `timeout($seconds)` đặt tổng budget chờ outbound response; timeout không chứng minh provider chưa nhận side effect và không tự tạo retry policy.

**Khi dùng.** Dùng để đặt tổng latency budget; quyết định fallback rõ khi vượt budget.

> [!NOTE]
> Khi timeout xảy ra, phân biệt `ConnectionException` trước khi kết nối với timeout sau khi provider có thể đã nhận request. Test tổng deadline nhỏ hơn deadline của job/controller và kiểm tra reconciliation hoặc idempotency key; `timeout()` chỉ dừng chờ ở caller, không hủy side effect đã chạy bên provider.

#### `connectTimeout($seconds)`

```php
$response = Http::connectTimeout(1)->timeout(5)->get($endpoint);
// Output: connect fail nhanh trong 1 giây, còn tổng response budget là 5 giây.
```

**Bản chất.** `connectTimeout($seconds)` chỉ giới hạn giai đoạn mở kết nối; request có thể connect thành công nhưng vẫn treo khi đọc body, nên cần đặt cả `timeout()`.

**Khi dùng.** Dùng để fail nhanh khi DNS/TCP/TLS không thiết lập được; kết hợp timeout tổng.



> [!NOTE]
> Test DNS/TCP/TLS failure riêng với server connect được nhưng trả body chậm. `connectTimeout()` chỉ giới hạn handshake; đặt thêm `timeout()` để request không treo ở read phase và map `ConnectionException` theo deadline job.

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

#### `withOptions($options)`

```php
$response = Http::withOptions([
    'allow_redirects' => false,
    'http_errors' => false,
])->get($trustedEndpoint);
// Output: Guzzle nhận transport options do server cấu hình; redirect ngoài policy không tự được follow.
```

**Bản chất.** `withOptions()` truyền option xuống Guzzle cho một `PendingRequest`; nó mở rộng khả năng transport nhưng cũng kéo contract của adapter về implementation cụ thể. Option không tự validate host, scheme, proxy hoặc redirect target.

**Khi dùng.** Dùng cho option cần thiết của integration như redirect policy hoặc TLS/proxy setting đã được cấu hình server-side. Không nhận nguyên mảng option từ request client và không dùng nó để thay authorization/SSRF allowlist.

> [!NOTE]
> Test redirect chain, option xung đột với middleware và behavior khi provider trả 4xx/5xx. Một `allow_redirects` đúng ở request đầu vẫn không chứng minh hop tiếp theo an toàn nếu policy không kiểm tra lại host/scheme/IP.

#### `withBody($body, $contentType)`

```php
$response = Http::withBody($xml, 'application/xml')->post($endpoint);
// Output: raw bytes của $xml được gửi với Content-Type application/xml; Laravel không serialize hay validate schema.
```

**Bản chất.** `withBody()` gửi raw body theo content type caller cung cấp; khác `asJson()` ở chỗ caller chịu trách nhiệm encoding, charset, canonicalization và schema của payload.

**Khi dùng.** Dùng cho XML, signed payload hoặc protocol không khớp JSON/form-data. Không nối raw body từ input chưa giới hạn kích thước và không dùng `withBody()` để né validation/schema contract.

> [!NOTE]
> Assert đúng bytes, `Content-Type`/charset và signature input ở fake hoặc sandbox. Payload hợp lệ về cú pháp nhưng sai schema vẫn có thể tạo side effect provider, nên phải map response/failure theo contract riêng.

#### `attach($name, $contents, $filename, $headers)`

```php
$stream = fopen($privatePath, 'rb');

try {
    $response = Http::attach('document', $stream, 'document.pdf', [
        'Content-Type' => 'application/pdf',
    ])->post($endpoint, ['case_id' => $caseId]);
} finally {
    fclose($stream);
}
// Output: multipart request gửi file theo stream; file path không xuất hiện trong request payload.
```

**Bản chất.** `attach()` tạo multipart part từ string hoặc resource; nó không kiểm tra ownership, MIME thật, kích thước hay virus của file. Resource và lifecycle đóng stream thuộc caller.

**Khi dùng.** Dùng cho upload multipart, ưu tiên stream với file lớn và filename do server allowlist/canonicalize. Validate/quarantine file trước khi gửi; không cho client quyết định local path hoặc header tùy ý.

> [!WARNING]
> Test stream lỗi giữa chừng, file vượt giới hạn, filename chứa path traversal và provider trả 4xx sau khi đã nhận một phần body. Upload retry chỉ an toàn khi provider có idempotency/reconciliation; multipart không tự tạo guarantee “chưa có file nào được tạo”.

Laravel HTTP Client **không tự ném exception chỉ vì status 4xx/5xx**. Kiểm tra status hoặc gọi `throw()` nếu boundary muốn exception. Lỗi connection/timeout là exception riêng.

## Middleware, defaults và macro của HTTP factory

#### `boot()`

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
// Output: mọi outbound request nhận User-Agent/global options theo policy đã đăng ký trong provider boot.
```

**Bản chất.** `boot()` chạy khi application/provider bootstrap và là nơi đăng ký factory policy hoặc macro bất biến. Nó không phải request boundary; không resolve tenant, token hay thực hiện outbound side effect trong `boot()`.

**Khi dùng.** Dùng `boot()` để đăng ký global middleware/options hoặc macro dùng chung. Policy theo request, credential và idempotency vẫn phải được gắn ở `PendingRequest` hoặc service adapter.

> [!NOTE]
> Test một provider khác sau khi boot để phát hiện middleware/header bị áp nhầm toàn cục. Provider boot chỉ đăng ký cấu hình bất biến; tenant, token và correlation ID phải được gắn theo từng `PendingRequest`, không lưu trong singleton mutable.

#### `Http::macro()`

```php
Http::macro('billing', fn () => Http::baseUrl(config('services.billing.url'))
    ->acceptJson()
    ->connectTimeout(2)
    ->timeout(5));

$response = Http::billing()->withToken($token)->get('/accounts/'.$accountId);

// Output: macro tạo PendingRequest mới cho mỗi call; không giữ token mutable trong macro.
```

**Bản chất.** `Http::macro()` gom cấu hình bất biến/lặp lại của một provider thành builder có tên. Nó không phải nơi để giấu retry, idempotency hoặc mapping lỗi nghiệp vụ vì các policy đó cần được review ở call site.

**Khi dùng.** Dùng cho base URL, default headers không nhạy cảm và timeout chung. Không đặt access token, tenant hiện tại hoặc request-specific state vào macro/global factory.

> [!NOTE]
> Macro là global mutable state của HTTP factory: test thứ tự boot, test isolation và behavior khi app reload worker. Macro không được capture tenant/token của request trước; các giá trị đó phải truyền qua `PendingRequest` lúc gọi.

## URI templates và query parameters

#### `withUrlParameters($params)` và `withQueryParameters($params)`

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
// Output: URL template/query được build từ server-controlled endpoint và query parameters được encode theo client contract.
```

**Bản chất.** `withUrlParameters()` thay biến trong URI template; `withQueryParameters()` thêm query string đã encode. Cả hai chỉ xây URL, không authorize resource, không validate host và không ngăn redirect SSRF.

**Khi dùng.** Dùng khi template/parameter contract đã được server định nghĩa và identifier động đã được allowlist. Không nhận scheme/host từ client; với signed URL hoặc tenant/resource identity, lấy giá trị từ server-trusted context.

> [!WARNING]
> Test path traversal, encoded separator, host lạ và redirect sang private IP ở từng hop. URL ban đầu đúng allowlist vẫn không đủ nếu provider có thể trả `Location` tới host hoặc scheme khác.

URI template tuân theo RFC 6570; `{+endpoint}` là reserved expansion nên giữ nhiều ký tự của URI. Không cho input client quyết định scheme/host hoặc mở rộng thành URL tùy ý—đó có thể thành SSRF. Với path/query động, validate type/format và allowlist field; query builder hỗ trợ encode nhưng không quyết định API authorization hay filter policy.

Kiểm tra cả redirect chain: host ban đầu hợp lệ vẫn có thể trả `Location` tới host khác hoặc địa chỉ nội bộ. Với endpoint nhận URL bên ngoài, tắt auto-follow (`withOptions(['allow_redirects' => false])`) hoặc dùng redirect policy kiểm tra lại scheme/host/IP ở từng hop; chỉ allowlist hostname ban đầu là chưa đủ.

## Middleware policy theo phạm vi

Laravel phát `RequestSending`, `ResponseReceived` và `ConnectionFailed` events. Dùng listener để ghi metric/trace nhẹ theo host allowlist, method, status và correlation; nếu cần duration thì tự đo giữa event gửi/nhận hoặc dùng middleware/instrumentation phù hợp. Đừng log Authorization, full query string, body hay PII. `ResponseReceived` không đồng nghĩa response 2xx—vẫn kiểm tra status; `ConnectionFailed` không có HTTP response để lấy status. Với quan sát sâu hơn, ưu tiên instrumentation có sampling thay vì listener đồng bộ tốn I/O trên mọi request.

#### `globalRequestMiddleware()`, `globalResponseMiddleware()` và `globalOptions()`

```php
use IlluminateSupportFacadesHttp;
use IlluminateSupportStr;

Http::globalRequestMiddleware(function ($request) {
    return $request->withHeader('X-Trace-Id', request()->header('X-Trace-Id', (string) Str::uuid()));
});

Http::globalResponseMiddleware(function ($response) {
    return $response;
});

Http::globalOptions(['allow_redirects' => false]);
// Output: mọi outbound request nhận cùng policy; request-specific token/tenant vẫn phải gắn ở PendingRequest.
```

**Bản chất.** Global middleware/options chạy trên HTTP factory và ảnh hưởng mọi outbound request trong process; middleware request có thể sửa PSR-7 request, response middleware có thể quan sát/biến đổi response. Đây là policy toàn cục, không phải hook riêng cho một provider.

**Khi dùng.** Dùng cho policy bất biến như trace, redirect mặc định hoặc metric chung. Với token, tenant, locale và idempotency key, dùng middleware theo request hoặc adapter riêng; tránh biến global state thành nơi lưu context mutable.

> [!WARNING]
> Test một provider không thuộc feature đang sửa, worker reload và thứ tự middleware. Một global option sai có thể tắt redirect hoặc thay header của OAuth/SDK khác; không coi test của một endpoint là bằng chứng toàn application an toàn.

#### `withRequestMiddleware()` và `withResponseMiddleware()`

```php
$response = Http::withRequestMiddleware(function ($request) {
    return $request->withHeader('X-Signature-Version', 'v1');
})->withResponseMiddleware(function ($response) {
    return $response;
})->get($endpoint);
// Output: middleware chỉ áp dụng cho PendingRequest này; request/response tiếp tục đi qua transport và caller nhận Response.
```

**Bản chất.** Hai API gắn middleware Guzzle ở phạm vi một `PendingRequest`: request middleware sửa/quan sát PSR-7 request trước transport, response middleware xử lý response sau transport. Chúng không thay status mapping, retry policy hoặc schema validation.

**Khi dùng.** Dùng cho signing, correlation header hoặc instrumentation riêng một provider/request. Giữ middleware thuần, có thứ tự rõ và không capture token/tenant mutable từ request trước; policy dùng chung mới đưa lên global factory.

> [!NOTE]
> Test middleware chạy đúng một lần trên mỗi attempt và assert behavior khi `retry()` tạo request mới. Không log PSR-7 request/response nguyên bản; body, Authorization và query có thể chứa secret hoặc PII.

## Retry có ý nghĩa nghiệp vụ

#### `retry()`

```php
$response = Http::retry(
    times: 3,
    sleepMilliseconds: 100,
    when: fn ($exception, $request) => $exception instanceof \Illuminate\Http\Client\ConnectionException,
)->post($endpoint, $payload);
// Output: tối đa 3 attempts cho lỗi connection; không retry 4xx và operation vẫn cần idempotency.
```

**Bản chất.** `retry()` bao quanh transport call bằng policy số lần/backoff/điều kiện; nó có thể retry cả exception connection hoặc response status tùy callback. Nó không biết mutation đã được provider nhận hay chưa.

**Khi dùng.** Dùng cho lỗi transient với tổng deadline rõ, backoff/jitter và idempotency key ổn định qua mọi attempt. Không retry validation/auth hoặc POST side effect chưa có reconciliation.

> [!WARNING]
> Timeout sau khi provider đã commit tạo kết quả mơ hồ. Test attempt count, `Retry-After`, deadline cạn và duplicate side effect; không coi `retry()` là guarantee delivery.

#### `throw()`

```php
$data = Http::timeout(3)
    ->get($endpoint)
    ->throw()
    ->json('data');
// Output: 4xx/5xx ném RequestException; response 2xx mới được đọc vào data.
```

**Bản chất.** `throw()` chuyển failed response thành `RequestException` và giữ response để caller đọc status/body; nó không ném cho mọi connection failure theo cùng một path và không validate schema.

**Khi dùng.** Dùng ở adapter boundary khi exception là contract thuận tiện cho service; catch tại nơi có thể map 401/404/429/5xx khác nhau. Nếu lỗi validation là kết quả bình thường, kiểm tra status thay vì throw rồi nuốt exception.

> [!NOTE]
> Test cả 4xx, 5xx, malformed JSON và connection exception. Redact response body trước khi đưa exception/context vào log hoặc public error.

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

### Đọc `Illuminate\Http\Client\Response`

#### `status()`

```php
$status = $response->status();
// Output: HTTP status integer, ví dụ 200, 404 hoặc 503.
```

**Bản chất.** `status()` chỉ trả HTTP status integer; không parse body và không tự ném exception cho 4xx/5xx.

**Khi dùng.** Dùng để map status sang lỗi nội bộ hoặc retry policy; không kết luận transaction thành công chỉ từ status.

> [!NOTE]
> Sau `status()`, kiểm tra `Content-Type` và schema bắt buộc trước khi đọc field. Provider có thể trả HTTP 200 với envelope lỗi hoặc HTML proxy; status không phải payload contract.

#### `successful()`

```php
$accepted = $response->successful();
// Output: true cho status 2xx; body vẫn cần validate schema.
```

**Bản chất.** `successful()` chỉ kiểm tra status 2xx; nó không chứng minh payload đúng schema hoặc nghiệp vụ đã hoàn tất.

**Khi dùng.** Dùng trước khi parse payload; status 202 vẫn có thể chỉ là accepted, chưa phải completed.

> [!NOTE]
> `successful()` chỉ nói status nằm trong nhóm 2xx. Với `202`, hãy đọc operation ID/status URL và chuyển sang polling/queue; đừng phát hành resource downstream như thể tác vụ đã hoàn tất.

#### `ok()`

```php
$isOk = $response->ok();
// Output: true chỉ khi status chính xác là 200.
```

**Bản chất.** `ok()` hẹp hơn `successful()`: chỉ status chính xác 200 mới pass, nên 201 Created, 202 Accepted và 204 No Content đều trả `false`. Nó không đọc body để quyết định “thành công”.

**Khi dùng.** Dùng khi provider contract yêu cầu đúng 200; dùng `successful()` nếu mọi 2xx đều được chấp nhận.

> [!NOTE]
> Chọn predicate theo status contract của provider và test 200/201/202/204. Đừng dùng `ok()` cho endpoint async chỉ vì response không ném exception.

#### `created()`

```php
$wasCreated = $response->created();

// Output: true chỉ khi provider trả HTTP 201 Created.
```

**Bản chất.** `created()` là predicate hẹp cho status 201; nó không kiểm tra response body có resource hay Location header, và không tự ném exception.

**Khi dùng.** Dùng khi provider contract nói rõ create thành công phải là 201. Nếu chấp nhận mọi 2xx, dùng `successful()`; nếu cần 202 async, kiểm tra status riêng.

> [!NOTE]
> `created()` không xác nhận body có `id` hay `Location`. Nếu caller cần định danh resource, assert header/body cụ thể và xử lý trường hợp provider trả 201 nhưng thiếu dữ liệu định vị.

#### `clientError()`

```php
$isClientError = $response->clientError();
// Output: true cho status 4xx; thường không retry nếu lỗi là input/permission.
```

**Bản chất.** `clientError()` nhận diện toàn bộ 4xx, từ 401/403 đến 409/422/429; nó không cho biết lỗi nào retryable hoặc cần refresh credential. Body vẫn phải map theo schema provider.

**Khi dùng.** Dùng để tách 4xx khỏi 5xx; vẫn phân nhánh 401/403/404/409/422/429 vì retry policy khác nhau.

> [!NOTE]
> `clientError()` gom cả auth, not-found, conflict, validation và rate limit nên chưa đủ để chọn domain outcome. Map 401/403/404/409/422/429 riêng; chỉ retry 429 khi có deadline/idempotency policy và không retry validation/authorization lỗi.

#### `serverError()`

```php
$isServerError = $response->serverError();
// Output: true cho status 5xx; retry phải chịu deadline và idempotency.
```

**Bản chất.** `serverError()` nhận diện 5xx từ upstream; nó không tự retry, không bao gồm timeout/connection exception và không chứng minh mutation chưa được provider nhận.

**Khi dùng.** Dùng làm tín hiệu retry/circuit breaker cho operation idempotent; log status/latency chứ không log raw credential.

> [!NOTE]
> Dùng 5xx làm một tín hiệu cho retry/circuit breaker cùng deadline, nhưng với POST cần idempotency key/reconciliation. Test provider trả 500 sau khi đã ghi nhận side effect.

#### `failed()`

```php
$failed = $response->failed();

if ($failed) {
    $response->throw();
}

// Output: failed() true cho 4xx hoặc 5xx; throw() mới chuyển thành exception.
```

**Bản chất.** `failed()` là predicate tổng quát cho status 4xx/5xx. Nó khác `clientError()`/`serverError()` ở chỗ không cho biết nhóm lỗi để chọn retry hay map validation.

**Khi dùng.** Dùng cho guard tổng quát; sau đó phân nhánh 4xx/5xx hoặc gọi `throw()` ở boundary phù hợp. Không dùng `failed()` làm tín hiệu retry duy nhất vì 401/422 không nên retry.

> [!NOTE]
> `failed()` không bắt `ConnectionException` vì chưa có HTTP response. Tách 401/403/409/422/429 khỏi 5xx và transport failure trước khi chọn retry, dead-letter hoặc báo lỗi cho user.

#### `json($key = null)`

```php
$id = $response->json('data.id');
// Output: đọc nested path hoặc null; schema thiếu field phải được map thành lỗi contract.
```

**Bản chất.** `json()` parse body JSON và có thể lấy nested key; nó không validate type, required field hay content-type theo business schema.

**Khi dùng.** Dùng sau status/content-type check và kết hợp schema validation nếu payload đi vào nghiệp vụ quan trọng.

> [!NOTE]
> `json('data.id')` trả `null` cả khi key thiếu lẫn khi provider gửi JSON `null`. Với field bắt buộc, kiểm tra schema/key existence riêng thay vì biến `null` thành ID mặc định.

#### `header($name)` và `headers()`

```php
$retryAfter = $response->header('Retry-After');
$requestId = $response->header('X-Request-Id');
$allHeaders = $response->headers();
// Output: header() đọc một giá trị; headers() trả toàn bộ header theo dạng map; không tự parse contract.
```

**Bản chất.** `header()` đọc một giá trị header, còn `headers()` trả tập header của response outbound. Cả hai không phân biệt header đáng tin với dữ liệu tùy ý, không parse `Retry-After` thành thời gian và không kiểm tra header có phù hợp status hay không.

**Khi dùng.** Dùng `header()` khi cần một metadata cụ thể như request ID hoặc `Retry-After`; dùng `headers()` để debug/telemetry có allowlist. Sau đó parse/validate theo provider contract, không trả nguyên header map cho client.

> [!NOTE]
> Test header thiếu, nhiều giá trị, format sai và clock/unit khác nhau. Không retry chỉ vì có `Retry-After`; vẫn phải tôn trọng deadline và idempotency policy. Không log toàn bộ `headers()` vì có thể chứa cookie, credential hoặc dữ liệu provider.

#### `body()`, `object()` và `collect()`

```php
$raw = $response->body();
$object = $response->object();
$items = $response->collect('data');
// Output: body() trả string raw; object() trả object từ JSON; collect() trả Collection để xử lý dữ liệu dạng danh sách.
```

**Bản chất.** Ba API chọn representation khác nhau của cùng response: `body()` giữ raw bytes/string, `object()` decode JSON thành object và `collect()` decode thành Collection. Chúng không tự xác nhận status, content type hoặc schema nghiệp vụ.

**Khi dùng.** Dùng `body()` cho chữ ký/debug đã redact, `object()` cho payload có contract object rõ và `collect()` khi cần pipeline collection. Kiểm tra status/content-type trước; payload provider không đáng tin không được truyền thẳng vào domain hoặc serialize lại cho client.

> [!NOTE]
> Test body rỗng, HTML lỗi, JSON malformed, `null` và mảng/object sai shape. Nếu field bắt buộc không tồn tại, fail theo contract thay vì để `object()`/`collect()` tạo representation hợp lệ giả.

#### `throwIf(...)`, `throwUnlessStatus(...)`, `onError(...)` và `toException()`

```php
use IlluminateHttpClientResponse;
use IlluminateSupportFacadesHttp;

$response = Http::get($endpoint)
    ->throwIf(fn (Response $response) => $response->status() === 429)
    ->onError(function (Response $response): void {
        reportProviderFailure($response->status());
    });

if ($response->failed()) {
    throw $response->toException();
}
// Output: callback chỉ chạy theo failure condition; toException() tạo RequestException giữ response để caller map tiếp.
```

**Bản chất.** `throwIf()` ném theo điều kiện, `throwUnlessStatus()` ném nếu status không thuộc allowlist, `onError()` chạy side effect khi response failed nhưng vẫn trả response, còn `toException()` tạo exception từ response để caller chủ động throw. Chúng không xử lý `ConnectionException` khi chưa có HTTP response.

**Khi dùng.** Dùng `throwUnlessStatus()` cho contract status hẹp, `throwIf()` cho policy như 429, `onError()` cho metric nhẹ và `toException()` ở adapter boundary cần exception thống nhất. Không đặt payment/retry/mutation vào `onError()` nếu callback có thể chạy nhiều lần.

> [!WARNING]
> Test status khớp/không khớp, callback chạy đúng số lần, response 4xx/5xx và connection timeout. Redact body trước `report`, giữ nguyên status để domain mapper phân biệt 401/404/409/429/5xx; đừng biến callback “đã ghi log” thành bằng chứng request đã thành công.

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
// Output: HTTP error có response được map khác transport timeout không có response; không retry mù cả hai loại.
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

#### `pool()`

```php
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

$responses = Http::pool(fn (Pool $pool) => [
    $pool->as('profile')->timeout(3)->get($profileUrl),
    $pool->as('limits')->timeout(3)->get($limitsUrl),
], concurrency: 2);
// Output: responses được trả theo key profile/limits; một dependency lỗi không rollback dependency còn lại.
```

**Bản chất.** `pool()` khởi chạy các request độc lập đồng thời và trả kết quả theo key/index; nó không tạo all-or-nothing transaction, không tự retry và không tự áp fallback.

**Khi dùng.** Dùng khi fan-out giảm latency đáng giá và các dependency độc lập. Đặt concurrency/deadline theo quota, xử lý `Response` lẫn `ConnectionException`, rồi chọn fail-fast/degraded response ở service.

> [!WARNING]
> Pool có thể tạo burst vượt quota và partial success. Test một dependency timeout, một dependency 500, thứ tự hoàn thành khác nhau và client disconnect; side effect bắt buộc không nên chỉ dựa vào pool.

Mỗi phần tử có thể là `Response` hoặc `ConnectionException`. Pooled calls không tự có all-or-nothing semantics; nếu một dependency fail, quyết định fallback/degrade theo use case. Không dùng concurrency vô hạn hoặc pool size không phù hợp quota.

#### `Http::batch()`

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
// Output: callback theo progress/failure/finally nhận trạng thái fan-out; partial failure không rollback request đã gửi.

```

**Bản chất.** `Http::batch()` điều phối nhiều request và callback theo vòng đời fan-out; thứ tự hoàn thành không phải thứ tự khai báo.

**Khi dùng.** Dùng khi request độc lập cần xử lý song song; callback phải idempotent và không phụ thuộc thứ tự.

> [!NOTE]
> Batch không rollback request đã chạy nếu request khác thất bại; nếu cần resume/retry bền vững, dùng queue hoặc workflow có state.

`then()` là hook khi toàn bộ requests hoàn tất thành công; `catch()` nhận failure theo key, còn `finally()` chạy khi batch kết thúc. Trong callback có thể đọc `$batch->totalRequests`, `$batch->pendingRequests`, `$batch->failedRequests`, `processedRequests()`, `finished()` và `hasFailures()` để phát metric. Đặt `concurrency()` theo quota và tổng deadline, không chỉ theo số request. Sau khi `send()` bắt đầu, không thể thêm request vào batch; tạo batch mới khi cần chạy tập request khác. Laravel HTTP Client mặc định không ném exception chỉ vì status 4xx/5xx, nên kiểm tra `Response::failed()` hoặc chọn `throw()` ở boundary phù hợp. Batch không rollback request đã chạy nếu request khác thất bại, không chia sẻ transaction và không đảm bảo durability; dùng queue/workflow có lưu trạng thái nếu cần resume/retry bền vững.

## `Http::fake()` và chặn network ngoài ý muốn

#### `Http::fake()`

```php
Http::fake([
    'billing.example.test/*' => Http::response(
        ['data' => ['id' => 'ch_1']],
        201,
        ['X-Request-Id' => 'fake-1'],
    ),
]);

$response = Http::withHeaders(['Idempotency-Key' => 'op-42'])
    ->post('https://billing.example.test/charges', ['amount' => 500]);

Http::assertSent(fn (\Illuminate\Http\Client\Request $request): bool =>
    $request->method() === 'POST'
    && $request->url() === 'https://billing.example.test/charges'
    && $request['amount'] === 500
    && $request->header('Idempotency-Key') === ['op-42']
);
// Output: transport thật được thay bằng fake; request shape và response 201 đều được kiểm soát.
```

**Bản chất.** `Http::fake()` thay transport thật bằng fake response; pattern không match có thể thành stray request nếu không bật `preventStrayRequests()`.

**Khi dùng.** Dùng trong test để assert URL, method, header, body, số lần gọi và failure mapping; không chỉ assert response giả.

> [!NOTE]
> Fake response đúng không chứng minh integration đúng: vẫn cần test contract/provider sandbox cho serialization, auth header, timeout và retry.

#### `Http::preventStrayRequests()`

```php
Http::preventStrayRequests();
Http::fake([
    'billing.example.test/*' => Http::response(['ok' => true], 200),
]);

Http::get('https://unknown.example.test/health');
// Output: request không khớp fake bị fail ngay; test không âm thầm gọi network thật.
```

**Bản chất.** `preventStrayRequests()` đặt HTTP fake factory ở chế độ fail-closed: request không match pattern fake sẽ bị từ chối thay vì đi ra network. Nó không kiểm tra provider schema, DNS, TLS hoặc production connectivity.

**Khi dùng.** Gọi trong test suite có outbound HTTP để phát hiện URL/host chưa khai báo; kết hợp pattern hẹp và `Http::assertSent()`. Dành contract test/provider sandbox cho serialization, authentication, timeout, retry và response schema quan trọng.

> [!WARNING]
> Test ít nhất một request không match để chứng minh test fail-closed. Pattern fake quá rộng vẫn có thể che URL sai; `preventStrayRequests()` không biến fake pass thành integration proof.

### Response sequence để mô phỏng retry

#### `Http::sequence()`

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
// Output: attempt đầu trả 503, attempt sau trả 201; retry chỉ an toàn khi operation idempotent.
```

**Bản chất.** `Http::sequence()` ánh xạ fake response theo thứ tự từng attempt, giúp test retry deterministic; nó không chứng minh retry production đã đúng và cũng không tạo idempotency cho operation.

**Khi dùng.** Dùng để kiểm tra số lần thử, trạng thái chuyển từ transient sang terminal, request body/header ở từng attempt và hành vi khi sequence cạn. Chỉ retry mutation khi operation có idempotency key hoặc contract tương đương.

> [!NOTE]
> Luôn assert request của từng attempt và đặt giới hạn retry rõ ràng. Sequence hết response phải làm test fail, không được vô tình che một vòng retry vô hạn.

Dùng `Http::sequence()` để mô phỏng response theo thứ tự attempt. Nếu sequence hết response, test phải fail rõ; không dùng sequence để che việc production code retry vô hạn.

### Deferred outbound call

#### `defer()`

```php
Http::batch(fn (\Illuminate\Http\Client\Batch $batch) => [
    $batch->post($auditEndpoint, $event),
])->then(fn (\Illuminate\Http\Client\Batch $batch, array $results): array => $results)
  ->defer();
// Output: batch được xếp chạy sau response hiện tại; không có durability như queue/outbox.
```

**Bản chất.** `defer()` xếp callback outbound sau khi response hiện tại kết thúc trong cùng process; nó không có retry, durable storage, lease hay recovery như queue/outbox.

**Khi dùng.** Dùng cho telemetry hoặc audit best-effort ngắn, nơi mất call vẫn chấp nhận được. Side effect bắt buộc, payment, email hoặc đồng bộ trạng thái phải được ghi outbox/queue trước rồi xử lý với retry và reconciliation.

> [!WARNING]
> Deploy, process crash hoặc timeout có thể làm deferred call chưa chạy. Không dùng `defer()` để tạo guarantee “đã gửi” trong response success.

`defer()` phù hợp best-effort call ngắn. Deploy, crash hoặc process termination có thể làm call chưa chạy; side effect bắt buộc phải đi qua queue/outbox có retry và recovery.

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

### API cards cho response contract

#### `response()->json($data, $status, $headers)`

```php
return response()->json(
    ['data' => ['id' => $order->getKey()]],
    201,
    ['Location' => route('orders.show', $order)],
);
// Output: JSON body, HTTP 201 và Location header được trả về cùng contract.
```

**Bản chất.** `response()->json()` serialize dữ liệu thành JSON và đặt status/header; nó không tự lọc secret, chọn resource representation hay validate envelope.

**Khi dùng.** Dùng cho JSON API; chọn status theo resource lifecycle và dùng Resource khi serialization có policy/relationship phức tạp.

> [!NOTE]
> Xác định response resource/field allowlist trước khi serialize. `response()->json($model)` có thể bị ảnh hưởng bởi hidden/appended/loaded relationship và vô tình làm public field mới sau một thay đổi model.

#### `response()->withHeaders([...])` và `withoutHeader($name)`

```php
$response = response()->json(['data' => $payload])
    ->withHeaders(['Cache-Control' => 'private, no-store'])
    ->withoutHeader('X-Powered-By');
// Output: response có Cache-Control riêng và header X-Powered-By bị loại bỏ trước khi gửi.
```

**Bản chất.** `withHeaders()` merge nhiều header vào response hiện tại; `withoutHeader()` xóa header đã có. Cả hai chỉ thay response của request này, không sửa header ở CDN/proxy hoặc global middleware.

**Khi dùng.** Dùng để hoàn thiện response contract ở boundary cụ thể; policy lặp lại nhiều route nên đặt ở middleware để audit tập trung. Giá trị header phải do server kiểm soát và không chứa CRLF/client input chưa chuẩn hóa.

> [!WARNING]
> Header ở Laravel có thể bị override hoặc thêm lại ở reverse proxy. Test header cuối cùng qua edge, đặc biệt `Cache-Control`, CSP, `Set-Cookie` và CORS; không xem unit response là bằng chứng end-to-end.

#### `response()->noContent()`

```php
return response()->noContent();
// Output: HTTP 204 không có response body.
```

**Bản chất.** `noContent()` tạo HTTP 204 và loại body theo semantics của HttpFoundation; client không nên cố parse JSON hoặc suy ra resource representation từ response này.

**Khi dùng.** Dùng cho DELETE hoặc mutation không trả representation; thống nhất với client rằng không gọi JSON parser bắt buộc.

> [!NOTE]
> Test client xử lý 204 với body parser, cache và retry. Nếu cần trả warning, version hoặc resource mới, dùng 200/202 với envelope rõ thay vì nhét body vào 204.

#### `response()->redirectToRoute(...)`

```php
return response()->redirectToRoute(
    'orders.show',
    ['order' => $order],
);
// Output: response 302 có Location trỏ tới route orders.show.
```

**Bản chất.** `redirectToRoute()` tạo navigation contract bằng route name/parameters; nó không thay authorization và không phải JSON API response.

**Khi dùng.** Dùng cho browser navigation/POST-Redirect-GET; API client thường nên nhận status/location JSON rõ ràng.

> [!NOTE]
> Chỉ redirect tới route/URL đã được server resolve; không phản chiếu `next` URL từ client nếu chưa allowlist.

#### `response()->download($path, $name, $headers)`

```php
return response()->download(
    $path,
    'orders.csv',
    ['Content-Type' => 'text/csv'],
);
// Output: file được trả như attachment với tên orders.csv.
```

**Bản chất.** `download()` trả file với Content-Disposition attachment; path phải đến từ storage boundary tin cậy và không được ghép trực tiếp từ input.

**Khi dùng.** Dùng khi client cần tải file; authorize trước khi resolve path và canonicalize filename từ dữ liệu server.

> [!NOTE]
> Với path không thuộc allowlist, record khác owner hoặc file vượt giới hạn, request phải bị từ chối trước khi mở stream; không để lỗi filesystem tiết lộ absolute path. Assert `Content-Disposition`, MIME và kích thước cuối cùng thay vì tin filename do client gửi.

#### `response()->file($path, $headers)`

```php
return response()->file(
    $path,
    ['Content-Type' => 'application/pdf'],
);
// Output: PDF được trả inline với MIME type do server đặt.
```

**Bản chất.** `file()` trả file inline; quyền đọc, MIME và cache vẫn do ứng dụng kiểm soát, không suy ra từ extension.

**Khi dùng.** Dùng cho preview inline như ảnh/PDF; với upload không tin cậy, cân nhắc attachment và `nosniff`.

> [!NOTE]
> Inline rendering có thể kích hoạt browser parser; không phát user-controlled HTML/SVG nếu chưa có policy sanitize riêng.

#### `response()->streamDownload($callback, $name)`

```php
return response()->streamDownload(function (): void {
    foreach (Order::cursor() as $order) {
        echo $order->id.','.$order->total."\n";
    }
}, 'orders.csv');
// Output: bytes được gửi dần, không dựng toàn bộ export trong memory.
```

**Bản chất.** `streamDownload()` phát bytes qua callback; sau khi headers/bytes đã gửi, exception không thể đổi response thành JSON lỗi.

**Khi dùng.** Dùng cho export lớn; query theo chunk/cursor, xử lý client disconnect và không giữ toàn bộ dataset trong memory.

> [!NOTE]
> Khi callback ném exception hoặc client ngắt kết nối sau khi đã gửi bytes, response không thể quay lại thành JSON lỗi và export không tự resume. Với file cần tải lại hoặc audit được, ghi export job/state trước rồi phát file từ artifact đã hoàn tất.

#### `response()->streamJson($data)`

```php
return response()->streamJson([
    'orders' => Order::cursor(),
]);
// Output: danh sách được serialize theo stream cho client incremental đọc.
```

**Bản chất.** `streamJson()` serialize dữ liệu theo stream; client phải hỗ trợ incremental response và server không rollback được partial output.

**Khi dùng.** Dùng cho danh sách lớn hoặc tiến trình dài; document format, timeout và behavior khi consumer disconnect.

> [!NOTE]
> Khi client disconnect giữa stream, server không thể sửa các bytes đã gửi và client không biết item cuối đã commit hay chưa. Nếu cần resume từng item, thiết kế cursor/idempotency hoặc NDJSON/event protocol; đừng coi `streamJson()` là durable queue.

#### `response()->markdown($markdown)`

```php
return response()->markdown('# Order report');
// Output: Markdown được render thành response theo content negotiation của API.
```

**Bản chất.** `markdown()` tạo Markdown response; nó không tự authorize nội dung và không biến user-authored Markdown thành safe HTML.

**Khi dùng.** Dùng khi consumer thật sự yêu cầu Markdown; nếu render HTML ở client, sanitize/allowlist output theo threat model.

> [!NOTE]
> Không đưa raw user content vào Markdown response mà không kiểm tra link, image, HTML và script handling ở consumer.

#### `$request->wantsMarkdown()`

```php
$representation = $request->wantsMarkdown() ? 'markdown' : 'json';
// Output: true khi Accept ưu tiên text/markdown; kết quả chỉ chọn representation, không cấp quyền.
```

**Bản chất.** `wantsMarkdown()` là content-negotiation helper đọc `Accept` header; nó không xác minh client, không sanitize Markdown và không nên quyết định authorization/cache policy.

**Khi dùng.** Dùng để chọn giữa `response()->markdown()` và JSON khi endpoint công bố cả hai representation. Giữ fallback rõ ràng khi header thiếu/malformed và test `Accept` có nhiều media type/q-value.

> [!NOTE]
> Test `Accept` thiếu, nhiều media type, quality factor và fallback HTML/JSON/Markdown. `wantsMarkdown()` chỉ chọn representation sau khi auth đã pass; output Markdown vẫn phải escape/sanitize nội dung user-authored trước khi consumer render.

Tên file cho `download()` cần ASCII theo Symfony HttpFoundation; không truyền nguyên filename do client gửi. Chọn tên từ dữ liệu đã validate hoặc map server-side và đặt `Content-Disposition`/content type phù hợp. `response()->file()` hiển thị nội tuyến nên chỉ dùng với file được phép mở trong browser; với upload user-controlled, ưu tiên private storage, authorize trước khi resolve path và cân nhắc `Content-Disposition: attachment`/`nosniff` để giảm browser render nội dung không tin cậy.

### Cache policy và ETag cho response

#### `cache.headers` và `etag`

```php
Route::middleware('cache.headers:public;max_age=30;s_maxage=300;stale_while_revalidate=600;etag')
    ->group(function (): void {
        Route::get('/legal/privacy', PrivacyController::class);
        Route::get('/legal/terms', TermsController::class);
    });
// Output: route group nhận Cache-Control/ETag; chỉ representation công khai được phép dùng public cache.
```

**Bản chất.** `cache.headers` và `etag` điều khiển cache validator cùng phạm vi cache của response; ETag giúp client/cache kiểm tra phiên bản, nhưng không làm response phụ thuộc user trở thành an toàn để public-cache.

**Khi dùng.** Dùng cho representation công khai, ít thay đổi và có semantics invalidation rõ. Response chứa cookie, Authorization, tenant hoặc dữ liệu cá nhân phải dùng private/no-store hoặc `Vary`/invalidation được thiết kế và kiểm chứng end-to-end.

> [!WARNING]
> Test request đầu tiên, request có `If-None-Match` nhận đúng `304`, và hai tenant gửi cùng URL không dùng chung body/tag. `public` chỉ phù hợp representation không chứa session/tenant/token; config middleware chưa chứng minh CDN thực sự cache an toàn.

`etag` tạo validator từ nội dung response; Cache-Control vẫn phải khớp độ nhạy và cách thay đổi dữ liệu. Không gắn `public`/shared cache cho response phụ thuộc user, tenant, cookie hoặc Authorization header nếu chưa thiết kế `private`/`Vary`/invalidation chính xác. Không đặt cache middleware công khai lên route token, profile riêng, HTML có session hoặc streamed response chỉ vì muốn giảm tải; với dữ liệu nhạy cảm cân nhắc `private, no-store` theo threat model.

Với `streamDownload()`/`streamJson()`, lỗi xảy ra sau khi headers hoặc bytes đã gửi không thể đổi thành response JSON lỗi mới; thiết kế format có thể phát hiện partial output (NDJSON/event stream khi phù hợp), logging/cancellation và timeout cho consumer. Nginx/CDN/compression middleware có thể buffer output, nên xác minh cấu hình end-to-end thay vì suy ra streaming chỉ từ API Laravel.

## Ví dụ trọng tâm

API này minh họa outbound request deadline, retry policy and response mapping.

```php
$response = Http::timeout(3)->retry(2, 100)->get($endpoint);
// Output: request có deadline và retry policy; response vẫn cần map status/body theo nghiệp vụ.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `pool()` | Fan-out đơn giản, lấy danh sách response | Không có callback lifecycle đầy đủ |
| `batch()` | Theo dõi progress/failure/finalization | Không rollback request đã chạy |
| `Http::fake()` | Cô lập network trong test | Cần chặn stray request và assert request shape |
| `Http::sequence()` | Mô phỏng nhiều attempt/response | Chỉ hữu ích nếu retry contract được assert |

## Lưu ý khi sử dụng

**Khi dùng.** Dùng `cache.headers` và ETag cho representation công khai, ổn định; dùng `private`/`no-store` cho response phụ thuộc user, tenant, cookie hoặc Authorization.

> [!WARNING]
> Conditional cache phải trả `304` khi ETag khớp và không được chia sẻ representation giữa tenant/session khác nhau. Timeout hoặc retry của request sinh dữ liệu không chứng minh cache an toàn; chỉ retry khi operation idempotent hoặc có idempotency key ổn định.

## Tham khảo

- [HTTP Client](https://laravel.com/docs/13.x/http-client) · [HTTP Responses](https://laravel.com/docs/13.x/responses) · [Requests](https://laravel.com/docs/13.x/requests)
- [URI Templates](https://laravel.com/docs/13.x/http-client#uri-templates) · [Guzzle Middleware](https://laravel.com/docs/13.x/http-client#guzzle-middleware) · [Macros](https://laravel.com/docs/13.x/http-client#macros) · [HTTP Client Events](https://laravel.com/docs/13.x/http-client#events)
- [HTTP request batching](https://laravel.com/docs/13.x/http-client#request-batching)
- [HTTP Responses: cache control middleware](https://laravel.com/framework/docs/13.x/responses#cache-control-middleware)
- [Deferred HTTP batches](https://laravel.com/docs/13.x/http-client#deferring-batches)
- [Response sequences và recorded requests](https://laravel.com/docs/13.x/http-client#faking-response-sequences)
- Mã nguồn: `Illuminate\Http\Client\PendingRequest`, `Response`, `Factory`, `Illuminate\Routing\ResponseFactory`.

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
