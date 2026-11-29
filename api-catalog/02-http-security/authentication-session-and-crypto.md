# Authentication, Session, Hashing và Encryption

> Laravel 13.44.1 · Đối chiếu tài liệu chính thức ngày 29-11-2026. Ví dụ tập trung web/session guard; API token/Sanctum, OAuth và starter kit có contract riêng. Snippets chưa chạy trên runtime của repo.

## 1. Authentication không phải Authorization

Authentication xác định principal; Authorization kiểm tra principal có được làm việc trên resource hay không. `auth` middleware chỉ yêu cầu đăng nhập. Dùng Policy/Gate cho quyền trên từng model/action; xem [API Authorization và routing](authorization-and-routing.md).

Social login OAuth là flow khác password/session login; xem [Socialite và OAuth](../06-first-party-packages/socialite-oauth.md) để xử lý provider identity, `state`, account linking và secret token an toàn. Với API token/JWT, Sanctum và Passport, xem bài [API authentication chuyên sâu](api-authentication-tokens-jwt-and-passport.md) và phần tóm tắt [Precognition/Pennant/Scout/Sanctum](../06-first-party-packages/precognition-pennant-scout-sanctum.md).

## 2. Login bằng session guard

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

$credentials = $request->validate([
    'email' => ['required', 'email'],
    'password' => ['required', 'string'],
]);

if (! Auth::attempt($credentials, $request->boolean('remember'))) {
    return back()->withErrors(['email' => 'Thông tin đăng nhập không hợp lệ.'])
        ->onlyInput('email');
}

$request->session()->regenerate();

return redirect()->intended('/dashboard');
```

- `Auth::attempt($credentials, $remember)`: tìm user theo credential fields, so sánh password đã hash và mở authenticated session khi hợp lệ; không tự hash password đầu vào trước khi gọi.
- Có thể thêm điều kiện query như `active => true` hoặc closure; dùng `attemptWhen` khi quyết định cần kiểm tra thêm potential user. Không đưa dữ liệu tùy ý từ client thành query condition.
- `Auth::guard('admin')`: chọn guard đã cấu hình; guard và provider xác định cách xác thực/model khác nhau.
- `Auth::login($user)` / `loginUsingId(...)`: đăng nhập instance/ID đã tin cậy; không dùng thay credential verification của login form.
- `Auth::once($credentials)`: xác thực cho request hiện tại, không dùng session/cookie và không dispatch Login event; phù hợp middleware stateless chuyên biệt, không phải API token framework.
- `Auth::check()`, `guest()`, `user()`, `id()`, `viaRemember()`: truy vấn trạng thái hiện tại; gọi trong guard/request context phù hợp.

Login endpoint phải có rate limit trước `Auth::attempt()`: thường kết hợp bucket theo IP và username đã canonicalize, trả lỗi chung để giảm enumeration, và dùng shared/atomic cache store khi ứng dụng chạy nhiều node. Tránh khóa tài khoản vô thời hạn chỉ theo username vì có thể biến endpoint thành DoS; dùng backoff/thời gian khóa giới hạn và cơ chế khôi phục phù hợp. Xem [Rate limiter HTTP](authorization-and-routing.md#rate-limiter-http).

Session ID cần được rotate sau khi nâng quyền hoặc đăng nhập để ngăn session fixation. Starter kits/Fortify có thể đã làm việc này; không gọi `regenerate()` mù quáng hai nơi nếu đang kiểm soát lifecycle riêng.

Với custom authentication có thể đoán account qua thời gian phản hồi, `Illuminate\Support\Timebox` làm cho nhánh xử lý nhanh chờ tối thiểu một khoảng cố định trước khi trả kết quả. Chỉ cân nhắc ở boundary xác thực; không thay constant-time hash comparison, rate limit hay response message đồng nhất. Nếu password hashing đã tốn nhiều thời gian hơn duration đã chọn, Timebox không thể làm nhánh đó nhanh hơn.

### HTTP Basic stateless với `Auth::onceBasic()`

`auth.basic` middleware dựng trên session guard và tiện cho endpoint nội bộ cần prompt credential nhanh. Khi muốn Basic Auth cho một route mà không ghi user identifier vào session/cookie, tạo middleware gọi `Auth::onceBasic()`:

```php
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateOnceWithBasicAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        return Auth::onceBasic() ?: $next($request);
    }
}
```

Gắn middleware vào route/group cần bảo vệ. `onceBasic()` trả về challenge/response khi credential sai hoặc request cần xác thực; nếu xác thực thành công nó cho request đi tiếp, nhưng không tạo session. Dùng HTTPS bắt buộc vì Basic Auth gửi credential ở mỗi request (Base64 không phải mã hóa); giới hạn cho công cụ nội bộ/diagnostic hoặc tích hợp phù hợp, thêm rate limit và không ghi `Authorization` header vào log. Với API công khai/mobile/SPA, chọn Sanctum hoặc Passport thay vì biến Basic Auth thành cơ chế token tự chế.

## 3. Logout và thu hồi session

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

public function logout(Request $request)
{
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/');
}
```

`Auth::logout()` xóa auth principal hiện tại; `invalidate()` xóa session data và rotate ID; `regenerateToken()` tạo lại CSRF token. Đây là các thao tác riêng có thứ tự rõ ràng.

Đổi mật khẩu xong, `Auth::logoutOtherDevices($currentPassword)` có thể thu hồi session trên thiết bị khác. Bật `auth.session` middleware trên route group phù hợp và yêu cầu user xác nhận password hiện tại. Với API token, thu hồi token theo token store; logout web session không tự revoke mọi bearer token.

Với hành động rủi ro cao, yêu cầu recent password confirmation riêng với `auth`:

```php
Route::put('/settings/api-keys', ApiKeyController::class)
    ->middleware(['auth', 'password.confirm']);
```

Laravel lưu timestamp xác nhận trong session; khoảng thời gian hiệu lực điều chỉnh bằng `auth.password_timeout` (mặc định theo config ứng dụng). Cấu hình route hiển thị/nhận password confirmation và throttle endpoint đó. Đây là step-up cho session password-based; ứng dụng dùng SSO/passkey/MFA cần thiết kế re-auth theo cơ chế identity của mình.

## 4. Session API và race condition

```php
$request->session()->put('checkout.return_to', $returnUrl);
$request->session()->flash('status', 'Đã lưu thay đổi.');

$returnTo = $request->session()->pull('checkout.return_to', '/');
$request->session()->forget('temporary.step');
```

| API | Semantics | Ghi chú |
| --- | --- | --- |
| `get($key, $default)`, `has`, `exists` | Đọc/kiểm tra key | `has` và `exists` khác nhau với giá trị null |
| `put`, `push`, `increment`, `decrement` | Ghi giá trị/counter | Session vẫn là user state tạm, không phải inventory/accounting source of truth |
| `flash`, `now`, `reflash`, `keep` | Dữ liệu sống qua request tiếp theo hoặc hiện tại | Không dùng lưu thông tin nhạy cảm lâu dài |
| `pull` / `forget` / `flush` | Đọc-xóa / xóa key / xóa toàn session data | `flush` không thay logout/rotate token |
| `regenerate` / `invalidate` / `regenerateToken` | Xoay ID, invalidate, xoay CSRF token | Phân biệt mục đích; cần phối hợp trong login/logout |
| `session()->cache()` | Cache cô lập theo session và tự hết hạn cùng session | Không phải global cache/durable store |
| `Route::block($lockSeconds, $waitSeconds)` | Serializes requests dùng chung session ID | Cần cache lock-capable store; không hỗ trợ cookie session driver |

Laravel mặc định cho phép nhiều request của cùng session chạy đồng thời. Hai request ghi session có thể ghi đè thay đổi của nhau. `block()` giải quyết session write contention cho route được khóa; không dùng để khóa nghiệp vụ/database rộng hơn. Driver/cache lock và timeout cần phù hợp deployment.

## 5. Cookie lifecycle và ranh giới bảo mật

```php
use Illuminate\Support\Facades\Cookie;

// Đọc cookie sau EncryptCookies middleware đã giải mã và xác thực chữ ký.
$preference = $request->cookie('display_mode', 'default');

// Gắn trực tiếp vào response hiện tại.
return response('Saved')->cookie(
    'display_mode', 'compact', 60, '/', null, true, true,
);

// Khi chưa có response instance (ví dụ service trả redirect sau đó).
Cookie::queue('display_mode', 'compact', 60);
```

| API | Dùng khi | Lưu ý |
| --- | --- | --- |
| `$request->cookie($name, $default)` / `hasCookie` | Đọc/kiểm tra cookie request | Chỉ dùng sau middleware cookie phù hợp; client có thể bỏ cookie bất kỳ lúc nào |
| `response()->cookie(...)` | Gắn cookie vào response cụ thể | Cookie chỉ được gửi khi response đi qua client; chọn expiry/path/domain/secure/httpOnly rõ |
| `Cookie::queue(...)` / `cookie(...)` helper | Queue cookie trước khi response được tạo hoặc tạo Symfony Cookie object | Queue facade là response lifecycle behavior; kiểm tra test/route có middleware stack tương ứng |
| `withoutCookie` / `withoutCookies` / `Cookie::expire` | Xóa sớm bằng Set-Cookie hết hạn | Tên/path/domain phải khớp cookie cần expire |
| `withCookie` / `withCookies` trong HTTP test | Gửi cookie giả lập tới request test | Với encrypted cookies, dùng test helpers/framework pipeline; không tự gửi ciphertext giả |

Trong pipeline Laravel mặc định, `EncryptCookies` mã hóa và ký cookie để client không đọc/sửa giá trị; việc này phụ thuộc middleware được áp dụng trên route. Laravel 13 cấu hình ngoại lệ bằng `encryptCookies(except: [...])` trong `bootstrap/app.php`. Chỉ tắt encryption khi browser/client thực sự cần đọc giá trị; dữ liệu lúc đó có thể bị client xem và sửa, nên không đặt token/session/authorization state ở đó.

`Secure` chỉ gửi qua HTTPS; `HttpOnly` ngăn JavaScript đọc cookie nhưng **không** chặn CSRF; `SameSite` giảm một số cross-site request nhưng không thay CSRF protection hoặc authorization. Cookie encryption/integrity cũng không biến cookie thành quyền truy cập: quyền vẫn phải được kiểm tra theo actor/resource ở server. Tránh lưu dữ liệu nghiệp vụ lớn trong cookie và tránh nhân đôi session state không cần thiết.

Rotate `APP_KEY` sẽ ảnh hưởng khả năng giải mã cookie/session hiện có; `APP_PREVIOUS_KEYS` hỗ trợ chuyển đổi khóa nhưng cần kế hoạch deploy và expiry. Xem phần [Encryption](#7-mã-hóa-dữ-liệu-có-thể-giải-mã) và middleware [Cookie encryption docs](https://laravel.com/docs/13.x/responses#cookies-and-encryption).

## 6. Password hashing

```php
use Illuminate\Support\Facades\Hash;

$stored = Hash::make($plainPassword);
$matches = Hash::check($candidate, $stored);
$needsUpgrade = Hash::needsRehash($stored);
```

Hash là một chiều, dùng `Hash::make/check` cho password; không dùng `Crypt` hoặc SHA-256 thường để lưu mật khẩu. Laravel quản lý algorithm/work factor theo cấu hình. `needsRehash` hữu ích khi app tự quản lý migration hash/work factor; kiểm tra algorithm verification khi cần migrate thuật toán có chủ đích.

## 7. Mã hóa dữ liệu có thể giải mã

```php
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

$ciphertext = Crypt::encryptString($providerToken);

try {
    $token = Crypt::decryptString($ciphertext);
} catch (DecryptException $exception) {
    // Hỏng ciphertext, MAC sai hoặc key hiện tại/previous keys không khớp.
}
```

`Crypt` mã hóa có xác thực integrity, có thể giải mã lại; hash không thể khôi phục. Ciphertext lớn hơn plaintext và không thể query/filter theo giá trị gốc. Giữ `APP_KEY` trong secret manager, không log plaintext; rotate key có kế hoạch vì cookies/session và encrypted data phụ thuộc key. `APP_PREVIOUS_KEYS` hỗ trợ giải mã dữ liệu/key cũ trong giai đoạn chuyển tiếp; encryption mới vẫn dùng key hiện tại.

Eloquent `encrypted` cast tiện với attribute, nhưng không searchable/indexable theo plaintext. Nếu cần lookup, dùng blind index có thiết kế threat model riêng; không lưu hash đơn giản của giá trị entropy thấp.

## 8. Password reset broker

```php
use Illuminate\Support\Facades\Password;

$request->validate(['email' => ['required', 'email']]);
$status = Password::sendResetLink($request->only('email'));

// Dùng response/message không tiết lộ email có tài khoản hay không.
return back()->with('status', __($status));
```

`Password::sendResetLink()` trả status slug (không phải boolean); cấu hình broker trong `config/auth.php` xác định user provider, expiry, throttle và storage database/cache. Dùng message công khai đồng nhất cho email tồn tại/không tồn tại để giảm account enumeration; rate-limit endpoint theo IP và destination, tránh log token/link.

Với password reset database driver, lên lịch `auth:clear-resets` để xóa token hết hạn khỏi bảng; cleanup không thay expiry validation của broker, cũng không thay throttle/rate limit lúc yêu cầu link.

Password reset URL được tạo từ host của ứng dụng. Chỉ nhận host hợp lệ ở reverse proxy/web server và cấu hình `trustHosts` khi Laravel trực tiếp xử lý Host header; nếu không, request với host giả có thể dẫn tới link reset dùng domain của attacker:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustHosts(at: ['^app\\.example\\.com$'], subdomains: false);
})
```

Kiểm tra `APP_URL`, proxy host forwarding và generated URL trong production; không sửa request host từ input hoặc tin `X-Forwarded-Host` từ proxy chưa được trust.

Khi reset thành công, broker xác thực token/email và gọi callback cập nhật user. Hash password bằng `Hash::make`, rotate remember token, dispatch `PasswordReset` nếu cần side effect, rồi quyết định thu hồi session/token theo policy bảo mật. Link reset là bearer secret: HTTPS, expiry, trusted host, không analytics/log query token.

### 2FA/TOTP với Laravel Fortify

Laravel core auth guard không tự bật MFA. Starter kits Laravel 13 dùng Fortify và tài liệu starter kit hiện bật TOTP 2FA; ứng dụng không dùng starter kit có thể cài/cấu hình Fortify hoặc tự xây flow. Khi dùng Fortify, model cần `TwoFactorAuthenticatable`, UI phải quản lý bật/tắt, QR provisioning, xác nhận mã trước khi hoàn tất, thử recovery code và regenerate recovery codes. Hai cờ `confirm` và `confirmPassword` giúp tránh đánh dấu factor đã bật trước khi user scan/verify và yêu cầu re-auth khi thay đổi factor:

```php
use Laravel\Fortify\Features;

// config/fortify.php
'features' => [
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]),
],
```

- QR/secret TOTP và recovery codes là credential: chỉ hiển thị ở bước provisioning phù hợp, không log/analytics, không gửi qua URL hoặc email thường.
- Recovery code là phương thức dự phòng có thể dùng một lần; cho phép regenerate sau khi xác thực lại và cảnh báo thao tác này làm code cũ mất hiệu lực.
- Throttle login và `/two-factor-challenge`; không để lỗi mã phân biệt tài khoản/factor, và không coi “password đúng” là đăng nhập hoàn tất khi 2FA đang bật.
- Test bật chưa xác nhận, TOTP sai/đúng, recovery code dùng lại, regenerate, mất thiết bị, session đã đăng nhập và password confirmation khi tắt factor.

TOTP tăng bảo vệ tài khoản nhưng có thể bị phishing/real-time proxy. Laravel 13 Fortify cũng hỗ trợ passkeys/WebAuthn qua package `laravel/passkeys`; đây là feature của Fortify, tách với biến thể WorkOS AuthKit trong starter kits. Ví dụ model có thể kết hợp hai phương thức:

```php
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements PasskeyUser
{
    use TwoFactorAuthenticatable, PasskeyAuthenticatable;
}
```

Bật `Features::passkeys()`, cấu hình `relying_party_id` đúng domain, `allowed_origins` chỉ gồm origin chính xác và giữ `user_handle_secret` ổn định khi deploy. Fortify có `@laravel/passkeys` JavaScript client và limiter riêng cho login/registration/confirmation. Thay đổi RP ID/origin hoặc secret có thể làm người dùng không đăng nhập được bằng credential cũ; kiểm thử lifecycle, password confirmation và xóa/mất passkey trước rollout. Xem [Laravel Fortify Passkeys](https://laravel.com/framework/docs/13.x/fortify#passkeys).

```php
// config/fortify.php — dùng origin HTTPS chính xác của từng environment.
'passkeys' => [
    'relying_party_id' => parse_url(config('app.url'), PHP_URL_HOST),
    'allowed_origins' => [config('app.url')],
    'user_handle_secret' => config('app.key'),
    'timeout' => 60_000,
],
```

WebAuthn cần secure context (HTTPS, ngoại trừ browser localhost development); không đưa preview origin động vào allowlist rộng. Nếu xoay `APP_KEY`, giữ tương thích `user_handle_secret` theo hướng dẫn migration của Fortify để không làm lệch user handle cho passkey hiện hữu.

## 9. Email verification

```php
// User implements MustVerifyEmail; register flow phát Registered event.
Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill(); // xác minh id/hash, mark verified, phát Verified event
    return redirect('/dashboard');
})->middleware(['auth', 'signed'])->name('verification.verify');

Route::get('/billing', BillingController::class)
    ->middleware(['auth', 'verified']);
```

`verified` middleware yêu cầu email đã xác minh và chuyển hướng về route notice đã đặt tên; nó không thay authorization/resource policy. `EmailVerificationRequest::fulfill()` xử lý hash/ID và phát `Verified`; route phải có `auth` + `signed`. Resend link cần throttle. Nếu email thay đổi, reset trạng thái verification theo rule của model/domain.

Notification mặc định tạo temporary signed URL với expiry từ `auth.verification.expire` (mặc định 60 phút). Nếu override `VerifyEmail::createUrlUsing()`, giữ cả expiry, signature, user ID và hash email; không tạo link chỉ dựa trên ID hoặc URL không hết hạn. Đồng bộ `APP_URL`/trusted hosts để link gửi qua email luôn dùng domain chuẩn.

## Chọn nhanh

| Yêu cầu | API | Ranh giới cần nhớ |
| --- | --- | --- |
| Xác định user trong request | Guard / `Auth` | Không cấp quyền lên resource |
| Chặn action theo model | Gate/Policy | Không dựa mỗi middleware `auth` |
| Lưu state tạm qua web requests | Session | Không dùng thay database/workflow state |
| Lưu password | `Hash::make/check` | Một chiều, work factor cấu hình được |
| Lưu secret cần đọc lại | `Crypt` hoặc encrypted cast | Quản lý APP_KEY/rotation, không query plaintext |
| Gửi API request đã xác thực | Guard/token system phù hợp | Web session khác bearer token/Sanctum/Passport |
| Khôi phục tài khoản | `Password` broker | Status không tiết lộ email tồn tại; link/token là secret |
| Bắt buộc xác minh email | `MustVerifyEmail` + `verified` | Chỉ xác minh identity contact, không cấp quyền lên resource |

## Nguồn chính thức

- [Authentication](https://laravel.com/docs/13.x/authentication)
- [Laravel 13 Starter Kits: Fortify và 2FA](https://laravel.com/framework/docs/13.x/starter-kits#two-factor-authentication)
- [Laravel Fortify](https://laravel.com/framework/docs/13.x/fortify)
- [Password confirmation](https://laravel.com/docs/13.x/authentication#password-confirmation)
- [HTTP Session](https://laravel.com/docs/13.x/session)
- [HTTP Requests: Cookies](https://laravel.com/docs/13.x/requests#cookies) · [HTTP Responses: Cookies and encryption](https://laravel.com/docs/13.x/responses#cookies-and-encryption)
- [HTTP Tests: Cookies](https://laravel.com/docs/13.x/http-tests#cookies)
- [Hashing](https://laravel.com/docs/13.x/hashing)
- [Encryption và key rotation](https://laravel.com/docs/13.x/encryption)
- [Authorization](https://laravel.com/docs/13.x/authorization)
- [Helpers: Timebox](https://laravel.com/docs/13.x/helpers#timebox)
- [Password reset](https://laravel.com/docs/13.x/passwords)
- [Trusted hosts for generated URLs](https://laravel.com/docs/13.x/passwords#configuring-trusted-hosts)
- [Email verification](https://laravel.com/docs/13.x/verification)
