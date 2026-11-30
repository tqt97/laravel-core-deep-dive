# Sessions, cookies, redirects và URLs

## Session API

`session()->get`, `put`, `flash`, `reflash`, `regenerate` và `invalidate` không cùng một semantics. `flash` dành cho request kế tiếp; `regenerate` đổi session ID để chống fixation; `invalidate` xóa state và thường đi cùng logout.

```php
$request->session()->regenerate();
$request->session()->put('intended_after_login', $request->url());

return redirect()->intended(route('dashboard'));
```

## Cookie contract

Cookie cần kiểm tra `Secure`, `HttpOnly`, `SameSite`, domain, path và lifetime. Browser policy, CORS credentials và proxy TLS có thể làm behavior khác local. Không đặt access token nhạy cảm vào cookie nếu không hiểu CSRF boundary.

## Redirect và URL

`redirect()->route`, `back`, `intended` và `away` biểu đạt ý định khác nhau. `url()`, `route()` và `URL::signedRoute()` cần giữ host/scheme đúng sau reverse proxy; signed URL bảo vệ integrity/expiry, không thay authorization resource.

## Kiểm thử

Assert status, `Location`, `Set-Cookie`, session state và không có open redirect. Với login/logout, kiểm tra session ID đổi, token/cookie cũ vô hiệu và intended URL chỉ thuộc allowlist khi cần.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by sessions cookies redirects urls. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a session rotates while a browser reuses an old cookie or redirect target. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của sessions cookies redirects urls là the state transition and correlation evidence for sessions cookies redirects urls. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
