# CSRF, CORS và ranh giới bảo mật trên trình duyệt

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.


> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. CSRF, CORS, cookie stateful và webhook signature là các boundary khác nhau; không dùng một cơ chế để chứng minh thay cơ chế còn lại.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn đúng cơ chế](#chon-dung-co-che)
- [CSRF trong Laravel 13](#csrf-trong-laravel-13)
- [CORS: cho phép đọc response, không phải xác thực](#cors-cho-phep-doc-response-khong-phai-xac-thuc)
- [Sanctum SPA dùng session cookie](#sanctum-spa-dung-session-cookie)
- [Chẩn đoán lỗi thường gặp](#chan-doan-loi-thuong-gap)
- [Checklist review](#checklist-review)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| Cơ chế | Bảo vệ điều gì | Không bảo vệ điều gì |
| --- | --- | --- |
| CSRF | Ý định request state-changing từ browser session | Không thay authorization hoặc CORS |
| CORS | Quyền JavaScript đọc response cross-origin | Không chặn curl/server-to-server |
| Sanctum `statefulApi()` | Nhận diện SPA cookie flow | Không tự cấp quyền resource |
| Webhook signature | Tính xác thực của raw payload | Không tự chống replay/double processing |

#### `preventRequestForgery`

```php
$middleware->preventRequestForgery(allowSameSite: true);
// Output: browser state-changing request vẫn cần CSRF proof; same-site exception chỉ áp dụng theo cấu hình.
```

**Bản chất.** `preventRequestForgery()` đăng ký CSRF validation cho request state-changing; `allowSameSite` chỉ điều chỉnh trusted origin/cookie boundary, không tắt authorization.

**Khi dùng.** Dùng ở bootstrap cho web routes dùng session cookie; không áp dụng nó như cơ chế bảo vệ webhook hoặc bearer API.


> [!IMPORTANT]
> Test cùng một mutation với token đúng, thiếu, sai và token thuộc session khác; chỉ case đúng mới qua CSRF middleware. Sau đó vẫn phải test policy/tenant vì CSRF proof chỉ chứng minh request đến từ browser session tương ứng, không chứng minh actor được sửa resource.

#### `HandleCors`

```php
'supports_credentials' => true,
// Output: browser chỉ đọc được response khi Origin nằm trong allowlist và credential policy khớp.
```

**Bản chất.** `HandleCors` xử lý preflight/response headers để browser quyết định có cho JavaScript đọc response cross-origin; nó không chặn server-to-server request.

**Khi dùng.** Dùng khi frontend khác origin cần đọc API; khai báo origin cụ thể khi gửi cookie và không dùng `*` với credentials.


> [!IMPORTANT]
> Test cả preflight `OPTIONS` và actual request với origin được allow, origin lạ, credentials và header/method không nằm allowlist. CORS chỉ quyết định browser có đọc response; endpoint vẫn phải tự authenticate/authorize vì curl và server-to-server không bị CORS chặn.

#### `statefulApi`

```php
$middleware->statefulApi();
// Output: Sanctum nhận diện request SPA theo stateful domains để dùng session cookie.
```

**Bản chất.** `statefulApi()` cho Sanctum nhận diện first-party SPA request và áp dụng stateful cookie flow; nó không biến mọi request bearer thành session request.

**Khi dùng.** Dùng cho SPA cùng hệ thống khi domain được cấu hình tin cậy; kiểm tra CSRF, cookie domain, SameSite và trusted stateful domains cùng nhau.

> [!IMPORTANT]
> Gửi cùng request từ domain/port có trong và ngoài `stateful` allowlist để phân biệt hai flow: domain đúng phải giữ session cookie và CSRF contract, domain sai không được âm thầm được coi là first-party. Kiểm tra `Origin`, `Cookie`, `X-XSRF-TOKEN` và response 401/419; không sửa bằng cách mở wildcard hoặc chuyển sang bearer token tự chế.

#### `Webhook::constructEvent`

```php
$event = Webhook::constructEvent($request->getContent(), $signature, $secret);
// Output: chữ ký sai ném lỗi trước khi event được tin cậy; bytes phải là raw body chưa parse.
```

**Bản chất.** `Webhook::constructEvent()` xác minh signature trên raw request bytes rồi tạo event object; dedupe, inbox persistence và dispatch vẫn là trách nhiệm của application.

**Khi dùng.** Dùng ngay đầu webhook handler trước JSON parsing hoặc business side effect; trả lỗi chung cho signature sai và lưu event ID để chống replay/double processing.


> [!IMPORTANT]
> Verify bằng `$request->getContent()` trước khi parse JSON; thêm test đổi whitespace, key order, Unicode encoding và newline để bảo đảm mọi byte thay đổi đều làm signature fail. Sau khi verify mới decode và dedupe event.

## Chọn đúng cơ chế

| Câu hỏi | Cơ chế chính | Không giải quyết |
| --- | --- | --- |
| Trình duyệt có được gửi cookie phiên tự động? | Cookie scope, `SameSite`, HTTPS và CSRF defense | Quyền truy cập resource |
| JavaScript ở origin khác có đọc response? | CORS response headers | Chặn mọi request cross-origin hoặc server-to-server |
| Ai đang gọi API? | Session guard, Sanctum, Passport hoặc credential phù hợp | Quyền trên từng resource |
| Actor được làm gì với resource nào? | Policy/Gate và tenant scoping | CSRF |

**Origin** gồm scheme, host và port. Hai subdomain có thể khác origin nhưng cùng site; một origin khác không mặc nhiên là site khác. Đây là khác biệt quan trọng khi ghép cookie `SameSite`, `Sec-Fetch-Site`, CORS và Sanctum.

## CSRF trong Laravel 13

Middleware `PreventRequestForgery` kiểm tra `Sec-Fetch-Site` trước. Request cùng origin được chấp nhận; nếu kiểm tra origin không xác nhận được (ví dụ client cũ không gửi header), mặc định middleware fallback sang CSRF token truyền qua input hoặc `X-CSRF-TOKEN`/`X-XSRF-TOKEN`. `Sec-Fetch-Site` là tín hiệu từ browser, không phải cơ chế xác thực cho client tùy ý có thể tự dựng header.

Với form Blade, phát token bằng `@csrf`. Với JavaScript same-origin, Laravel phát cookie `XSRF-TOKEN`; Axios và một số client có thể tự URL-decode giá trị rồi gửi `X-XSRF-TOKEN`. Chỉ bật `originOnly: true` khi hạ tầng HTTPS, browser/client và luồng request đã được kiểm chứng; chế độ này bỏ fallback token, có thể trả 403 khi origin check không đạt. `allowSameSite: true` mở rộng chính sách sang request cùng site, vì vậy hãy review mọi subdomain có thể tạo nội dung không tin cậy.

```php
// bootstrap/app.php — mặc định giữ cả origin check và token fallback.
->withMiddleware(function (Middleware $middleware): void {
    $middleware->preventRequestForgery(allowSameSite: true);
})
// Output: state-changing requests vẫn cần CSRF protection; chỉ các same-site origins hợp lệ được xử lý theo policy.
```

Chỉ đặt `allowSameSite: true` nếu các subdomain cùng site đều thuộc trust boundary của ứng dụng. Không bật như một cách chữa lỗi CORS; chẩn đoán origin, cookie và token riêng rẽ.

### Webhook và ngoại lệ CSRF

Webhook từ Stripe hoặc provider khác không có browser session/token. Laravel khuyến nghị đặt endpoint ngoài `web` middleware group hoặc khai báo ngoại lệ URI có chủ đích bằng `preventRequestForgery(except: [...])`. Ngoại lệ này **chỉ bỏ CSRF**; endpoint vẫn phải xác minh chữ ký theo raw request body và secret của provider, kiểm tra timestamp/replay theo khả năng của provider, giới hạn kích thước payload, xử lý event idempotently và không tin dữ liệu chỉ vì route đã nhận được request.

```php
// bootstrap/app.php: ngoại lệ càng hẹp càng tốt.
->withMiddleware(function (Middleware $middleware): void {
    $middleware->preventRequestForgery(except: [
        'webhooks/stripe',
    ]);
})
// Output: chỉ URI webhooks/stripe bỏ qua CSRF; các route web khác vẫn được kiểm tra token.
```

**Bản chất.** Webhook là server-to-server callback, không có browser session để chứng minh CSRF token. Bỏ CSRF chỉ giải quyết sai lớp xác thực; chữ ký trên raw body, timestamp/replay control và idempotency mới chứng minh request đến từ provider và xử lý an toàn.

**Khi dùng.** Ngoại lệ CSRF chỉ nên áp cho URI webhook cụ thể, sau đó chạy signature verification trước business logic và ghi nhận event theo khóa duy nhất. Route vẫn cần giới hạn payload, rate/timeout phù hợp và cơ chế retry của provider.

> [!WARNING]
> Không exclude `api/*` hoặc wildcard rộng để “cho webhook chạy”. Exemption làm tăng attack surface; một endpoint webhook không có signature verification vẫn có thể bị gọi trực tiếp bằng curl.

Không loại trừ cả `api/*` hay một wildcard rộng nếu chỉ cần một callback. Với signature verifier, dùng đúng byte body và thuật toán/header của provider; parse rồi serialize JSON lại có thể làm sai chữ ký.

### Stripe: verify raw body, inbox và delivery lặp

Nếu dùng Laravel Cashier, ưu tiên webhook controller/signature middleware có sẵn của package và chỉ mở rộng handler theo event cần dùng. Với endpoint tự quản lý Stripe snapshot events bằng `stripe/stripe-php`, gọi SDK verifier trước khi đọc business fields; không tự so sánh signature theo JSON đã parse:

```php
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

Route::post('/webhooks/stripe', function (Request $request) {
    try {
        $event = Webhook::constructEvent(
            $request->getContent(), // bytes/body nguyên trạng
            (string) $request->header('Stripe-Signature'),
            config('services.stripe.webhook_secret'),
        );
    } catch (\UnexpectedValueException|SignatureVerificationException $exception) {
        return response()->json(['message' => 'Invalid webhook.'], 400);
    }

    // Sau verify, ghi inbox theo unique(provider, event_id).
    // Trả 2xx cho event đã ghi nhận trước đó; worker xử lý inbox idempotently.
    app(StripeWebhookInbox::class)->record($event->id, $event->type, $event->toJSON());

    return response()->noContent();
})->name('webhooks.stripe');
// Output: signature hợp lệ được ghi nhận vào inbox rồi trả 204; payload sai trả 400.
```

**Bản chất.** Stripe ký trên bytes nguyên trạng và có thể gửi lại cùng event nhiều lần hoặc khác thứ tự. Inbox unique theo `(provider, event_id)` tạo durable acceptance; worker mới xử lý side effect theo trạng thái/idempotency.

**Khi dùng.** Dùng flow này khi tự quản lý webhook thay vì giao toàn bộ cho Cashier: verify trước parse, lưu inbox trong transaction/unique index, trả `2xx` cho duplicate đã lưu và để provider retry khi chưa lưu bền vững.

> [!IMPORTANT]
> `firstOrCreate()` không thay thế unique constraint dưới race. Không trả `2xx` chỉ vì signature đúng nếu inbox chưa được ghi; ngược lại, đừng xử lý side effect nhiều lần chỉ vì provider retry event cũ.

Đây là mẫu khung: `record()` cần unique constraint thật trên `(provider, event_id)` để chống race; không dùng `firstOrCreate()` như bảo đảm duy nhất nếu thiếu index. Chỉ trả `2xx` sau khi inbox đã được lưu bền vững; nếu DB chưa nhận event thì trả lỗi để provider retry. Worker xử lý theo trạng thái `pending/processing/processed`, có lease/recovery và idempotency ở side effect. Nếu vừa insert inbox vừa dispatch job `afterCommit()`, dispatch có thể lỗi sau khi commit; job không được gửi lại chỉ vì provider retry khi event row đã tồn tại. Cần poll/re-dispatch inbox pending hoặc transactional outbox/reconciliation.

Stripe có thể gửi cùng event nhiều lần và các event không đảm bảo đến theo thứ tự nghiệp vụ; dedupe theo event ID, nhưng nếu cùng đối tượng có event khác nhau thì phải áp dụng transition theo timestamp/version hoặc fetch trạng thái hiện tại từ Stripe. Trả `2xx` sau khi đã nhận bền vững, kể cả duplicate; trả lỗi `4xx` khi payload/signature không hợp lệ và `5xx` khi chưa thể lưu để provider retry. Đồng bộ clock máy chủ và giữ tolerance xác minh theo SDK/provider policy để giới hạn replay; tránh rate limit quá chặt khiến delivery retry hợp lệ bị chặn. Lưu payload tối thiểu cần thiết, đặt retention, giới hạn kích thước request và che dữ liệu nhạy cảm khỏi log. Giữ signing secret ngoài source/log và xoay secret theo hướng dẫn endpoint. Với Stripe thin events, dùng API parser/flow dành cho thin event thay `constructEvent()` snapshot.

## CORS: cho phép đọc response, không phải xác thực

Laravel đặt `HandleCors` trong global middleware stack. Cấu hình `config/cors.php` không publish mặc định; khi cần chỉnh, dùng `php artisan config:publish cors`, sau đó review `paths`, `allowed_methods`, `allowed_origins`, `allowed_headers`, `exposed_headers`, `max_age` và `supports_credentials`.

Khi browser gửi preflight `OPTIONS`, middleware phải trả các header CORS thích hợp để browser quyết định có gửi request chính/cho JavaScript đọc response hay không. Request đơn giản vẫn có thể được gửi dù script không được đọc response. Vì vậy CORS không ngăn CSRF trên endpoint nhận cookie và cũng không bảo vệ endpoint khỏi curl, mobile app hay backend khác.

### Credentials và allowlist origin

Khi cần gửi cookie giữa các origin, frontend cần bật gửi credentials, server phải trả `Access-Control-Allow-Credentials: true`, và `Access-Control-Allow-Origin` phải khớp origin được cho phép cụ thể. Không dùng wildcard `*` cùng credentials. Chỉ allow các scheme/host/port tin cậy; không phản chiếu tùy ý header `Origin` thành allow-origin. Nếu response thay đổi theo origin, đảm bảo cache/proxy tôn trọng `Vary: Origin`.

```php
// config/cors.php — ví dụ tối thiểu; thay domain bằng origin thực tế.
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => ['https://app.example.com'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'X-XSRF-TOKEN', 'X-Requested-With', 'Authorization'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
// Output: browser chỉ đọc response từ origin allowlist và được gửi credentials theo CORS policy.
```

**Bản chất.** CORS credentials quyết định browser có gửi/cho phép JavaScript đọc credentialed response hay không; allowlist origin chỉ là browser boundary, không phải authentication và không chặn curl hoặc backend khác.

**Khi dùng.** Chỉ bật credentials khi cookie/session cross-origin thật sự cần. Khai báo origin cụ thể, test preflight và request thật, đồng thời gửi `Vary: Origin` khi response thay đổi theo origin để proxy không dùng nhầm cache.

> [!WARNING]
> `Access-Control-Allow-Origin: *` không được dùng cùng credentials. Không phản chiếu tùy ý header `Origin`; một origin được allow phải thuộc trust boundary đã xác định và vẫn cần CSRF protection phù hợp.

Đây là cấu hình minh họa, không phải giá trị copy nguyên trạng: xác nhận `paths` khớp endpoint thực, method/header đúng client và cookie policy đúng domain. Tránh cho phép origin preview tùy tiện hoặc subdomain user-controlled. Credentialed CORS mở quyền đọc response có phiên đăng nhập cho origin được allowlist.

## Sanctum SPA dùng session cookie

Sanctum SPA authentication dùng Laravel session cookie, không phải personal access token. SPA và API cần chung top-level domain (có thể khác subdomain); cấu hình đúng `stateful` domains, bao gồm port khi phát triển local, và bật `$middleware->statefulApi()`.

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->statefulApi();
})
// Output: request từ SPA stateful được xử lý bằng session cookie/Sanctum stateful boundary thay vì bearer-only flow.
```

Luồng phổ biến:

1. Frontend gọi `GET /sanctum/csrf-cookie` với credentials.
2. Browser lưu session/XSRF cookie theo thuộc tính domain, path, secure và SameSite.
3. Client gửi cookie credentials và URL-decoded `XSRF-TOKEN` qua `X-XSRF-TOKEN` khi gửi login/mutation.
4. Route bảo vệ dùng `auth:sanctum`; policy vẫn quyết định quyền trên resource.

```js
axios.defaults.withCredentials = true;
axios.defaults.withXSRFToken = true;

await axios.get('https://api.example.com/sanctum/csrf-cookie');
await axios.post('https://api.example.com/login', { email, password });
// Output: browser có CSRF cookie/header và credentials; login vẫn phải qua auth/session validation của server.
```

Nếu SPA dùng subdomain, session cookie domain có thể cần `.example.com`; chỉ làm vậy khi toàn bộ subdomain trong scope đáng tin. `SameSite=None` cần `Secure` và có thể chịu giới hạn third-party cookie của browser; cùng site qua subdomain thường đơn giản hơn cấu hình cross-site thực sự. Đặt `Accept: application/json`, kiểm tra `Origin`/`Referer`, credentials, `stateful` domains, CORS path/header, cookie domain và HTTPS theo thứ tự thay vì tắt CSRF.

## Chẩn đoán lỗi thường gặp

| Triệu chứng | Kiểm tra trước | Tránh cách sửa |
| --- | --- | --- |
| Preflight bị 4xx hoặc thiếu CORS headers | `OPTIONS`, path CORS, method/header allowlist, proxy chặn OPTIONS | Mở mọi origin/header/method |
| Browser báo CORS nhưng curl thành công | Response headers, origin thực tế và redirect chain | Coi curl là bằng chứng browser policy đúng |
| Sanctum trả 401 | stateful domain + port, `statefulApi`, credentials, session cookie | Chuyển session SPA sang bearer token tự chế |
| Mutation trả 419 | gọi CSRF cookie trước, client gửi XSRF header, cookie domain/path/SameSite/Secure | Tắt CSRF middleware toàn nhóm |
| Đọc được response nhạy cảm từ origin lạ | allowlist origin, credentials, proxy/cache `Vary` | Chỉ dựa vào CORS như authorization |

## Checklist review

- [] Mutation dùng session cookie giữ CSRF defense; GET/HEAD không tạo side effect nghiệp vụ.
- [] CORS allowlist origin cụ thể; credentialed response không dùng `*`.
- [] CSRF exception chỉ áp endpoint webhook cần thiết và có signature verification.
- [] Cookie `Secure`, `HttpOnly`, `SameSite`, domain và session rotation được cấu hình theo threat model.
- [] API authorization và tenant/resource scope hoạt động độc lập với CORS/CSRF.
- [] Reverse proxy/CDN không xóa `Origin`, `Sec-Fetch-Site`, cookie hoặc CORS response headers.
- [] Browser test bao gồm preflight, cookie được lưu/gửi, CSRF failure và origin không được phép.

## Ví dụ trọng tâm

API này minh họa browser session, CSRF proof và cross-origin read policy — không phải server-to-server HTTP client.

```php
Route::post('/profile', UpdateProfileController::class)
    ->middleware(['web', 'auth']);
// Output: browser phải gửi session cookie và CSRF proof; CORS chỉ quyết định JS có đọc response hay không.
```

## So sánh API gần nghĩa

| Cơ chế | Bảo vệ điều gì | Không bảo vệ điều gì |
| --- | --- | --- |
| CSRF | Ý định request state-changing từ browser session | Không thay authorization hoặc CORS |
| CORS | Quyền JavaScript đọc response cross-origin | Không chặn curl/server-to-server |
| Sanctum `statefulApi()` | Nhận diện SPA cookie flow | Không tự cấp quyền resource |
| Webhook signature | Tính xác thực của raw payload | Không tự chống replay/double processing |

## Lưu ý khi sử dụng

Trước khi bật credentialed CORS, chốt browser origin, cookie domain/SameSite/Secure, CSRF token flow và trusted proxy. Sau đó test riêng preflight, request thật có cookie và request giả mạo từ origin không được phép.

> [!WARNING]
> CORS chỉ điều khiển browser đọc response; CSRF mới bảo vệ mutation dùng cookie. Cả hai đều không thay authentication, authorization hoặc webhook signature khi caller là curl/server-to-server.

## Tham khảo

- [CSRF Protection](https://laravel.com/framework/docs/13.x/csrf)
- [Laravel Sanctum: SPA Authentication](https://laravel.com/framework/docs/13.x/sanctum#spa-authentication)
- [Middleware](https://laravel.com/framework/docs/13.x/middleware)
- [Configuration](https://laravel.com/framework/docs/13.x/configuration)
- [Laravel Cashier: webhook signature verification](https://laravel.com/framework/docs/13.x/billing#handling-stripe-webhooks)
- [Stripe: verify webhook signatures](https://docs.stripe.com/webhooks/signature)
- [Stripe: webhook delivery and recovery](https://docs.stripe.com/events/manage-webhook-endpoints)

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
