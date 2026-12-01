# Authentication, Session, Hashing và Encryption




> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải xác định session/cookie boundary, key rotation, password-hash policy và browser security flags trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Authentication không phải Authorization](#authentication-khong-phai-authorization)
- [Login bằng session guard](#login-bang-session-guard)
- [Logout và thu hồi session](#logout-va-thu-hoi-session)
- [Session API và race condition](#session-api-va-race-condition)
- [Cookie lifecycle và ranh giới bảo mật](#cookie-lifecycle-va-ranh-gioi-bao-mat)
- [Password hashing](#password-hashing)
- [Mã hóa dữ liệu có thể giải mã](#ma-hoa-du-lieu-co-the-giai-ma)
- [Password reset broker](#password-reset-broker)
- [Email verification](#email-verification)
- [Chọn nhanh](#chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Auth::attempt()` / `Auth::user()` | Mở session và đọc principal hiện tại | Regenerate session sau login; authentication không thay policy/tenant scope |
| `$request->session()->invalidate()` | Logout và xóa state session | Khác `Auth::logout()`; logout token API là lifecycle riêng |
| `Hash::make()` / `check()` | Hash và xác minh password | Hash một chiều; không dùng `Crypt` hoặc SHA-256 thường |
| `Crypt::encryptString()` / `decryptString()` | Mã hóa secret cần đọc lại | Phụ thuộc `APP_KEY`; không searchable; phải có key rotation plan |
| `Password::sendResetLink()` | Phát hành password reset flow | Trả status slug; không tiết lộ email tồn tại |
| `Auth::logoutOtherDevices()` | Thu hồi session khác sau đổi password | Cần password hiện tại và middleware/session contract phù hợp |

## Authentication không phải Authorization

Authentication xác định principal; Authorization kiểm tra principal có được làm việc trên resource hay không. `auth` middleware chỉ yêu cầu đăng nhập. Dùng Policy/Gate cho quyền trên từng model/action; xem [API Authorization và routing](authorization-and-routing.md).

Social login OAuth là flow khác password/session login; xem [Socialite và OAuth](../06-first-party-packages/socialite-oauth.md) để xử lý provider identity, `state`, account linking và secret token an toàn. Với API token/JWT, Sanctum và Passport, xem bài [API authentication chuyên sâu](api-authentication-tokens-jwt-and-passport.md) và phần tóm tắt [Precognition/Pennant/Scout/Sanctum](../06-first-party-packages/precognition-pennant-scout-sanctum.md).

## Login bằng session guard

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
// Output: credentials hợp lệ tạo authenticated session với session ID mới; login lỗi không tạo session authenticated.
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

#### `Auth::onceBasic()`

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
// Output: credential sai nhận challenge; credential đúng đi tiếp mà không tạo session.
```

**Bản chất.** `Auth::onceBasic()` xác thực username/password cho đúng request hiện tại rồi bỏ qua session persistence. Basic Auth chỉ mã hóa credential bằng Base64, nên TLS mới là lớp bảo vệ dữ liệu trên đường truyền.

**Khi dùng.** Dùng cho endpoint nội bộ hoặc diagnostic có phạm vi hẹp, HTTPS bắt buộc, rate limit và credential rotation rõ ràng. Với API public, mobile hoặc SPA, chọn token/session flow có lifecycle phù hợp thay vì dùng Basic Auth như token tự chế.

> [!WARNING]
> Proxy phải được cấu hình rõ việc chuyển tiếp hoặc loại bỏ `Authorization`; tuyệt đối không log header này. Test cả challenge `401` kèm `WWW-Authenticate` và trường hợp credential hợp lệ không tạo session.

Gắn middleware vào route/group cần bảo vệ. `onceBasic()` trả về challenge/response khi credential sai hoặc request cần xác thực; nếu xác thực thành công nó cho request đi tiếp, nhưng không tạo session. Dùng HTTPS bắt buộc vì Basic Auth gửi credential ở mỗi request (Base64 không phải mã hóa); giới hạn cho công cụ nội bộ/diagnostic hoặc tích hợp phù hợp, thêm rate limit và không ghi `Authorization` header vào log. Với API công khai/mobile/SPA, chọn Sanctum hoặc Passport thay vì biến Basic Auth thành cơ chế token tự chế.

## Logout và thu hồi session

#### `Auth::logout()` + `invalidate()` + `regenerateToken()`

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
// Output: principal hiện tại bị logout, session state bị xóa và CSRF token được xoay.
```

**Bản chất.** Ba API xử lý ba lớp khác nhau: `Auth::logout()` bỏ principal khỏi guard, `invalidate()` xóa session data và xoay session ID, còn `regenerateToken()` thay CSRF token. Một API không tự làm thay phần còn lại.

**Khi dùng.** Dùng cùng nhau ở web logout sau khi đã xác định session guard; nếu ứng dụng giữ state logout/audit riêng, ghi event trước khi invalidate. Logout web không revoke Sanctum/Passport bearer token.

> [!NOTE]
> Test session cũ không còn truy cập được, CSRF token cũ bị từ chối và request API token vẫn theo lifecycle riêng. Không dùng `flush()` thay logout hoặc xóa global session store.

Đổi mật khẩu xong, `Auth::logoutOtherDevices($currentPassword)` có thể thu hồi session trên thiết bị khác. Bật `auth.session` middleware trên route group phù hợp và yêu cầu user xác nhận password hiện tại. Với API token, thu hồi token theo token store; logout web session không tự revoke mọi bearer token.

#### `Auth::logoutOtherDevices($password)`

```php
$currentPassword = $request->validate([
    'current_password' => ['required', 'current_password'],
])['current_password'];

Auth::logoutOtherDevices($currentPassword);
// Output: session ở thiết bị khác bị invalidated theo auth.session; session hiện tại tiếp tục hoạt động.
```

**Bản chất.** `logoutOtherDevices()` xác minh password hiện tại rồi invalidates các session khác của user; nó phụ thuộc session guard, password hash và `auth.session` middleware để nhận diện session version.

**Khi dùng.** Dùng sau đổi password hoặc khi user muốn thu hồi các phiên khác. Thông báo rõ các bearer token, remember token hoặc session của hệ thống khác có thể không bị thu hồi; xử lý chúng ở credential store tương ứng.

> [!WARNING]
> Không nhận password thô qua log/analytics và không gọi API này như “logout mọi nơi” nếu app có nhiều guard/token store. Test session hiện tại, session khác, remember-me và request đồng thời.

Với hành động rủi ro cao, yêu cầu recent password confirmation riêng với `auth`:

```php
Route::put('/settings/api-keys', ApiKeyController::class)
    ->middleware(['auth', 'password.confirm']);
// Output: chỉ user đã đăng nhập và vừa xác nhận password mới tới controller.
```

Laravel lưu timestamp xác nhận trong session; khoảng thời gian hiệu lực điều chỉnh bằng `auth.password_timeout` (mặc định theo config ứng dụng). Cấu hình route hiển thị/nhận password confirmation và throttle endpoint đó. Đây là step-up cho session password-based; ứng dụng dùng SSO/passkey/MFA cần thiết kế re-auth theo cơ chế identity của mình.

## Session API và race condition

```php
$request->session()->put('checkout.return_to', $returnUrl);
$request->session()->flash('status', 'Đã lưu thay đổi.');

$returnTo = $request->session()->pull('checkout.return_to', '/');
$request->session()->forget('temporary.step');
// Output: `pull` đọc rồi xóa return URL; flash status tồn tại cho request kế tiếp; temporary step bị xóa ngay.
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

## Cookie lifecycle và ranh giới bảo mật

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
// Output: cookie được xếp vào response kế tiếp; request hiện tại chưa đọc được giá trị cookie mới.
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

## Password hashing

```php
use Illuminate\Support\Facades\Hash;

$stored = Hash::make($plainPassword);
$matches = Hash::check($candidate, $stored);
$needsUpgrade = Hash::needsRehash($stored);
// Output: password được verify bằng hash; `needsUpgrade` cho biết có nên rehash sau login thành công.
```

Hash là một chiều, dùng `Hash::make/check` cho password; không dùng `Crypt` hoặc SHA-256 thường để lưu mật khẩu. Laravel quản lý algorithm/work factor theo cấu hình. `needsRehash` hữu ích khi app tự quản lý migration hash/work factor; kiểm tra algorithm verification khi cần migrate thuật toán có chủ đích.

## Mã hóa dữ liệu có thể giải mã

```php
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

$ciphertext = Crypt::encryptString($providerToken);

try {
    $token = Crypt::decryptString($ciphertext);
} catch (DecryptException $exception) {
    // Hỏng ciphertext, MAC sai hoặc key hiện tại/previous keys không khớp.
}
// Output: ciphertext hợp lệ trả plaintext; MAC/key sai đi qua failure path mà không trả token cho caller.
```

`Crypt` mã hóa có xác thực integrity, có thể giải mã lại; hash không thể khôi phục. Ciphertext lớn hơn plaintext và không thể query/filter theo giá trị gốc. Giữ `APP_KEY` trong secret manager, không log plaintext; rotate key có kế hoạch vì cookies/session và encrypted data phụ thuộc key. `APP_PREVIOUS_KEYS` hỗ trợ giải mã dữ liệu/key cũ trong giai đoạn chuyển tiếp; encryption mới vẫn dùng key hiện tại.

Eloquent `encrypted` cast tiện với attribute, nhưng không searchable/indexable theo plaintext. Nếu cần lookup, dùng blind index có thiết kế threat model riêng; không lưu hash đơn giản của giá trị entropy thấp.

## Password reset broker

#### `Password::sendResetLink()`

```php
use Illuminate\Support\Facades\Password;

$request->validate(['email' => ['required', 'email']]);
$status = Password::sendResetLink($request->only('email'));

// Dùng response/message không tiết lộ email có tài khoản hay không.
return back()->with('status', __($status));
// Output: status slug được trả về cho UI; không tiết lộ email có tồn tại.
```

**Bản chất.** `Password::sendResetLink()` trả status slug (không phải boolean); cấu hình broker trong `config/auth.php` xác định user provider, expiry, throttle và storage database/cache. Dùng message công khai đồng nhất cho email tồn tại/không tồn tại để giảm account enumeration; rate-limit endpoint theo IP và destination, tránh log token/link.

**Khi dùng.** Dùng ở request boundary để khởi động reset flow; luôn trả thông báo public đồng nhất và để broker xử lý expiry/throttle/token storage.

> [!NOTE]
> Password broker trả status slug, không trả reset token cho caller. Test user tồn tại/không tồn tại phải cho message và timing không làm lộ account; token/link chỉ tồn tại trong notification flow và không được log.

Với password reset database driver, lên lịch `auth:clear-resets` để xóa token hết hạn khỏi bảng; cleanup không thay expiry validation của broker, cũng không thay throttle/rate limit lúc yêu cầu link.

Password reset URL được tạo từ host của ứng dụng. Chỉ nhận host hợp lệ ở reverse proxy/web server và cấu hình `trustHosts` khi Laravel trực tiếp xử lý Host header; nếu không, request với host giả có thể dẫn tới link reset dùng domain của attacker:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustHosts(at: ['^app\\.example\\.com$'], subdomains: false);
})
// Output: host ngoài allowlist bị từ chối trong URL generation/request host validation.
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
// Output: Fortify chỉ hoàn tất enrollment sau confirmation và yêu cầu password re-auth khi đổi factor.
```

**Bản chất.** Fortify quản lý lifecycle của factor như provisioning, confirmation, challenge và recovery; việc secret đã được lưu không đồng nghĩa tài khoản đã bật 2FA. Ứng dụng vẫn phải quyết định thời điểm login được coi là hoàn tất và khi nào yêu cầu re-authentication.

**Khi dùng.** Dùng cho password/session authentication cần thêm lớp step-up: tách enrollment, xác nhận mã đầu tiên, challenge khi login, recovery và disable. Recovery code phải được xem là credential dùng một lần và được cấp lại sau khi xác thực lại.

> [!WARNING]
> Không đánh dấu 2FA active chỉ sau khi tạo secret hoặc hiển thị QR. Phải kiểm tra mã thành công, throttle challenge, không log secret/recovery code và kiểm thử recovery code đã dùng lại, regenerate, mất thiết bị và tắt factor.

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
// Output: User có contract để Fortify lưu/kiểm tra passkey và trạng thái 2FA.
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
// Output: passkey ceremony chỉ chấp nhận origin/RP ID đã cấu hình trong environment.
```

WebAuthn cần secure context (HTTPS, ngoại trừ browser localhost development); không đưa preview origin động vào allowlist rộng. Nếu xoay `APP_KEY`, giữ tương thích `user_handle_secret` theo hướng dẫn migration của Fortify để không làm lệch user handle cho passkey hiện hữu.

## Email verification

#### `EmailVerificationRequest::fulfill()` và `verified` middleware

```php
// User implements MustVerifyEmail; register flow phát Registered event.
Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill(); // xác minh id/hash, mark verified, phát Verified event
    return redirect('/dashboard');
})->middleware(['auth', 'signed'])->name('verification.verify');

Route::get('/billing', BillingController::class)
    ->middleware(['auth', 'verified']);
// Output: request hợp lệ được fulfill và redirect; auth/signature sai bị chặn.
```

**Bản chất.** `verified` middleware yêu cầu email đã xác minh và chuyển hướng về route notice đã đặt tên; nó không thay authorization/resource policy. `EmailVerificationRequest::fulfill()` xử lý hash/ID và phát `Verified`; route phải có `auth` + `signed`.

**Khi dùng.** Dùng `fulfill()` trên route signed có `auth` để hoàn tất verification; dùng `verified` trên route yêu cầu email đã xác minh. Vẫn phải chạy Policy/tenant scope cho resource sau bước này.

> [!NOTE]
> Test guest, signed URL hết hạn/sai signature, user đã verified và user khác actor. `fulfill()` chỉ hoàn tất email-verification state của principal hiện tại; request sau đó vẫn phải chạy policy/tenant check cho resource.

`verified` middleware yêu cầu email đã xác minh và chuyển hướng về route notice đã đặt tên; nó không thay authorization/resource policy. `EmailVerificationRequest::fulfill()` xử lý hash/ID và phát `Verified`; route phải có `auth` + `signed`. Resend link cần throttle. Nếu email thay đổi, reset trạng thái verification theo rule của model/domain.

Notification mặc định tạo temporary signed URL với expiry từ `auth.verification.expire` (mặc định 60 phút). Nếu override `VerifyEmail::createUrlUsing()`, giữ cả expiry, signature, user ID và hash email; không tạo link chỉ dựa trên ID hoặc URL không hết hạn. Đồng bộ `APP_URL`/trusted hosts để link gửi qua email luôn dùng domain chuẩn.

## Chọn nhanh


#### `Auth::attempt()` và `Auth::user()`

```php
$credentials = $request->validate([
    'email' => ['required', 'email'],
    'password' => ['required', 'string'],
]);

$ok = Auth::attempt($credentials, remember: false);
$principal = Auth::user();

// Output: $ok là true/false; $principal là User|null trong guard hiện tại.
```

**Bản chất.** `Auth::attempt()` dùng provider của guard để tìm user, kiểm tra password đã hash rồi ghi authenticated identity vào session khi thành công. `Auth::user()` chỉ đọc principal đã được guard resolve; nó không tự kiểm tra policy hay tenant scope.

**Khi dùng.** Dùng `attempt()` ở login boundary, gọi `session()->regenerate()` ngay sau khi thành công, rồi dùng Policy/Gate cho resource. Dùng `Auth::guard('admin')` nếu ứng dụng có nhiều guard; đừng trộn user provider của guard này với guard khác.

> [!NOTE]
> Chỉ gọi `regenerate()` sau attempt thành công; nếu attempt fail thì không tạo authenticated session. Test session ID trước/sau login, remember-me và actor đúng guard; `Auth::user()` vẫn không thay policy hoặc tenant scope.

#### `Hash::make()`, `Hash::check()` và `Hash::needsRehash()`

```php
$storedHash = Hash::make($plainPassword);
$valid = Hash::check($candidatePassword, $storedHash);
$upgrade = Hash::needsRehash($storedHash);

// Output: $storedHash là chuỗi hash salted; $valid và $upgrade là boolean.
```

**Bản chất.** `Hash::make()` tạo password hash một chiều với salt/work factor do driver cấu hình; `check()` xác minh candidate mà không giải mã hash. `needsRehash()` phát hiện hash cũ để nâng work factor sau một lần login hợp lệ.

**Khi dùng.** Chỉ lưu hash, không lưu plaintext và không dùng `Crypt` cho password. Nếu `needsRehash()` là `true`, cập nhật hash trong cùng flow sau khi xác minh thành công; không coi validation `email/password` là bằng chứng user tồn tại.

> [!NOTE]
> `Hash::check()` chỉ trả lời candidate có khớp hash hay không; nó không phục hồi password và không nên được gọi để so sánh dữ liệu khác. Chỉ gọi `needsRehash()` sau khi `check()` pass, rồi update hash trong cùng flow login và test cả hash cost/driver cũ.

#### `Crypt::encryptString()` và `Crypt::decryptString()`

```php
$ciphertext = Crypt::encryptString($providerToken);

try {
    $plaintext = Crypt::decryptString($ciphertext);
} catch (DecryptException $e) {
    $plaintext = null; // key/ciphertext/MAC không hợp lệ
}

// Output: ciphertext không đọc được nếu thiếu APP_KEY; plaintext chỉ tồn tại ở server.
```

**Bản chất.** `Crypt` mã hóa đối xứng có kiểm tra integrity, nên dữ liệu có thể giải mã lại nhưng phụ thuộc `APP_KEY`. Ciphertext không phù hợp để tìm kiếm hoặc index theo plaintext.

**Khi dùng.** Dùng cho secret cần đọc lại như refresh token của provider; quản lý key trong secret manager và lập kế hoạch rotation. Không dùng cho password, không log plaintext, và không coi encryption là authorization.

> [!NOTE]
> Test round-trip plaintext, dữ liệu Unicode/empty string và lỗi khi ciphertext bị sửa. `Crypt` phụ thuộc `APP_KEY`: rotation cần migration/key versioning có kế hoạch, còn ciphertext không thể dùng như cột searchable hoặc equality filter thông thường.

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

## Ví dụ trọng tâm

API này minh họa principal identity, session/token lifecycle and authorization context.

```php
if (Auth::attempt($credentials, remember: true)) {
    $request->session()->regenerate();
}
// Output: principal được xác thực và session ID được xoay sau đăng nhập.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Auth::attempt()` | Verify credential và mở session | Cần regenerate session sau login |
| `Auth::once()` | Xác thực một request stateless | Không ghi session/cookie |
| `Hash::make/check()` | Password một chiều | Không thể decrypt; có work-factor migration |
| `Crypt::encrypt/decrypt()` | Secret cần đọc lại | Phụ thuộc `APP_KEY`, không searchable |

## Lưu ý khi sử dụng

> [!WARNING]
> Auth::attempt xác thực; policy/gate mới quyết định quyền trên resource. Session, Sanctum và Passport có trust model khác nhau.

## Tham khảo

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

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
