# Sessions, cookies, redirects và URLs

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; session driver, browser policy, proxy và client behavior cần kiểm chứng runtime.

> [!IMPORTANT]
> Session, cookie, redirect và signed URL là các state/transport boundary khác nhau. Integrity hoặc encoding không tự cấp authorization.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Session lifecycle](#session-lifecycle)
- [Cookie contract](#cookie-contract)
- [Redirect và URL generation](#redirect-va-url-generation)
- [Signed URL](#signed-url)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `session()->get()` / `put()` | Đọc/ghi server-side session state | Driver, serialization và concurrent request ảnh hưởng semantics |
| `flash()` / `reflash()` | State tạm cho request kế tiếp | Không dùng cho token/permission/persistent state |
| `regenerate()` | Đổi session ID, giữ data | Cần gọi sau identity change để chống fixation |
| `invalidate()` | Kết thúc session và xóa state | Logout cần xử lý CSRF/remember cookie phù hợp |
| `cookie()` / `withCookie()` | Tạo/gắn `Set-Cookie` response | Secure/HttpOnly/SameSite/domain/path/browser policy |
| `redirect()->route()` | Redirect tới named route | Browser/API client follow khác nhau; cần status/Location assertion |
| `url()` / `route()` | Tạo URL string | Không tạo response, sign hoặc authorize |
| `URL::temporarySignedRoute()` | URL có integrity và expiry | Không thay resource authorization hoặc revoke tức thời |

## Session lifecycle

#### `session()->get()` và `put()`

```php
$request->session()->put('checkout_id', $checkoutId);
$stored = $request->session()->get('checkout_id');
// Output: stored = checkout ID trong session hiện tại; persistence phụ thuộc session driver/save lifecycle.
```

**Bản chất.** `put()` ghi server-side session state; `get()` đọc state với optional default. Session được persist theo driver và request lifecycle, không phải database transaction tự động.

**Khi dùng.** Dùng cho state nhỏ cần đi qua request như wizard/flash metadata; không lưu object lớn, secret không cần thiết hoặc state cần consistency transaction mạnh.

> [!WARNING]
> Concurrent requests có thể ghi đè session tùy driver/locking. Test serialization, session size, concurrent update và behavior khi driver unavailable.

#### `flash()` và `reflash()`

```php
$request->session()->flash('status', 'Đã lưu');
$request->session()->reflash();
// Output: status được đánh dấu tồn tại cho request kế tiếp; reflash kéo dài flash data thêm một request.
```

**Bản chất.** `flash()` ghi temporary data cho request sau; `reflash()` gia hạn toàn bộ flash data hiện có. Chúng không phải persistent session state.

**Khi dùng.** Dùng cho status message/validation notice sau redirect.

> [!NOTE]
> Không dùng flash cho token, permission hoặc dữ liệu cần tồn tại qua nhiều request. Test request count: flash biến mất nếu không reflash đúng lifecycle.

#### `regenerate()`

```php
$request->session()->regenerate();
// Output: session ID mới được phát hành; session data hiện tại vẫn được giữ.
```

**Bản chất.** `regenerate()` đổi session identifier mà không chủ ý xóa data, thường dùng khi principal/authentication thay đổi.

**Khi dùng.** Gọi sau login/privilege elevation để giảm session fixation risk; giữ data cần thiết sau rotate.

> [!IMPORTANT]
> Assert session ID cũ không còn được chấp nhận và data hợp lệ vẫn tồn tại. Rotate ID không thay authorization hoặc revoke mọi credential khác.

#### `invalidate()`

```php
$request->session()->invalidate();
// Output: session hiện tại bị kết thúc, data bị xóa và lifecycle mới được khởi tạo theo framework.
```

**Bản chất.** `invalidate()` kết thúc session state hiện tại, khác `regenerate()` chỉ đổi ID và giữ data.

**Khi dùng.** Dùng khi logout hoặc cần xóa toàn bộ server-side session state.

> [!WARNING]
> Logout còn có thể cần regenerate CSRF token, quên remember cookie và revoke token/session ở hệ thống khác. Xóa một key không tương đương invalidate.

## Cookie contract

#### `cookie()` và `withCookie()`

```php
$response = response()->json(['ok' => true])
    ->withCookie(cookie(
        'flow', 'started', 10,
        path: '/', secure: true, httpOnly: true, raw: false, sameSite: 'lax',
    ));
// Output: response có Set-Cookie với Max-Age/lifetime và security flags đã khai báo.
```

**Bản chất.** `cookie()` tạo cookie object; `withCookie()` gắn nó vào response `Set-Cookie`. Cookie state nằm ở browser/client, chịu domain/path/Secure/HttpOnly/SameSite và CORS credential policy.

**Khi dùng.** Dùng cookie cho state nhỏ phù hợp client-side/session identifier; đặt flags theo threat model và deployment HTTPS.

> [!WARNING]
> `HttpOnly` không chống CSRF; `SameSite` không giải quyết mọi cross-site flow. Test browser thật sau reverse proxy TLS, domain/path, expiry và CORS credentials; không đưa secret tùy ý vào cookie không mã hóa phù hợp.

## Redirect và URL generation

#### `redirect()->route()`

```php
return redirect()->route('checkout.show', ['checkout' => $checkout])
    ->with('status', 'Đã cập nhật');
// Output: redirect response, thường 302, có Location tới named route và flash status cho request sau.
```

**Bản chất.** API tạo HTTP redirect từ route name/parameters; `Location` là contract chính và browser/client quyết định follow.

**Khi dùng.** Dùng cho browser PRG flow hoặc canonical navigation. API client nên nhận JSON contract rõ thay vì phụ thuộc redirect.

> [!NOTE]
> Test status, Location, flash state và behavior khi client không follow redirect. `back()` phụ thuộc Referer; `away()` cần host allowlist.

#### `url()` và `route()`

```php
$absolute = url('/orders/'.$order->id);
$named = route('orders.show', ['order' => $order]);
// Output: hai giá trị là URL string; route() dùng named-route parameter contract, không tạo response.
```

**Bản chất.** `url()` dựng URL từ path; `route()` serialize parameter theo named route và binding key. Cả hai không sign, authorize hay kiểm tra user có quyền xem resource.

**Khi dùng.** Dùng `route()` cho URL nội bộ có route contract; dùng `url()` khi path thực sự là input cố định/known.

> [!WARNING]
> Proxy scheme/host sai có thể sinh URL nội bộ hoặc `http`. Cấu hình trusted proxy/app URL và test parameter thiếu, binding key, host/scheme production.

## Signed URL

#### `URL::temporarySignedRoute()`

```php
$url = URL::temporarySignedRoute(
    'unsubscribe',
    now()->addMinutes(30),
    ['user' => $user->id],
);
// Output: URL có signature và expires; middleware signed có thể reject URL bị sửa/hết hạn.
```

**Bản chất.** Signed route bảo vệ integrity của URL parameters bằng app key; temporary variant thêm expiry. Middleware `signed` không tự authorize resource hoặc ngăn replay trước expiry.

**Khi dùng.** Dùng cho unsubscribe/download/action link không cần session khi capability tạm thời phù hợp.

> [!IMPORTANT]
> Signature không làm URL bí mật; URL có thể xuất hiện trong log/referrer. Handler vẫn kiểm tra user/resource scope, trạng thái và replay policy; revoke tức thời cần cơ chế riêng.

## Flow tham khảo

```php
$request->session()->regenerate();
$request->session()->put('checkout_id', $checkoutId);

return redirect()->route('checkout.show')
    ->withCookie(cookie('flow', 'started', 10, secure: true, httpOnly: true, sameSite: 'lax'));
// Output: session ID mới, checkout state lưu server-side, response có Location và Set-Cookie flags.
```

Test flow bằng session assertion, Location, Set-Cookie attributes và authorization. Status 302 một mình không chứng minh browser sẽ lưu cookie hoặc request kế tiếp đọc đúng session.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| State server-side qua nhiều request | `session()->put/get()` | Cookie client-side chịu size/browser policy |
| Status sau redirect kế tiếp | `flash()` | Persistent put giữ state lâu hơn cần thiết |
| Login/privilege elevation | `regenerate()` | Không invalidate data cần giữ |
| Logout toàn bộ session | `invalidate()` | Xóa một key không kết thúc session |
| Browser state nhỏ qua response | `cookie()` + `withCookie()` | Session không diễn đạt client flags |
| Browser navigation nội bộ | `redirect()->route()` | `route()` chỉ tạo URL string |
| Tạo URL nội bộ | `route()` | Không có redirect/status |
| Link integrity/expiry | `temporarySignedRoute()` | Không thay authorization/revoke |

## Giới hạn bằng chứng

- **Static evidence:** session lifecycle, cookie flags, redirect/URL contract và signed integrity được đối chiếu với rule và Laravel docs.
- **Chưa có runtime evidence:** chưa chạy browser, session driver concurrency, reverse proxy TLS, CORS credential, signed replay hoặc remember-cookie logout.
- **Khi tích hợp:** test fixation, concurrent session write, Set-Cookie attributes, host/scheme, open redirect, signed expiry/replay và logout completeness.

## Tham khảo

- [Session Laravel 13](https://laravel.com/docs/13.x/session)
- [HTTP Responses Laravel 13](https://laravel.com/docs/13.x/responses)
- [URL Generation Laravel 13](https://laravel.com/docs/13.x/urls)
- [CSRF Laravel 13](https://laravel.com/docs/13.x/csrf)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
