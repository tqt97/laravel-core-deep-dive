# Security response headers và Content Security Policy trong Laravel


> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Header chỉ có tác dụng khi được browser/proxy nhận đúng; cần kiểm tra nonce, TLS termination, cache và rollout policy end-to-end.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn header theo rủi ro](#chon-header-theo-rui-ro)
- [CSP: bắt đầu ở Report-Only](#csp-bat-dau-o-report-only)
- [Tích hợp nonce với Laravel Vite](#tich-hop-nonce-voi-laravel-vite)
- [HSTS, proxy TLS và subdomain](#hsts-proxy-tls-va-subdomain)
- [Response headers theo loại endpoint](#response-headers-theo-loai-endpoint)
- [Checklist trước khi enforce](#checklist-truoc-khi-enforce)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Vite::useCspNonce()` | Tạo nonce và gắn vào asset tags do Vite render | Gọi trước `@vite`; nonce phải khớp CSP header và không cache HTML sai scope |
| `Vite::cspNonce()` | Đọc nonce hiện tại để dùng trong header/inline tag | Không tự tạo policy; inline code tự viết vẫn phải gắn nonce |
| `withHeaders([...])` | Đặt nhiều header trên response | Phải return response; kiểm tra precedence với proxy/CDN |
| `header($name, $value)` | Đặt một header đơn lẻ | Laravel không validate policy value; tránh phản chiếu input client |
| `Content-Security-Policy` | Chặn nguồn script/style/frame/connect không hợp lệ | `frame-ancestors` khác `frame-src`; rollout Report-Only trước |
| `Strict-Transport-Security` | Ép browser dùng HTTPS sau khi đã trust TLS | Chỉ bật `includeSubDomains` khi toàn bộ subdomain an toàn |

## Chọn header theo rủi ro

| Header | Giá trị / mục đích | Bẫy triển khai |
| --- | --- | --- |
| `Content-Security-Policy` | Giới hạn script/style/image/connect/frame/resource sources; `frame-ancestors` chống clickjacking | Policy sai có thể chặn app; `unsafe-inline`/`unsafe-eval` làm yếu CSP |
| `Strict-Transport-Security` | Yêu cầu browser chỉ truy cập HTTPS sau lần truy cập an toàn | Chỉ phát trên HTTPS; `includeSubDomains` ảnh hưởng mọi subdomain |
| `X-Content-Type-Options: nosniff` | Ngăn browser MIME sniff một số resource | Server phải trả đúng `Content-Type` |
| `Referrer-Policy` | Giới hạn URL/referrer gửi sang site khác | Không dùng để che query credential; không đặt secret trong URL |
| `Permissions-Policy` | Tắt/giới hạn browser features không dùng | Danh sách directive thay đổi theo feature/browser; cần chọn theo sản phẩm |
| `Cache-Control: no-store` | Không lưu response nhạy cảm như token/session/security settings | Không áp dụng đại trà cho asset/public response có cache hợp lệ |

`X-Frame-Options` có thể hỗ trợ browser cũ; với CSP hiện đại dùng `frame-ancestors` (directive này không được gửi qua `<meta>`). `frame-src` kiểm soát frame mà trang tải, còn `frame-ancestors` kiểm soát site nào được nhúng trang của bạn. API JSON cần đúng media type và cache policy, nhưng CSP chủ yếu bảo vệ document browser.

## CSP: bắt đầu ở Report-Only

Một policy khởi điểm có thể giới hạn mặc định, cấm plugin object, giới hạn base/form, và không cho framing. Đây chỉ là khung để thiết kế; danh sách origin phải phản ánh Vite/CDN, analytics, payment, font, image, WebSocket và embed thực tế:

```http
Content-Security-Policy-Report-Only: default-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'; script-src 'self' 'nonce-{random-per-response}'; style-src 'self' 'nonce-{random-per-response}'; img-src 'self' data:; font-src 'self'; connect-src 'self' https://api.example.com wss://realtime.example.com
// Output: browser chỉ report violation theo policy; chưa block resource vì header đang ở Report-Only.
```

Triển khai theo vòng lặp:

1. Bắt đầu bằng `Content-Security-Policy-Report-Only`; thu violation report an toàn và tìm nguồn hợp lệ.
2. Loại inline script/style không cần thiết; dùng nonce ngẫu nhiên mới mỗi response cho inline code cần giữ hoặc hash cho nội dung tĩnh bất biến. Thêm CDN/font/image origin cụ thể vào đúng directive nếu ứng dụng thực sự dùng chúng.
3. Thêm nguồn theo directive hẹp nhất; tránh allowlist wildcard, `https:` toàn cục, `unsafe-inline` và `unsafe-eval` chỉ để hết lỗi console.
4. Test trang login, checkout, upload, admin, Vite dev/HMR và production build; kiểm tra report endpoint chống spam/PII.
5. Chuyển sang `Content-Security-Policy` enforce khi vi phạm đã được giải quyết; tiếp tục theo dõi sau deploy.

Nonce phải khó đoán, duy nhất theo response và đồng nhất giữa CSP header với đúng thẻ `<script>/<style>`. Không cache HTML cùng nonce giữa người dùng; nếu CDN cache document, cần bypass/private cache hoặc chiến lược edge thay nonce an toàn. CSP giảm tác động một số XSS nhưng không làm nội dung unescaped trở nên an toàn.

#### `Content-Security-Policy`

```php
$policy = "default-src 'self'; object-src 'none'; frame-ancestors 'none'; script-src 'self' 'nonce-{$nonce}'";

return $response->withHeader('Content-Security-Policy', $policy);
// Output: browser enforce policy; script không cùng origin hoặc không có nonce bị chặn.
```

**Bản chất.** `Content-Security-Policy` là browser policy trên response document; nó giới hạn nguồn script/style/connect/frame nhưng không sửa lỗi escaping, XSS server-side hay authorization. `frame-ancestors` kiểm soát ai được nhúng trang, khác `frame-src` là trang được tải frame nào.

**Khi dùng.** Bắt đầu bằng Report-Only để thu violation, sau đó enforce với allowlist hẹp/nonce/hash. Tách policy cho HTML và API, review Vite/HMR, analytics, payment, WebSocket và CDN trước khi bật production.

> [!WARNING]
> `unsafe-inline`, `unsafe-eval`, wildcard và `https:` toàn cục có thể làm policy gần như vô nghĩa. Test cả browser path thành công và asset bị chặn; header ở proxy/CDN có thể làm policy cuối khác Laravel.

## Tích hợp nonce với Laravel Vite


#### `Vite::useCspNonce()`

```php
use Illuminate\Support\Facades\Vite;
Vite::useCspNonce();
$nonce = Vite::cspNonce();
// Output: Laravel thiết lập nonce cho request hiện tại; dùng cùng nonce khi tạo CSP header.
```

**Bản chất.** `useCspNonce()` thiết lập/đảm bảo nonce cho request render hiện tại; nonce phải khớp CSP header và không được cache giữa request.

**Khi dùng.** Gọi trước khi render view hoặc `@vite` để nonce được tạo trong đúng request lifecycle; sau đó dùng `cspNonce()` để đưa cùng giá trị vào CSP header/inline asset.

> [!NOTE]
> Assert nonce trong `script nonce="..."` trùng chính xác nonce trong CSP header của cùng response. Gọi `useCspNonce()` trước view render và không cache HTML giữa request; nonce hợp lệ nhưng khác request vẫn khiến browser chặn script.

#### `Vite::cspNonce()`

```php
use Illuminate\Support\Facades\Vite;
$nonce = Vite::cspNonce();

echo "<script nonce=\"{$nonce}\">window.appReady = true;</script>";
// Output: inline script nhận cùng nonce đã được middleware đưa vào CSP header.
```

**Bản chất.** `cspNonce()` đọc nonce hiện tại để gắn vào inline script/style; gọi ngoài render request có thể trả thiếu context.

**Khi dùng.** Dùng trong Blade/HTML generation sau khi `useCspNonce()` đã chạy; không tự sinh nonce mới ở view và không lưu giá trị này vào cache dùng chung.

> [!NOTE]
> `cspNonce()` chỉ đọc nonce của request hiện tại. Gọi trước `useCspNonce()` hoặc dùng nonce từ request khác sẽ tạo mismatch giữa HTML và CSP header.

Laravel Vite cung cấp `Vite::useCspNonce()` và `Vite::cspNonce()`. Gọi trước khi render view để directive `@vite` thêm nonce vào script/style tags do Vite tạo; nếu dùng `@routes` của Ziggy, chuyển cùng nonce cho directive. Thẻ inline tự viết trong Blade không tự được Vite tạo, nên phải gắn nonce rõ ràng hoặc loại bỏ inline code.

```php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class AddContentSecurityPolicyHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();
        // Output: nonce được tạo trong request scope để Blade/Vite dùng cùng giá trị trong response hiện tại.

        $response = $next($request);
        $nonce = Vite::cspNonce();

        return $response->withHeaders([
            'Content-Security-Policy-Report-Only' => implode('; ', [
                "default-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "frame-ancestors 'none'",
                "form-action 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'nonce-{$nonce}'",
            ]),
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);
    }
}
```

Đăng ký middleware ở route/group trả HTML cần policy, đặt trước view rendering để Vite biết nonce. Nếu HMR hoặc external resource cần thêm source, chỉnh directive có chủ đích. Khi enforcement, đổi tên header thành `Content-Security-Policy` sau khi đã thu hẹp violation; không duy trì hai policy khác nhau ngoài mục đích chuyển tiếp vì browser sẽ áp đồng thời và lấy policy nghiêm hơn.

## HSTS, proxy TLS và subdomain

HSTS chỉ được tin khi browser nhận header qua HTTPS; redirect HTTP→HTTPS vẫn cần ở edge/server. Ví dụ bắt đầu với host hiện tại:

```http
Strict-Transport-Security: max-age=300
// Output: browser ghi nhớ chỉ truy cập host qua HTTPS trong 300 giây; header chỉ có hiệu lực khi nhận qua HTTPS.
```

Sau khi xác nhận HTTPS ổn định, tăng `max-age` theo rollout plan. Chỉ thêm `includeSubDomains` khi **mọi** subdomain, kể cả service cũ/tenant/custom domain, luôn hỗ trợ HTTPS; cân nhắc kỹ preload vì trình duyệt có thể tiếp tục ép HTTPS sau khi cấu hình server đổi. Nếu TLS kết thúc ở load balancer, cấu hình edge hoặc đảm bảo Laravel nhận forwarded scheme từ proxy được trust; không suy ra HTTPS từ `X-Forwarded-Proto` tùy ý do client gửi.

#### `Strict-Transport-Security`

```php
return $response->withHeader(
    'Strict-Transport-Security',
    'max-age=300',
);
// Output: browser ghi nhớ chỉ truy cập host qua HTTPS trong 300 giây.
```

**Bản chất.** HSTS là policy do browser ghi nhớ sau khi nhận qua HTTPS; nó không mã hóa request đầu tiên, không sửa TLS certificate và không áp dụng cho client không phải browser. `includeSubDomains` mở rộng blast radius sang toàn bộ subdomain.

**Khi dùng.** Rollout `max-age` ngắn trước, theo dõi redirect/certificate/custom domain, rồi tăng dần. Chỉ dùng `includeSubDomains`/preload khi toàn bộ hostname thuộc trust boundary và có HTTPS ổn định.

> [!WARNING]
> Gửi HSTS qua HTTP không tạo protection và bật preload sai có thể làm domain không thể truy cập cho tới khi policy hết hạn. Test header ở edge HTTPS thật, không chỉ response trong app.

## Response headers theo loại endpoint


#### `withHeaders()`

```php
$response = response()->json(['ok' => true])
    ->withHeaders([
        'Cache-Control' => 'no-store',
        'X-Content-Type-Options' => 'nosniff',
    ]);

// Output: header đi cùng response hiện tại; không ảnh hưởng request khác.
```

**Bản chất.** `withHeaders()` trả về response đã gắn nhiều header cùng lúc. Nó phù hợp với response cụ thể hoặc middleware sau `$next($request)`; header không có hiệu lực nếu response không được return.

**Khi dùng.** Dùng cho chính sách có scope rõ như JSON nhạy cảm hoặc HTML cần CSP. Không dùng `no-store` đại trà cho asset public, và cần kiểm tra header cuối sau reverse proxy/CDN.

> [!NOTE]
> Header cuối có thể bị middleware, reverse proxy hoặc CDN ghi đè. Assert response ở edge cho `Cache-Control`, CSP, CORS và `Set-Cookie`; chỉ merge value do application kiểm soát, không copy toàn bộ header từ request client.

#### `header()`

```php
$response = response('download-ready')
    ->header('Content-Disposition', 'inline')
    ->header('X-Content-Type-Options', 'nosniff');

// Output: mỗi lần gọi đặt hoặc thay giá trị của một header trên response.
```

**Bản chất.** `header($name, $value)` là dạng đặt một header đơn lẻ trên response. Laravel không tự kiểm tra policy của value; ứng dụng phải chịu trách nhiệm syntax và security semantics.

**Khi dùng.** Dùng khi chỉ một header cần thay đổi hoặc value được tính theo request. Với policy chung, middleware chuyên biệt dễ audit hơn; không phản chiếu nguyên trạng header do client gửi vào response.

> [!NOTE]
> Test header value khi response đi qua exception path, redirect và reverse proxy; một lần `header()` đúng ở controller chưa chứng minh mọi đường trả response đều có policy. Header lặp lại nhiều route nên đưa vào middleware để có một nơi audit.

| Endpoint | Hướng cấu hình | Vì sao |
| --- | --- | --- |
| HTML có đăng nhập | CSP, HSTS (HTTPS), `nosniff`, Referrer-Policy; cookie session Secure/HttpOnly/SameSite | Browser document và credential boundary |
| JSON chứa dữ liệu riêng tư/token | `Cache-Control: no-store` phù hợp; content type JSON; không echo request secrets | Ngăn cache ngoài ý muốn và MIME confusion |
| Public immutable asset | Cache có thời hạn/versioning; không bắt buộc `no-store` | Tối ưu cache public không đồng nghĩa lộ dữ liệu |
| Download nhạy cảm | Authorization trước stream, `private`/`no-store` tùy dữ liệu, filename/content type rõ | Không để proxy/browser chia sẻ file nhầm |
| CORS response | CORS allowlist/credentials và `Vary: Origin` theo policy | CORS điều khiển browser cross-origin; không phải CSP hoặc authorization |

Tránh thêm header tùy tiện qua middleware global nếu chỉ một nhóm route cần. Middleware có thể dùng `withHeaders()`/`header()` trên response; proxy/CDN có thể xóa hoặc ghi đè headers, nên xác minh response cuối ở edge. Không gửi CSP/HSTS như giải pháp cho lỗi authorization hoặc CSRF.

## Checklist trước khi enforce

- [] CSP ban đầu ở Report-Only; report endpoint có rate limit, không lưu report payload nhạy cảm nguyên dạng.
- [] Nonce được tạo per response, gắn cùng giá trị vào header và thẻ, không bị cache dùng lại.
- [] Không còn `unsafe-eval`/`unsafe-inline` trừ ngoại lệ đã được đánh giá và giới hạn.
- [] `frame-ancestors` phản ánh chính sách embed; kiểm tra luồng payment/identity iframe nếu có.
- [] HSTS chỉ bật khi HTTPS/proxy trust đúng; chưa bật subdomains/preload khi chưa kiểm kê toàn bộ host.
- [] Headers không xung đột giữa Laravel, ingress, CDN và web server.
- [] Test header cho HTML, JSON/API, redirect, exception, stream và download; xem response thực qua production-like proxy.

## Ví dụ trọng tâm

API này minh họa response security headers và nonce phải cùng request với CSP policy.

```php
return $next($request)->withHeaders([
    'Content-Security-Policy' => "script-src 'self' 'nonce-" . Vite::cspNonce() . "'",
    'X-Content-Type-Options' => 'nosniff',
]);
// Output: browser nhận CSP và nosniff trên cùng response; nonce không được cache giữa request.
```

## So sánh API gần nghĩa

| Cơ chế/API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| CSP | Giới hạn script/style/resource execution | Cần rollout Report-Only rồi enforce |
| CSP nonce | Cho phép inline asset cụ thể | Phải cùng request với CSP header, không cache nonce |
| HSTS | Ép browser dùng HTTPS | Chỉ có ý nghĩa sau khi TLS/proxy topology đúng |
| `withHeaders()` / `header()` | Gắn header response | Không thay escaping, auth, TLS hoặc cookie policy |

## Lưu ý khi sử dụng

> [!WARNING]
> Nếu response vẫn chứa HTML chưa escape, cho phép origin tùy ý, chạy sau TLS termination sai hoặc cache nhầm theo tenant, security header không cứu được boundary đó. Kiểm tra header cuối ở edge và test cả response thành công, redirect lẫn exception; vẫn giữ escaping, authorization, TLS và cookie policy riêng.

## Tham khảo

- [Laravel Vite: Content Security Policy nonce](https://laravel.com/framework/docs/vite#content-security-policy-csp-nonce)
- [OWASP Content Security Policy Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Content_Security_Policy_Cheat_Sheet.html)
- [OWASP HTTP Headers Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html)
- [MDN: CSP `frame-ancestors`](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/frame-ancestors)
- [MDN: Strict-Transport-Security](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Strict-Transport-Security)

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
