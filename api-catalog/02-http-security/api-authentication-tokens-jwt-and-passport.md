# API authentication, token, JWT, Sanctum và Passport

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải khóa token issuer, signing key, expiry/revoke policy và guard/provider mapping trước khi triển khai.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Phân biệt bốn khái niệm](#phan-biet-bon-khai-niem)
- [Chọn cơ chế theo client](#chon-co-che-theo-client)
- [Sanctum personal access token](#sanctum-personal-access-token)
- [Passport và OAuth2](#passport-va-oauth2)
- [JWT: định dạng claims, không phải giải pháp auth hoàn chỉnh](#jwt-dinh-dang-claims-khong-phai-giai-phap-auth-hoan-chinh)
- [HTTP contract và vận hành token](#http-contract-va-van-hanh-token)
- [So sánh nhanh](#so-sanh-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `createToken()` | Phát hành Sanctum personal access token | Plaintext chỉ xuất hiện một lần; abilities không thay Policy |
| `tokenCan()` / ability middleware | Kiểm tra capability của token | SPA cookie có semantics khác PAT; vẫn phải scope resource |
| `Auth::viaRequest()` | Guard callback theo từng request | Tự thiết kế hashing, expiry, revoke và principal resolution |
| `Auth::extend()` | Đăng ký guard driver custom | Factory phải test được và xử lý credential failure rõ ràng |
| Passport scopes/grants | OAuth2 delegated authorization | Phù hợp khi cần client, consent, refresh và scope lifecycle |
| JWT signature/claims | Xác minh token offline | Phải allowlist algorithm, issuer, audience, expiry và key rotation |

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


#### `createToken()`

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
// Output: token plaintext chỉ xuất hiện một lần; database chỉ giữ token hash.
```

**Bản chất.** Sanctum hỗ trợ hai flow khác nhau: SPA first-party dùng session cookie (không phát token) và personal access token cho mobile/third-party. Với token, model dùng `HasApiTokens`; `createToken()` trả plain text token một lần, trong khi database lưu SHA-256 hash.

**Khi dùng.** Dùng cho token opaque của mobile/CLI hoặc integration đơn giản khi revoke cần hiệu lực bằng một lần xóa record. Tạo token sau khi actor đã được authorize, đặt ability tối thiểu, và nếu cấp token cùng thay đổi nghiệp vụ thì giữ issuance trong transaction có boundary rõ.

> [!NOTE]
> Treat plaintext token như password: assert response chỉ trả nó ở lần tạo, không trả lại từ endpoint list/show, và redact ở log/trace. Test token hết hạn, bị revoke và token đúng ability nhưng sai owner; đây là ba decision khác nhau.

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
// Output: request thiếu token hoặc thiếu `orders:read` bị chặn; request có ability hợp lệ mới tới controller.
```

#### `tokenCan()` và ability middleware

```php
if (! $request->user()->tokenCan('orders:read')) {
    abort(403, 'Token cannot read orders.');
}

Route::get('/orders/{order}', OrderController::class)
    ->middleware(['auth:sanctum', 'abilities:orders:read']);
// Output: request cần đúng token ability; policy vẫn quyết định order cụ thể có thuộc actor/tenant hay không.
```

**Bản chất.** `tokenCan()` và `abilities` kiểm tra capability đã gắn vào Sanctum token; chúng không phải row-level permission. Với first-party SPA session, `tokenCan()` có thể trả `true` để Policy dùng chung, nên không được dùng nó làm bằng chứng duy nhất cho quyền.

**Khi dùng.** Dùng ability để giới hạn phạm vi credential ở route/mutation, sau đó chạy Policy và tenant-scoped query cho resource. Chọn `abilities` khi mọi ability phải có, `ability` khi chỉ cần một ability; giữ danh sách ability ổn định để revoke/audit được.

> [!WARNING]
> Test PAT thiếu ability, SPA cookie, token đúng ability nhưng sai owner/tenant và endpoint collection. Ability pass không được phép biến một token hợp lệ thành quyền đọc mọi row.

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
// Output: token hiện tại, token theo user và toàn bộ token lần lượt bị revoke.
```

**Bản chất.** Vòng đời token gồm issuance, expiry và revoke trong credential store; expiry không tự thu hồi token đã phát hành nếu guard không kiểm tra thời hạn, còn danh sách thiết bị chỉ đáng tin khi token có metadata như tên, thời điểm dùng cuối và trạng thái.

**Khi dùng.** Dùng TTL hữu hạn cho token, revoke theo từng thiết bị khi logout/compromise, và revoke toàn bộ khi chính sách yêu cầu sau đổi mật khẩu hoặc khóa tài khoản. Với JWT offline, phải thiết kế denylist, token version hoặc TTL ngắn nếu cần logout có hiệu lực gần như tức thời.

> [!NOTE]
> Không ghi raw bearer token vào log hoặc trả token cũ trong API quản lý thiết bị. Revoke phải chịu được request đồng thời và cache stale; kiểm thử cả logout hai lần, token đã hết hạn và token bị thu hồi giữa lúc request đang chạy.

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
// Output: guard `api` resolve user từ Passport access token thay vì session cookie.
```

| OAuth flow | Dùng cho | Ghi chú |
| --- | --- | --- |
| Authorization Code + PKCE | Public SPA/native/mobile client; delegated user access | Dùng `state`, redirect URI exact-match, PKCE S256; không nhúng client secret vào app phân phối |
| Client Credentials | Machine-to-machine, không có user tương tác | Principal là client/service; kiểm tra middleware `EnsureClientIsResourceOwner` và scope, không giả lập user |
| Device Authorization | Thiết bị nhập liệu hạn chế | Xác minh user code/device code và polling theo protocol |
| Personal access client | Token do chính ứng dụng cấp cho user theo use case Passport | Có thể nặng hơn Sanctum nếu không cần OAuth semantics |
| Password / Implicit grant | Legacy compatibility | Laravel Passport docs không còn khuyến nghị; tránh triển khai mới |

Scope giới hạn quyền mà client được cấp; consent/authorization server không thay policy nghiệp vụ. Passport `CheckToken` yêu cầu **mọi** scope được liệt kê; `CheckTokenForAnyScope` chỉ yêu cầu **ít nhất một**. Laravel 13 Passport còn có `#[AuthorizeToken(...)]`; review method coverage và `anyScope` semantics khi dùng attribute. Không cấp `*` hoặc scope rộng theo mặc định. Với client-credentials token, code phải nhận ra đó là client principal chứ không suy ra user từ `sub`; Passport docs cảnh báo cấu hình client ID kiểu integer có thể va chạm ID user khi tắt UUID.

#### `Passport scopes` và grants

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
// Output: /orders cần mọi scope đã khai báo; /exports chỉ cần một trong hai scope.
```

**Bản chất.** OAuth grant quyết định cách client nhận token và scope giới hạn capability được consent/cấp; `CheckToken`/`CheckTokenForAnyScope` chỉ kiểm tra scope của access token, không chạy Policy trên từng resource.

**Khi dùng.** Dùng Authorization Code + PKCE cho public client, Client Credentials cho machine-to-machine và scope hẹp theo resource/action. Nhận diện client principal riêng trong client-credentials; không suy ra user hoặc ownership từ token scope.

> [!WARNING]
> Không cấp wildcard scope hoặc retry grant tùy ý. Test thiếu từng scope, any/all semantics, redirect URI/PKCE và revoke access/refresh token; scope pass vẫn phải qua domain authorization.

`auth:api` ở ví dụ là guard được cấu hình cho Passport trong ứng dụng; nếu guard name khác, dùng tên đó. Với client-credentials flow, dùng middleware `Laravel\Passport\Http\Middleware\EnsureClientIsResourceOwner` theo tài liệu Passport thay `auth:api` vì principal là client, không phải user. Access token và refresh token có lifecycle riêng. Chọn TTL ngắn theo UX/threat model bằng `Passport::tokensExpireIn()`, `refreshTokensExpireIn()` và `personalAccessTokensExpireIn()`; revoke access token **và** refresh token liên quan khi logout/compromise. `passport:purge` dọn revoked/expired records, không thay revoke. Không dựa vào `expires_at` hiển thị như cơ chế invalidate riêng: Passport ghi expiry trong token; muốn vô hiệu hóa sớm thì revoke.

## JWT: định dạng claims, không phải giải pháp auth hoàn chỉnh


#### `JWT signature` và claims

```php
// Ví dụ contract của một JOSE verifier; không tự viết parser/chữ ký.
$claims = $jwtVerifier->verify(
    token: $accessToken,
    issuer: 'https://issuer.example.test',
    audience: 'orders-api',
    algorithms: ['RS256'],
);
// Output: chỉ nhận claims sau khi signature, issuer, audience và thời hạn đều hợp lệ.
```

**Bản chất.** JWT signed (JWS) bảo vệ integrity/authenticity của claims, không mã hóa payload; verifier phải chọn key/algorithm tin cậy rồi mới dùng `sub`, `scope`, `exp` hoặc `jti`. Decode Base64URL chỉ là đọc dữ liệu, không phải verification.

**Khi dùng.** Dùng JWT offline khi resource server chấp nhận trade-off revoke không tức thời và có JWKS/key rotation vận hành được. Allowlist algorithm/key use, kiểm tra `iss`/`aud`/`exp`/`nbf`, tách access token khỏi ID/reset token và không đặt secret/PII dư thừa trong claims.

> [!WARNING]
> Không tin `alg`, `kid`, `jku` hoặc `sub` trước khi verify; không fetch `jku` tùy ý. Test key rollover, wrong audience, expired/not-before, algorithm downgrade, token type confusion và revoke/denylist policy.

JWT có thể ký (JWS) hoặc mã hóa (JWE); JWT signed thông thường chỉ đảm bảo integrity/authenticity, payload vẫn có thể đọc được. Không đặt password, API key, PII không cần thiết hoặc secret vào payload. Base64URL decode không phải verify chữ ký. Không tin `alg`, `kid`, `jku` hoặc claims trước khi validate bằng thư viện JOSE/JWT được duy trì.

#### `Auth::viaRequest()`

```php
// AppProvidersAuthServiceProvider::boot()
Auth::viaRequest('internal-token', function (Request $request) {
    $token = $request->bearerToken();

    if (! is_string($token) || $token === '') {
        return null;
    }

    return User::query()
        ->where('internal_token_hash', hash('sha256', $token))
        ->where('active', true)
        ->first();
});

// routes/api.php: middleware('auth:internal-token')
// Output: callback trả User|null; null dẫn tới challenge/unauthenticated.
```

**Bản chất.** `viaRequest()` đăng ký một request-based guard callback. Callback tự đọc credential và trả authenticated user hoặc `null`; Laravel không tự cấp revocation, expiry, hashing hay JWT signature verification cho callback này.

**Khi dùng.** Chỉ dùng khi protocol nội bộ nhỏ và policy credential đã được thiết kế rõ. Với bearer token, hash token trong storage, dùng constant-time verification/expiry/revoke và vẫn chạy Policy trên resource; không đặt raw token trong log.

> [!NOTE]
> Với callback này, `null` có thể là credential thiếu, token hết hạn, token bị revoke hoặc user inactive; hãy map chúng về cùng public challenge nhưng ghi metric nguyên nhân ở phía server. Test hash lookup, expiry/revoke, timing và tenant/principal mapping riêng.

#### `Auth::extend()`

```php
// AppProvidersAuthServiceProvider::boot()
Auth::extend('signed-service', function ($app, string $name, array $config) {
    return new SignedServiceGuard(
        request: $app['request'],
        provider: Auth::createUserProvider($config['provider'] ?? null),
        keyResolver: $app->make(ServiceKeyResolver::class),
    );
});

// config/auth.php: 'guards' => ['service' => ['driver' => 'signed-service', ...]]
// Output: guard factory tạo driver theo config; middleware auth:service dùng driver đó.
```

**Bản chất.** `extend()` đăng ký một guard driver mới ở auth manager. Closure/factory tạo guard với request, provider và dependency riêng; đây là seam để đóng gói protocol thay vì nhúng kiểm tra token trong controller.

**Khi dùng.** Dùng khi cơ chế xác thực có lifecycle và test contract đủ rõ. Guard phải xử lý credential thiếu/sai, cache key an toàn, logout/expiry và principal resolution; đừng dùng `extend()` chỉ để đổi tên một Sanctum/Passport guard có sẵn.

> [!NOTE]
> `extend()` được đăng ký toàn application và có thể ảnh hưởng mọi route dùng driver đó. Contract test phải bao gồm missing/invalid credential, provider lỗi, expiry/revoke, logout semantics và principal resolution; không chỉ test middleware trả 401.

Validation policy tối thiểu cho resource server:

1. Allowlist thuật toán và ràng buộc mỗi key với đúng thuật toán/key use; từ chối `none`, algorithm downgrade và key type confusion.
2. Verify signature bằng key thuộc issuer tin cậy; không fetch URL `jku` tùy ý từ token (SSRF/key substitution).
3. Kiểm tra `iss`, `aud`, `exp`, `nbf` (và `iat`/`jti` nếu policy yêu cầu), clock skew nhỏ có chủ đích; validate `sub` thuộc namespace/issuer dự kiến.
4. Tách loại token theo `typ`, audience, issuer hoặc key khi access token, ID token, reset token và service token có thể bị nhầm lẫn.
5. Thiết kế rotation/key rollover, cache JWKS an toàn, key compromise response, revocation/denylist hoặc TTL ngắn trước khi bật offline validation.

JWT stateless có thể giảm lookup trung tâm, nhưng logout/revoke thường không có hiệu lực tức thời nếu verifier không hỏi revocation store; đó là trade-off consistency/availability phải chấp nhận rõ. JWT không mặc định “không cần database”, “nhanh hơn” hay “an toàn hơn” opaque token. Passport có token access theo OAuth implementation riêng; đừng giả định có thể parse token Passport bằng một JWT decoder bất kỳ hoặc gọi một JWT library là Passport.

### Khi nào viết custom guard?

Laravel hỗ trợ `Auth::viaRequest()`/`Auth::extend()` để tích hợp authentication scheme riêng. Chỉ dùng khi có protocol nội bộ hoặc upstream identity provider với contract cụ thể; guard phải xác minh credential cryptographically, issuer/audience, expiry, revocation, key rotation, principal mapping, failure behavior và observability. Không tự viết JWT parser, thuật toán chữ ký hoặc OAuth endpoints bằng middleware nhỏ. Đặt external identity mapping riêng và không dùng email làm subject ổn định nếu provider có ID bất biến.

**Bản chất.** Custom guard là một điểm nối để resolve principal từ credential; nó không tự cung cấp semantics của JWT, OAuth, key rotation, expiry hay revoke. Nếu guard chỉ trả về một user sau khi decode payload, đó mới là bước mapping danh tính, chưa phải authentication đầy đủ.

**Khi dùng.** Chỉ viết custom guard khi protocol nội bộ hoặc identity provider có contract mà Sanctum/Passport không biểu diễn được. Hãy định nghĩa trước failure mode cho credential thiếu/sai/hết hạn, clock skew, issuer/audience sai, key rotation, revoked subject và observability; nếu không, custom guard sẽ trở thành security boundary khó audit.

> [!WARNING]
> Một guard mới là contract dùng chung cho toàn ứng dụng. Ghi rõ driver/config, principal mapping và lộ trình migration; không tự viết lại parser chữ ký hoặc biến middleware thành một JWT implementation riêng.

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

## Ví dụ trọng tâm

API này minh họa principal identity, session/token lifecycle and authorization context.

```php
$token = $user->createToken('mobile', ['orders:read'])->plainTextToken;
// Output: token có ability; endpoint vẫn phải kiểm tra ability và resource policy.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Auth::viaRequest()` | Guard callback cho protocol nội bộ nhỏ | Không tự có expiry, revoke hoặc JWT verification |
| `Auth::extend()` | Đóng gói custom guard có lifecycle riêng | Là extension point toàn app, cần test principal resolution |
| Sanctum PAT | Opaque token cho mobile/third-party đơn giản | Token hash trong DB, abilities/revoke rõ |
| Passport | OAuth2 delegation và consent | Có client, grant, scope, key và lifecycle phức tạp hơn |

## Lưu ý khi sử dụng

Trước khi chọn cơ chế, ghi rõ bốn quyết định trong design doc: ai phát hành credential, verifier lấy trạng thái ở đâu, logout/revoke có hiệu lực trong bao lâu, và client lưu credential như thế nào. Đây là các quyết định consistency và threat model, không chỉ là lựa chọn package.

> [!WARNING]
> Nếu chưa có đáp án cho rotation, compromise response và token expiry, chưa nên tự triển khai JWT/custom guard. Dùng Sanctum PAT cho token opaque đơn giản, Passport cho OAuth delegation; chỉ dùng JWT offline khi chấp nhận trade-off revoke và vận hành key/JWKS.

## Tham khảo

- [Laravel Authentication: Passport hay Sanctum](https://laravel.com/framework/docs/13.x/authentication#laravels-api-authentication-services)
- [Laravel Sanctum: API tokens, abilities, expiry và revoke](https://laravel.com/framework/docs/sanctum#api-token-authentication)
- [Laravel Passport: grants, scopes, lifetime và token management](https://laravel.com/framework/docs/13.x/passport)
- [Laravel Authorization](https://laravel.com/framework/docs/13.x/authorization)
- [RFC 7519: JSON Web Token](https://www.rfc-editor.org/rfc/rfc7519.html)
- [RFC 8725: JSON Web Token Best Current Practices](https://www.rfc-editor.org/rfc/rfc8725.html)

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
