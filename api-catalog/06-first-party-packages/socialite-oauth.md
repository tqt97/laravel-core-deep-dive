# Laravel Socialite và OAuth login

> Socialite là package chính thức cài riêng (`composer require laravel/socialite`). Nó kết nối OAuth provider; không tự thay authentication/authorization model, account-linking policy hay OAuth server.

## Redirect/callback: giữ state verification

```php
use Laravel\Socialite\Socialite;

Route::get('/auth/github/redirect', fn () =>
    Socialite::driver('github')
        ->scopes(['read:user', 'user:email'])
        ->redirect()
);

Route::get('/auth/github/callback', GitHubCallbackController::class);
```

Callback nên lấy profile bằng `Socialite::driver('github')->user()`, rồi ánh xạ qua bảng liên kết provider. OAuth `state` gắn callback với login attempt và chống login CSRF; mặc định Socialite kiểm tra state. `stateless()` tắt session state verification, chỉ dùng khi stateless client thật sự cần và đã tự xây state one-time gắn với attempt. OIDC `nonce`/PKCE chỉ áp dụng khi protocol/provider flow hỗ trợ; không gọi `stateless()` đơn thuần để chữa lỗi session/cookie cấu hình.

Callback cần xử lý cả người dùng từ chối consent, provider timeout và state mismatch; không biến mọi lỗi callback thành đăng nhập thành công hoặc tự chuyển tiếp đến URL do client truyền. Hãy giữ redirect đích trong session/allowlist và xóa attempt state sau khi hoàn tất.

## Identity provider không phải user nội bộ

```php
// Bảng social_accounts nên có unique(provider, provider_user_id).
$identity = SocialAccount::query()
    ->where('provider', 'github')
    ->where('provider_user_id', (string) $providerUser->getId())
    ->first();

if ($identity) {
    Auth::login($identity->user);
}
```

- Khóa identity theo cặp `(provider, provider_user_id)` với unique index; email có thể đổi, thiếu hoặc không verified.
- Không tự động gắn provider account vào user hiện tại chỉ vì email trùng nếu chưa có proof/reauth flow rõ ràng.
- Nếu tạo user mới, kiểm tra email verified claim của provider và local verification policy; không mặc định mọi provider trả email/verified status đáng tin như nhau.
- Callback cần chống duplicate/race (unique index + conflict handling), chỉ cho redirect nội bộ allowlist và không dùng `return` URL không validate.
- Chỉ xin scopes cần thiết. Access/refresh tokens là secrets: mã hóa-at-rest nếu lưu, giới hạn retention/revoke, không đưa vào logs hoặc browser response.
- Tách thao tác **unlink** khỏi xóa user nội bộ: unlink xóa quan hệ identity local và token local theo policy; revoke token phía provider là API riêng, không phải hành vi mà Socialite tự làm khi xóa record. Trước khi unlink identity cuối cùng, kiểm tra user còn phương thức đăng nhập khác.

`with([...])` thêm provider-specific optional parameters nhưng không truyền reserved `state` hay `response_type`; `scopes()` merge scope hiện có, còn `setScopes()` thay toàn bộ danh sách. Provider profile fields/refresh semantics khác nhau; map vào DTO/domain model thay vì phụ thuộc object provider ở business core.

## Stateless token lookup và Slack bot

`userFromToken($token)` lấy profile bằng access token đã có, không phải interactive login flow; token ownership, validity, expiry và scope phải được kiểm soát. Với Slack bot, gọi `asBotUser()` cả lúc redirect lẫn callback; bot token đại diện workspace/app và không đồng nghĩa user identity token.

## Test provider flow mà không gọi OAuth thật

```php
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User;

Socialite::fake('github', User::fake([
    'id' => 'github-42',
    'name' => 'Example User',
    'email' => 'user@example.test',
]));

$response = $this->get('/auth/github/callback');
$response->assertRedirect('/dashboard');
```

Fake kiểm tra callback mapping/session/user persistence; nó không xác nhận provider app credentials, redirect URI, state/cookie behavior trên domain production, requested scopes hay token revocation. Có thể fake riêng redirect route để không gọi provider.

`User::fake()` cung cấp default token fields để test callback mapping; hãy override `approvedScopes`, `expiresIn`, `refreshToken` khi code của bạn phụ thuộc chúng. Bài test của redirect và callback nên tách riêng: fake redirect chứng minh route gọi flow đúng, fake callback chứng minh mapping/account-linking, còn smoke test staging mới xác minh cấu hình OAuth bên provider.

## Chọn Socialite, Sanctum hay Passport

| Nhu cầu | Công cụ |
|---|---|
| Đăng nhập bằng identity ngoài (Google/GitHub/Slack…) | Socialite |
| First-party SPA session hoặc personal access token đơn giản | Sanctum |
| OAuth2 authorization server, client credentials/delegated clients | Passport |

Social login trả identity để ứng dụng tự tạo session/token. Socialite không phát token của API bạn; Sanctum không làm OAuth login provider; Passport không cần thiết chỉ để thêm nút “Login with Google”.

## Nguồn chính thức

- [Laravel Socialite 13.x](https://laravel.com/docs/13.x/socialite)
- [Authentication](https://laravel.com/docs/13.x/authentication)
- [Sanctum](https://laravel.com/docs/13.x/sanctum)
- [Passport](https://laravel.com/docs/13.x/passport)
