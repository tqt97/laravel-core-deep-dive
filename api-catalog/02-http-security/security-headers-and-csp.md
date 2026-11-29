# Security response headers và Content Security Policy trong Laravel

> Laravel 13.44.1 · Đối chiếu Laravel Vite docs và OWASP Cheat Sheets ngày 29-11-2026. Các header là defense-in-depth; không thay output escaping, authorization, TLS, cookie policy hoặc xử lý XSS đúng.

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
```

Triển khai theo vòng lặp:

1. Bắt đầu bằng `Content-Security-Policy-Report-Only`; thu violation report an toàn và tìm nguồn hợp lệ.
2. Loại inline script/style không cần thiết; dùng nonce ngẫu nhiên mới mỗi response cho inline code cần giữ hoặc hash cho nội dung tĩnh bất biến. Thêm CDN/font/image origin cụ thể vào đúng directive nếu ứng dụng thực sự dùng chúng.
3. Thêm nguồn theo directive hẹp nhất; tránh allowlist wildcard, `https:` toàn cục, `unsafe-inline` và `unsafe-eval` chỉ để hết lỗi console.
4. Test trang login, checkout, upload, admin, Vite dev/HMR và production build; kiểm tra report endpoint chống spam/PII.
5. Chuyển sang `Content-Security-Policy` enforce khi vi phạm đã được giải quyết; tiếp tục theo dõi sau deploy.

Nonce phải khó đoán, duy nhất theo response và đồng nhất giữa CSP header với đúng thẻ `<script>/<style>`. Không cache HTML cùng nonce giữa người dùng; nếu CDN cache document, cần bypass/private cache hoặc chiến lược edge thay nonce an toàn. CSP giảm tác động một số XSS nhưng không làm nội dung unescaped trở nên an toàn.

## Tích hợp nonce với Laravel Vite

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
```

Sau khi xác nhận HTTPS ổn định, tăng `max-age` theo rollout plan. Chỉ thêm `includeSubDomains` khi **mọi** subdomain, kể cả service cũ/tenant/custom domain, luôn hỗ trợ HTTPS; cân nhắc kỹ preload vì trình duyệt có thể tiếp tục ép HTTPS sau khi cấu hình server đổi. Nếu TLS kết thúc ở load balancer, cấu hình edge hoặc đảm bảo Laravel nhận forwarded scheme từ proxy được trust; không suy ra HTTPS từ `X-Forwarded-Proto` tùy ý do client gửi.

## Response headers theo loại endpoint

| Endpoint | Hướng cấu hình | Vì sao |
| --- | --- | --- |
| HTML có đăng nhập | CSP, HSTS (HTTPS), `nosniff`, Referrer-Policy; cookie session Secure/HttpOnly/SameSite | Browser document và credential boundary |
| JSON chứa dữ liệu riêng tư/token | `Cache-Control: no-store` phù hợp; content type JSON; không echo request secrets | Ngăn cache ngoài ý muốn và MIME confusion |
| Public immutable asset | Cache có thời hạn/versioning; không bắt buộc `no-store` | Tối ưu cache public không đồng nghĩa lộ dữ liệu |
| Download nhạy cảm | Authorization trước stream, `private`/`no-store` tùy dữ liệu, filename/content type rõ | Không để proxy/browser chia sẻ file nhầm |
| CORS response | CORS allowlist/credentials và `Vary: Origin` theo policy | CORS điều khiển browser cross-origin; không phải CSP hoặc authorization |

Tránh thêm header tùy tiện qua middleware global nếu chỉ một nhóm route cần. Middleware có thể dùng `withHeaders()`/`header()` trên response; proxy/CDN có thể xóa hoặc ghi đè headers, nên xác minh response cuối ở edge. Không gửi CSP/HSTS như giải pháp cho lỗi authorization hoặc CSRF.

## Checklist trước khi enforce

- [ ] CSP ban đầu ở Report-Only; report endpoint có rate limit, không lưu report payload nhạy cảm nguyên dạng.
- [ ] Nonce được tạo per response, gắn cùng giá trị vào header và thẻ, không bị cache dùng lại.
- [ ] Không còn `unsafe-eval`/`unsafe-inline` trừ ngoại lệ đã được đánh giá và giới hạn.
- [ ] `frame-ancestors` phản ánh chính sách embed; kiểm tra luồng payment/identity iframe nếu có.
- [ ] HSTS chỉ bật khi HTTPS/proxy trust đúng; chưa bật subdomains/preload khi chưa kiểm kê toàn bộ host.
- [ ] Headers không xung đột giữa Laravel, ingress, CDN và web server.
- [ ] Test header cho HTML, JSON/API, redirect, exception, stream và download; xem response thực qua production-like proxy.

## Nguồn

- [Laravel Vite: Content Security Policy nonce](https://laravel.com/framework/docs/vite#content-security-policy-csp-nonce)
- [OWASP Content Security Policy Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Content_Security_Policy_Cheat_Sheet.html)
- [OWASP HTTP Headers Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html)
- [MDN: CSP `frame-ancestors`](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Content-Security-Policy/frame-ancestors)
- [MDN: Strict-Transport-Security](https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Strict-Transport-Security)
