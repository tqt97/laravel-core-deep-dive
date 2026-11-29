# API authentication, token, JWT, Sanctum và Passport

> Laravel 13.44.1 · Đối chiếu tài liệu Laravel 13 và JWT BCP ngày 29-11-2026. Passport/Sanctum là package cài riêng; xác minh version package trong `composer.lock`. Ví dụ tập trung các boundary và lifecycle, không thay cấu hình triển khai của ứng dụng.

## Phân biệt bốn khái niệm

- **Authentication** xác định principal: user, service/client hoặc thiết bị.
- **Authorization** quyết định principal có thể thực hiện hành động nào trên resource nào; áp dụng Policy/Gate và tenant scope sau khi token hợp lệ.
- **Token format** mô tả cách biểu diễn credential (opaque string hay JWT), không tự chọn protocol hay quyền.
- **Protocol/package** quy định phát hành, consent, scopes, refresh, expiry, revoke và validation. OAuth2 là giao thức ủy quyền; JWT là định dạng claims; Passport là OAuth2 authorization server; Sanctum là giải pháp Laravel đơn giản hơn cho session/API token.

Token Bearer là credential: ai lấy được token thường có thể dùng token đến khi hết hạn hoặc bị revoke. Chỉ gửi qua HTTPS, không đặt trong URL/query string, không ghi vào logs/analytics/error reports, và không trả lại plaintext sau lần phát hành ban đầu.

## Chọn cơ chế theo client

| Trường hợp | Lựa chọn thường phù hợp | Vì sao / giới hạn |
| --- | --- | --- |
| Laravel web app cùng backend | Session guard + cookie | Browser session/CSRF phù hợp; không cần bearer token |
| First-party SPA cùng top-level domain | Sanctum SPA cookie session | Cookie/session + CSRF; xem [CSRF/CORS](csrf-cors-and-browser-boundaries.md) |
| Mobile app, CLI hoặc API token đơn giản | Sanctum personal access token | Token opaque, hash trong DB, abilities, expiry/revoke; không phải OAuth server |
| Server-to-server, ứng dụng bên thứ ba, delegated consent, nhiều OAuth client | Passport | OAuth2 grants, clients, scopes, access/refresh token, lifecycle và consent |
| Nhiều resource server cần xác thực chữ ký JWT offline | JWT/OIDC provider phù hợp, hoặc Passport tùy architecture | Cần key discovery/rotation, issuer/audience validation, revocation strategy và vận hành riêng |

Đừng chọn Passport chỉ vì API “cần token”, cũng đừng tự tạo bảng token + JWT decoder rồi vô tình triển khai một phần OAuth. Laravel 13 khuyến nghị Sanctum khi nhu cầu được đáp ứng; Passport dành cho ứng dụng thật sự cần OAuth2 features (Laravel docs cũng hướng MCP server tới Passport). Không có format nào mặc định an toàn hơn: threat model, nơi lưu client credential, revoke semantics và vận hành mới quyết định.

## Sanctum personal access token

Sanctum hỗ trợ hai flow khác nhau: SPA first-party dùng session cookie (không phát token) và personal access token cho mobile/third-party. Với token, model dùng `HasApiTokens`; `createToken()` trả plain text token một lần, trong khi database lưu SHA-256 hash. Đặt tên theo thiết bị/integration để người dùng nhận biết và revoke đúng token.

```php
// App\Models\User
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
}

// Sau khi đã authenticate, authorize và validate việc cấp credential:
$issued = $user->createToken(
    name: 'mobile-ios',
    abilities: ['orders:read', 'profile:update'],
    expiresAt: now()->addDays(30),
);

return response()->json([
    'token_type' => 'Bearer',
    'access_token' => $issued->plainTextToken, // chỉ trả đúng một lần qua TLS
]);
```

Khóa API bằng guard và ability middleware. Đăng ký alias theo ứng dụng Laravel 11+ skeleton:

```php
// bootstrap/app.php
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'abilities' => CheckAbilities::class, // cần tất cả abilities
        'ability' => CheckForAnyAbility::class, // cần ít nhất một
    ]);
})

// routes/api.php
Route::get('/orders', [OrderController::class, 'index'])
    ->middleware(['auth:sanctum', 'abilities:orders:read']);
```

Sanctum ability là giới hạn token, **không phải** permission hoàn chỉnh trên từng row. `tokenCan()` luôn trả `true` với first-party SPA session để policy có thể dùng chung; Policy vẫn phải xác minh user, tenant, ownership, trạng thái và action. Với resource list, tenant constraint phải nằm trong query trước khi trả dữ liệu.

### Expiry, thu hồi, danh sách thiết bị

Sanctum token không hết hạn mặc định. Cấu hình `expiration` trong `config/sanctum.php` đặt TTL mặc định; đối số thứ ba của `createToken()` cho phép expiry riêng từng token. Nếu bật expiry, lên lịch `sanctum:prune-expired`; pruning dọn record cũ, còn request validation vẫn phải từ chối token đã hết hạn.

```php
// Request Sanctum personal access token, không phải SPA session.
// Revoke token hiện dùng; muốn revoke token khác cần scope nó thuộc user hiện tại.
$request->user()->currentAccessToken()->delete();

$token = $request->user()->tokens()->whereKey($tokenId)->firstOrFail();
$token->delete();

// Logout mọi device (chỉ khi đúng nghiệp vụ):
$request->user()->tokens()->delete();
```

Không nhận `tokenId` rồi xóa bằng query toàn cục; luôn ràng buộc qua relationship của user đang đăng nhập. Khi đổi mật khẩu, khóa tài khoản, nghi lộ credential hoặc bỏ quyền thiết bị, định nghĩa rõ có revoke toàn bộ token hay không. `last_used_at` hữu ích cho trang quản lý thiết bị nhưng không chứng minh thiết bị hiện còn được người dùng kiểm soát.

## Passport và OAuth2

Passport là OAuth2 authorization server; cân nhắc khi cần client registry, delegated user consent, chuẩn grant flow, scopes, refresh token, client credentials hoặc tích hợp OAuth ngoài. Laravel 13 docs dùng `php artisan install:api --passport` để cài Passport, publish/run migrations và tạo encryption keys. Thêm trait `Laravel\Passport\HasApiTokens` cùng `OAuthenticatable` cho model được Passport xác thực; cấu hình `config/auth.php` guard với `driver => passport`, rồi dùng `auth:api` (hoặc guard name đã chọn) cho user token. Bảo vệ private key như production secret; `passport:keys` sinh key không nên commit vào source. Xác minh migration, key provisioning/permissions và guard thực tế trước khi triển khai; không trộn guard Sanctum với Passport middleware.

```php
// App\Models\User
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;
}

// config/auth.php: guard cho user access token
'guards' => [
    'api' => [
        'driver' => 'passport',
        'provider' => 'users',
    ],
],
```

| OAuth flow | Dùng cho | Ghi chú |
| --- | --- | --- |
| Authorization Code + PKCE | Public SPA/native/mobile client; delegated user access | Dùng `state`, redirect URI exact-match, PKCE S256; không nhúng client secret vào app phân phối |
| Client Credentials | Machine-to-machine, không có user tương tác | Principal là client/service; kiểm tra middleware `EnsureClientIsResourceOwner` và scope, không giả lập user |
| Device Authorization | Thiết bị nhập liệu hạn chế | Xác minh user code/device code và polling theo protocol |
| Personal access client | Token do chính ứng dụng cấp cho user theo use case Passport | Có thể nặng hơn Sanctum nếu không cần OAuth semantics |
| Password / Implicit grant | Legacy compatibility | Laravel Passport docs không còn khuyến nghị; tránh triển khai mới |

Scope giới hạn quyền mà client được cấp; consent/authorization server không thay policy nghiệp vụ. Passport `CheckToken` yêu cầu **mọi** scope được liệt kê; `CheckTokenForAnyScope` chỉ yêu cầu **ít nhất một**. Laravel 13 Passport còn có `#[AuthorizeToken(...)]`; review method coverage và `anyScope` semantics khi dùng attribute. Không cấp `*` hoặc scope rộng theo mặc định. Với client-credentials token, code phải nhận ra đó là client principal chứ không suy ra user từ `sub`; Passport docs cảnh báo cấu hình client ID kiểu integer có thể va chạm ID user khi tắt UUID.

```php
use Laravel\Passport\Http\Middleware\CheckToken;
use Laravel\Passport\Http\Middleware\CheckTokenForAnyScope;

Route::get('/orders', OrderIndexController::class)
    ->middleware(['auth:api', CheckToken::using('orders:read')]);

Route::post('/exports', CreateExportController::class)
    ->middleware([
        'auth:api',
        CheckTokenForAnyScope::using('exports:create', 'reports:create'),
    ]);

// Client-credentials flow: client/service là principal, không phải user.
Route::get('/service/metrics', ServiceMetricsController::class)
    ->middleware(\Laravel\Passport\Http\Middleware\EnsureClientIsResourceOwner::using('metrics:read'));
```

`auth:api` ở ví dụ là guard được cấu hình cho Passport trong ứng dụng; nếu guard name khác, dùng tên đó. Với client-credentials flow, dùng middleware `Laravel\Passport\Http\Middleware\EnsureClientIsResourceOwner` theo tài liệu Passport thay `auth:api` vì principal là client, không phải user. Access token và refresh token có lifecycle riêng. Chọn TTL ngắn theo UX/threat model bằng `Passport::tokensExpireIn()`, `refreshTokensExpireIn()` và `personalAccessTokensExpireIn()`; revoke access token **và** refresh token liên quan khi logout/compromise. `passport:purge` dọn revoked/expired records, không thay revoke. Không dựa vào `expires_at` hiển thị như cơ chế invalidate riêng: Passport ghi expiry trong token; muốn vô hiệu hóa sớm thì revoke.

## JWT: định dạng claims, không phải giải pháp auth hoàn chỉnh

JWT có thể ký (JWS) hoặc mã hóa (JWE); JWT signed thông thường chỉ đảm bảo integrity/authenticity, payload vẫn có thể đọc được. Không đặt password, API key, PII không cần thiết hoặc secret vào payload. Base64URL decode không phải verify chữ ký. Không tin `alg`, `kid`, `jku` hoặc claims trước khi validate bằng thư viện JOSE/JWT được duy trì.

Validation policy tối thiểu cho resource server:

1. Allowlist thuật toán và ràng buộc mỗi key với đúng thuật toán/key use; từ chối `none`, algorithm downgrade và key type confusion.
2. Verify signature bằng key thuộc issuer tin cậy; không fetch URL `jku` tùy ý từ token (SSRF/key substitution).
3. Kiểm tra `iss`, `aud`, `exp`, `nbf` (và `iat`/`jti` nếu policy yêu cầu), clock skew nhỏ có chủ đích; validate `sub` thuộc namespace/issuer dự kiến.
4. Tách loại token theo `typ`, audience, issuer hoặc key khi access token, ID token, reset token và service token có thể bị nhầm lẫn.
5. Thiết kế rotation/key rollover, cache JWKS an toàn, key compromise response, revocation/denylist hoặc TTL ngắn trước khi bật offline validation.

JWT stateless có thể giảm lookup trung tâm, nhưng logout/revoke thường không có hiệu lực tức thời nếu verifier không hỏi revocation store; đó là trade-off consistency/availability phải chấp nhận rõ. JWT không mặc định “không cần database”, “nhanh hơn” hay “an toàn hơn” opaque token. Passport có token access theo OAuth implementation riêng; đừng giả định có thể parse token Passport bằng một JWT decoder bất kỳ hoặc gọi một JWT library là Passport.

### Khi nào viết custom guard?

Laravel hỗ trợ `Auth::viaRequest()`/`Auth::extend()` để tích hợp authentication scheme riêng. Chỉ dùng khi có protocol nội bộ hoặc upstream identity provider với contract cụ thể; custom guard phải xác minh credential cryptographically, issuer/audience, expiry, revocation, key rotation, principal mapping, failure behavior và observability. Không tự viết JWT parser, thuật toán chữ ký hoặc OAuth endpoints bằng middleware nhỏ. Đặt external identity mapping riêng và không dùng email làm subject ổn định nếu provider có ID bất biến.

## HTTP contract và vận hành token

- `401 Unauthorized`: thiếu/sai/hết hạn credential; trả `WWW-Authenticate: Bearer` khi contract và client yêu cầu.
- `403 Forbidden`: đã xác thực nhưng thiếu scope/ability/policy. Một số API cố ý dùng 404 để che sự tồn tại; giữ semantics nhất quán.
- Mọi protected mutation chạy qua authorization; một token hợp lệ không phải quyền toàn cục.
- Giới hạn issuance/login, phát hiện brute force, đặt cap số token/device/client và audit event an toàn (actor, token ID, client, action, timestamp; không ghi secret).
- Cấp token với least privilege, TTL cụ thể, rotation/revoke path tự phục vụ; xử lý `401` bằng re-auth/refresh đúng protocol, không retry vô hạn.
- Đặt bearer token trong `Authorization` header. Browser storage chống XSS không có cách thần kỳ: cân nhắc BFF/session cookie nếu client là first-party browser.
- Test từng auth mode: no token, malformed, expired, revoked, wrong audience/scope, valid principal nhưng sai tenant/policy, rotation/revoke và concurrent refresh nếu flow dùng refresh token.

## So sánh nhanh

| Thuộc tính | Sanctum PAT | Passport OAuth2 | JWT custom/provider |
| --- | --- | --- | --- |
| Credential | Opaque token, hash lưu DB | OAuth2 access/refresh + client records | JWT claims ký/mã hóa theo issuer |
| Revocation | Xóa token DB, hiệu lực khi lookup store | Revoke access/refresh token qua Passport | Phải thêm denylist/introspection hoặc chờ expiry |
| Scope | Abilities | OAuth scopes và grants | Claim/policy do issuer thiết kế |
| Delegated consent/clients | Không phải mục tiêu chính | Có | Không tự có; cần protocol/provider |
| SPA first-party | Khuyến nghị cookie session Sanctum | Thường không cần Passport | Tránh đưa bearer dài hạn vào JS nếu có thể dùng session/BFF |
| Độ phức tạp vận hành | Thấp đến vừa | Cao hơn: clients, keys, grants, purge | Phụ thuộc key/JWKS, rotation và revoke design |

## Nguồn chính thức

- [Laravel Authentication: Passport hay Sanctum](https://laravel.com/framework/docs/13.x/authentication#laravels-api-authentication-services)
- [Laravel Sanctum: API tokens, abilities, expiry và revoke](https://laravel.com/framework/docs/sanctum#api-token-authentication)
- [Laravel Passport: grants, scopes, lifetime và token management](https://laravel.com/framework/docs/13.x/passport)
- [Laravel Authorization](https://laravel.com/framework/docs/13.x/authorization)
- [RFC 7519: JSON Web Token](https://www.rfc-editor.org/rfc/rfc7519.html)
- [RFC 8725: JSON Web Token Best Current Practices](https://www.rfc-editor.org/rfc/rfc8725.html)
