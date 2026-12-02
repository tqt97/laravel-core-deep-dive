# Fortify và Passport lifecycle

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Fortify cung cấp authentication backend/headless contracts; Passport là OAuth2 authorization server. Chọn theo trust model và client lifecycle, không theo việc package có nhiều API hơn.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Fortify authentication lifecycle](#fortify-authentication-lifecycle)
- [Passport OAuth2 lifecycle](#passport-oauth2-lifecycle)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `Fortify::authenticateUsing()` | Custom credential authentication | Không bỏ password policy, throttle và timing-safe failure |
| `RateLimiter::for()` | Giới hạn login/OTP attempts | Key phải gắn đúng actor/IP/tenant và không leak account existence |
| `Password::broker()` | Chọn reset token/provider lifecycle | Không login user và không thay password policy |
| `Password::reset()` | Consume token và đổi password | Phải invalidate session/token theo policy |
| `Passport::actingAs()` | Giả lập OAuth principal trong test | Không chứng minh access token/key/expiry production |
| `$request->user()->tokenCan()` | Kiểm tra delegated scope | Không thay Policy/ownership/tenant authorization |
| Passport access token | Gọi resource server | Expiry, revoke, audience và key lifecycle là contract riêng |
| Refresh token | Cấp access token mới | Rotation/reuse detection và revoke cần policy rõ |

## Fortify authentication lifecycle

Fortify xử lý backend authentication flow như login, password reset, email verification, two-factor authentication và logout. UI có thể do ứng dụng/starter kit cung cấp, nhưng credential validation, throttle, session rotation và event lifecycle vẫn phải được kiểm soát ở server.

#### `Fortify::authenticateUsing()`

```php
Fortify::authenticateUsing(function (Request $request): ?User {
    $user = User::query()
        ->where('email', $request->string('email')->lower())
        ->first();

    return $user && Hash::check($request->string('password'), $user->password)
        ? $user
        : null;
});
// Output: Fortify nhận User khi credential hợp lệ; null đi qua failure/throttle flow của Fortify.
```

**Bản chất.** Callback là authentication seam: nó nhận request và trả principal hoặc `null`. Nó không nên tự tạo session, trả token hay quyết định resource permission.

**Khi dùng.** Dùng khi credential lookup cần logic đặc thù như legacy identifier, tenant-aware provider hoặc account state. Giữ failure behavior đồng nhất để không leak email existence; không log password và không bypass password hash verification.

> [!WARNING]
> Custom callback có thể vô tình bỏ MFA, lockout, email verification hoặc password rehash. Chỉ thay đúng seam cần thiết và test toàn bộ login pipeline.

> [!IMPORTANT]
> Khi kiểm tra, credential sai, user không tồn tại và user bị khóa phải có failure response/thời gian quan sát tương đương; callback không được leak account existence qua status hoặc message.

#### `RateLimiter::for()`

```php
RateLimiter::for('login', function (Request $request): Limit {
    return Limit::perMinute(5)->by(
        Str::lower($request->string('email')).'|'.$request->ip()
    );
});
// Output: login attempts bị giới hạn theo identity + network key; key design quyết định khả năng bypass/false positive.
```

**Bản chất.** Rate limiter là admission control cho attempts, không phải account lock state và không thay credential validation.

**Khi dùng.** Kết hợp identity key, IP/device signal và tenant context theo threat model. Đừng dùng email-only key khiến attacker khóa account; đừng dùng IP-only key khiến một NAT bị khóa chung.

> [!WARNING]
> Khi kiểm tra, thử nhiều email trên một IP và một email qua nhiều IP; limiter phải giảm brute-force nhưng không biến một request attacker thành account lockout vô hạn.

#### `Password::broker()`

```php
$status = Password::broker()->sendResetLink([
    'email' => $request->string('email')->lower(),
]);

return back()->with('status', __($status));
// Output: broker trả status code; response nên không phân biệt email tồn tại hay không.
```

**Bản chất.** Password broker chọn user provider, token repository, expiry và reset notification configuration. Nó tạo/reset token flow, không authenticate user và không đặt password policy thay application.

**Khi dùng.** Dùng broker cho forgot-password flow có token expiry, single-use semantics, rate limit và notification delivery. Kiểm tra token hash/storage, URL host và queue mail; không đưa token vào log.

> [!NOTE]
> Token reset phải có expiry và single-use tiêu chí kiểm chứng: token đã consume hoặc hết hạn không được reset lần hai, còn response gửi reset không được xác nhận email có tồn tại.

#### `Password::reset()`

```php
$status = Password::reset(
    $request->only('email', 'password', 'password_confirmation', 'token'),
    function (User $user, string $password): void {
        $user->forceFill([
            'password' => Hash::make($password),
            'remember_token' => Str::random(60),
        ])->save();

        // Revoke sessions/tokens theo policy của ứng dụng tại đây.
    },
);

// Output: token hợp lệ được consume và password được đổi; failure trả status code rõ.
```

**Bản chất.** `reset()` xác minh token/email, gọi callback đổi password và hoàn tất reset lifecycle. Việc đổi password không tự đồng nghĩa mọi session/API token đã bị revoke theo policy mong muốn.

**Khi dùng.** Validate password strength, invalidate remember/session/token nếu threat model yêu cầu, audit reset và thông báo user. Không trả token mới trực tiếp từ reset callback nếu chưa có decision về session takeover.

> [!IMPORTANT]
> Khi kiểm tra, sau reset, session/remember token/API token cũ phải còn hiệu lực hay bị revoke đúng theo policy đã công bố; không để callback ngầm tạo session takeover ngoài ý muốn.

## Passport OAuth2 lifecycle

#### `Passport::actingAs()`

```php
Passport::actingAs($user, ['orders:read']);

$response = $this->getJson('/api/orders');

// Output: test request có principal/scope giả lập; không tạo access token hoặc chạy key verification thật.
```

**Bản chất.** `actingAs()` là test helper để đặt OAuth-authenticated user và scopes trong request test. Nó bỏ qua một phần protocol path có thật.

**Khi dùng.** Dùng để test controller/policy nhanh. Tách test thật cho authorization-code/client-credentials, key loading, expiry, revoke, audience và scope middleware khi cần kiểm chứng OAuth integration.

> [!IMPORTANT]
> Passing với `actingAs()` không chứng minh token production được ký/parse/expire/revoke đúng.

> [!NOTE]
> Tách test helper authorization khỏi integration test grant/token. Nếu chỉ dùng `actingAs()`, lỗi key rotation, malformed JWT và expired token sẽ không bị phát hiện.

#### `$request->user()->tokenCan()`

```php
abort_unless(
    $request->user()?->tokenCan('orders:read'),
    403,
    'Missing scope',
);

$this->authorize('viewAny', Order::class);
// Output: scope cho phép capability; Policy vẫn quyết định actor có quyền trên domain resource.
```

**Bản chất.** `tokenCan()` kiểm tra delegated scope của access token. Scope thường là coarse-grained capability, không encode ownership hoặc row-level tenant rule.

**Khi dùng.** Kiểm tra scope trước khi vào capability, sau đó chạy Policy/Gate và tenant scope. Giữ scope names versioned, documented và không dùng scope như role string tùy tiện.

> [!WARNING]
> Có scope `orders:read` không đồng nghĩa được đọc mọi order. Test cùng scope với resource khác tenant và resource không thuộc actor để chứng minh row-level authorization vẫn hoạt động.

#### `Passport access token`

```php
$response = Http::withToken($accessToken)
    ->acceptJson()
    ->get($resourceServerUrl.'/api/orders');

// Output: resource server xác minh bearer token theo Passport key/config; token hết hạn/revoke phải bị từ chối.
```

**Bản chất.** Access token là credential delegated cho resource server. Key material, issuer/audience, expiry, revoke, client và user principal đều là các phần của lifecycle.

**Khi dùng.** Chỉ cấp scope tối thiểu, TTL phù hợp và lưu token an toàn. Resource server không nên tin client tự khai user ID trong body; identity phải đến từ verified token.

> [!WARNING]
> Khi kiểm tra, expired, revoked, wrong audience và signature bằng key cũ phải fail trước controller; chỉ token hợp lệ mới được resolve principal từ claim đã verify.

#### `Refresh token`

```php
$response = Http::asForm()->post($oauthUrl.'/oauth/token', [
    'grant_type' => 'refresh_token',
    'refresh_token' => $refreshToken,
    'client_id' => $clientId,
    'client_secret' => $clientSecret,
]);

// Output: provider cấp access token mới theo refresh policy; lỗi reuse/revoke phải buộc re-authenticate.
```

**Bản chất.** Refresh token kéo dài session OAuth mà không gửi credential gốc mỗi lần. Rotation, reuse detection, revoke và client authentication quyết định mức an toàn.

**Khi dùng.** Dùng secure storage, không đưa refresh token vào browser JS nếu threat model không cho phép. Khi refresh thất bại, phân biệt transient provider error với invalid/revoked token; không retry vô hạn.

> [!IMPORTANT]
> Nếu bật rotation, refresh token cũ phải bị vô hiệu sau lần dùng hợp lệ; reuse token cũ phải tạo security signal hoặc revoke family theo policy, không cấp thêm token âm thầm.

## Ví dụ trọng tâm

```php
public function index(Request $request): JsonResponse
{
    abort_unless($request->user()?->tokenCan('orders:read'), 403);

    $orders = Order::query()
        ->where('tenant_id', $request->user()->tenant_id)
        ->where('user_id', $request->user()->getKey())
        ->latest('id')
        ->paginate(20);

    return OrderResource::collection($orders)->response();
}
// Output: OAuth scope, tenant/ownership Policy và representation đều được kiểm tra ở các boundary riêng.
```

## So sánh API gần nghĩa

| Stack/API | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| Fortify | Backend auth/headless login/reset/MFA | Không phải OAuth authorization server |
| Session auth | Browser cùng app | CSRF/session rotation, không cần delegated consent |
| Sanctum | First-party SPA/PAT | Đơn giản hơn OAuth, ability không phải ownership |
| Passport | Third-party delegated OAuth2 | Client/grant/scope/key/refresh lifecycle |
| `actingAs()` | Unit/feature test auth branch | Không kiểm chứng protocol/token thật |
| `tokenCan()` | Scope capability check | Không thay Policy/tenant authorization |

## Lưu ý khi sử dụng

> [!WARNING]
> Không chọn Passport chỉ vì cần “API login”. Nếu chỉ có first-party SPA hoặc personal token, Sanctum thường có trust model nhỏ hơn; Passport chỉ đáng dùng khi cần OAuth delegated flow.

> [!NOTE]
> Test auth package config, key provisioning, token expiry/revoke, redirect/state/PKCE và Policy branch riêng; một test controller với `actingAs()` không bao phủ các boundary đó.

- Không leak account existence trong login/reset response.
- Rotate/revoke key và token theo runbook; theo dõi client không còn sử dụng.
- Scope phải nhỏ, ổn định và không chứa quyền row-level mơ hồ.
- Password reset, MFA recovery và refresh token đều là account takeover boundary cần audit.

## Tham khảo

- [Tài liệu Laravel 13 — Fortify](https://laravel.com/docs/13.x/fortify)
- [Tài liệu Laravel 13 — Passport](https://laravel.com/docs/13.x/passport)
- [Tài liệu Laravel 13 — Authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
