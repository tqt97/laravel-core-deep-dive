# CSRF, CORS và ranh giới bảo mật trên trình duyệt

> Laravel 13.44.1 · Đối chiếu tài liệu/framework `13.x` ngày 29-11-2026. CORS là chính sách của trình duyệt; nó không thay authentication, authorization hay CSRF protection.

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
```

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
```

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
```

Đây là cấu hình minh họa, không phải giá trị copy nguyên trạng: xác nhận `paths` khớp endpoint thực, method/header đúng client và cookie policy đúng domain. Tránh cho phép origin preview tùy tiện hoặc subdomain user-controlled. Credentialed CORS mở quyền đọc response có phiên đăng nhập cho origin được allowlist.

## Sanctum SPA dùng session cookie

Sanctum SPA authentication dùng Laravel session cookie, không phải personal access token. SPA và API cần chung top-level domain (có thể khác subdomain); cấu hình đúng `stateful` domains, bao gồm port khi phát triển local, và bật `$middleware->statefulApi()`.

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->statefulApi();
})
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

- [ ] Mutation dùng session cookie giữ CSRF defense; GET/HEAD không tạo side effect nghiệp vụ.
- [ ] CORS allowlist origin cụ thể; credentialed response không dùng `*`.
- [ ] CSRF exception chỉ áp endpoint webhook cần thiết và có signature verification.
- [ ] Cookie `Secure`, `HttpOnly`, `SameSite`, domain và session rotation được cấu hình theo threat model.
- [ ] API authorization và tenant/resource scope hoạt động độc lập với CORS/CSRF.
- [ ] Reverse proxy/CDN không xóa `Origin`, `Sec-Fetch-Site`, cookie hoặc CORS response headers.
- [ ] Browser test bao gồm preflight, cookie được lưu/gửi, CSRF failure và origin không được phép.

## Nguồn chính thức

- [CSRF Protection](https://laravel.com/framework/docs/13.x/csrf)
- [Laravel Sanctum: SPA Authentication](https://laravel.com/framework/docs/13.x/sanctum#spa-authentication)
- [Middleware](https://laravel.com/framework/docs/13.x/middleware)
- [Configuration](https://laravel.com/framework/docs/13.x/configuration)
- [Laravel Cashier: webhook signature verification](https://laravel.com/framework/docs/13.x/billing#handling-stripe-webhooks)
- [Stripe: verify webhook signatures](https://docs.stripe.com/webhooks/signature)
- [Stripe: webhook delivery and recovery](https://docs.stripe.com/events/manage-webhook-endpoints)
