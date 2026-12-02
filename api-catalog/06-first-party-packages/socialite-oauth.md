# Laravel Socialite và OAuth login

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Redirect/callback: giữ state verification](#redirectcallback-giu-state-verification)
- [Identity provider không phải user nội bộ](#identity-provider-khong-phai-user-noi-bo)
- [Stateless token lookup và Slack bot](#stateless-token-lookup-va-slack-bot)
- [Test provider flow mà không gọi OAuth thật](#test-provider-flow-ma-khong-goi-oauth-that)
- [Chọn Socialite, Sanctum hay Passport](#chon-socialite-sanctum-hay-passport)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Socialite::driver()->redirect()` | Bắt đầu OAuth authorization redirect | `state`/PKCE/session contract phải được giữ nguyên |
| `Socialite::driver()->user()` | Đổi callback code thành provider user | Verify callback, state, error và account-linking policy |
| `userFromToken($token)` | Đọc profile bằng access token có sẵn | Không phải interactive login; token ownership/expiry do app quản lý |
| `asBotUser()` | Provider-specific bot/app identity | Không map bot thành end-user nếu authorization semantics khác |

## Redirect/callback: giữ state verification

```php
use Laravel\Socialite\Socialite;

Route::get('/auth/github/redirect', fn () =>
    Socialite::driver('github')
        ->scopes(['read:user', 'user:email'])
        ->redirect()
);

Route::get('/auth/github/callback', GitHubCallbackController::class);
// Output: request redirect trả 302 tới authorization URL của GitHub; callback chưa được xử lý ở request này.
```

Callback nên lấy profile bằng `Socialite::driver('github')->user()`, rồi ánh xạ qua bảng liên kết provider. OAuth `state` gắn callback với login attempt và chống login CSRF; mặc định Socialite kiểm tra state. `stateless()` tắt session state verification, chỉ dùng khi stateless client thật sự cần và đã tự xây state one-time gắn với attempt. OIDC `nonce`/PKCE chỉ áp dụng khi protocol/provider flow hỗ trợ; không gọi `stateless()` đơn thuần để chữa lỗi session/cookie cấu hình.

Callback cần xử lý cả người dùng từ chối consent, provider timeout và state mismatch; không biến mọi lỗi callback thành đăng nhập thành công hoặc tự chuyển tiếp đến URL do client truyền. Hãy giữ redirect đích trong session/allowlist và xóa attempt state sau khi hoàn tất.

#### `Socialite::driver()->redirect()`

```php
return Socialite::driver('github')
    ->scopes(['read:user', 'user:email'])
    ->redirect();

// Output: response 302 chứa authorization URL với state; browser tiếp tục tới GitHub.
```

**Bản chất.** `redirect()` tạo response điều hướng tới authorization endpoint của provider. Nó lưu/đính kèm state theo driver và chưa đổi authorization code thành identity local.

**Khi dùng.** Dùng ở request bắt đầu interactive login. Giữ session/cookie/state qua redirect; không dùng API này để xác thực token đã có hoặc tự coi redirect thành đăng nhập thành công.

> [!WARNING]
> Khi kiểm tra, response phải giữ đúng state/redirect contract và không nhận `return` URL tùy ý. Provider denial hoặc session mất state phải đi vào error path, không tạo local session.

#### `Socialite::driver()->user()`

```php
$providerUser = Socialite::driver('github')->user();

// Output: callback code được đổi thành provider profile sau khi state/session verification thành công.
```

**Bản chất.** `user()` chạy ở callback request, đọc credential do provider trả về rồi lấy profile theo driver. Đây là bước tạo provider identity trong application context; nó không tự quyết định account linking, authorization nội bộ hoặc session lifetime.

**Khi dùng.** Dùng sau callback đã được route đúng và session/state/PKCE contract còn hợp lệ. Map bằng `(provider, provider_user_id)` rồi áp dụng policy reauthentication nếu muốn link vào user hiện tại; không dùng email provider như unique identity tuyệt đối.

> [!IMPORTANT]
> Khi kiểm tra, state mismatch, consent denial, expired code, timeout và provider profile thiếu email phải không tạo session/link account. Unique index và conflict handling phải bảo vệ hai callback đồng thời.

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
// Output: identity đã tồn tại mới được login; account chưa liên kết không được tự động gắn chỉ vì email trùng.
```

- Khóa identity theo cặp `(provider, provider_user_id)` với unique index; email có thể đổi, thiếu hoặc không verified.
- Không tự động gắn provider account vào user hiện tại chỉ vì email trùng nếu chưa có proof/reauth flow rõ ràng.
- Nếu tạo user mới, kiểm tra email verified claim của provider và local verification policy; không mặc định mọi provider trả email/verified status đáng tin như nhau.
- Callback cần chống duplicate/race (unique index + conflict handling), chỉ cho redirect nội bộ allowlist và không dùng `return` URL không validate.
- Chỉ xin scopes cần thiết. Access/refresh tokens là secrets: mã hóa-at-rest nếu lưu, giới hạn retention/revoke, không đưa vào logs hoặc browser response.
- Tách thao tác **unlink** khỏi xóa user nội bộ: unlink xóa quan hệ identity local và token local theo policy; revoke token phía provider là API riêng, không phải hành vi mà Socialite tự làm khi xóa record. Trước khi unlink identity cuối cùng, kiểm tra user còn phương thức đăng nhập khác.

`with([...])` thêm provider-specific optional parameters nhưng không truyền reserved `state` hay `response_type`; `scopes()` merge scope hiện có, còn `setScopes()` thay toàn bộ danh sách. Provider profile fields/refresh semantics khác nhau; map vào DTO/domain model thay vì phụ thuộc object provider ở business core.

## Stateless token lookup và Slack bot

#### `userFromToken($token)`

```php
$providerUser = Socialite::driver('github')->userFromToken($accessToken);

// Output: profile từ access token hiện có; không tạo redirect/session OAuth mới.
```

**Bản chất.** `userFromToken()` gọi provider bằng access token đã có và trả về profile/principal tương ứng. Nó không tạo authorization redirect, không tự lưu session và không chứng minh token thuộc user đang đăng nhập trong ứng dụng.

**Khi dùng.** Dùng cho token lookup đã có ownership/expiry/scope policy. Token là secret; không nhận token tùy ý từ client rồi gọi provider mà thiếu authorization và rate limit.

> [!NOTE]
> Khi kiểm tra, token hết hạn, sai scope hoặc thuộc tenant khác phải bị provider/application reject và không tạo local session; access token không xuất hiện trong log.

#### `asBotUser()`

```php
return Socialite::driver('slack')
    ->asBotUser()
    ->userFromToken($botToken);

// Output: identity bot/app của workspace, không phải end-user OAuth identity.
```

**Bản chất.** `asBotUser()` đổi provider client sang bot/app principal cho flow Slack; token trả về đại diện workspace/app, không phải identity end-user và không nên tự map thành local user.

**Khi dùng.** Dùng cho Slack bot integration cần app/bot principal. Tách bot credential khỏi user credential và map capability theo workspace/tenant; không cấp quyền user chỉ vì bot gọi thành công.

> [!NOTE]
> Khi kiểm tra, principal trả về là bot/app của workspace, không được gán quyền end-user chỉ vì provider call thành công.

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
// Output: fake provider profile được callback sử dụng; test không gọi OAuth provider thật.
```

Fake kiểm tra callback mapping/session/user persistence; nó không xác nhận provider app credentials, redirect URI, state/cookie behavior trên domain production, requested scopes hay token revocation. Có thể fake riêng redirect route để không gọi provider.

`User::fake()` cung cấp default token fields để test callback mapping; hãy override `approvedScopes`, `expiresIn`, `refreshToken` khi code của bạn phụ thuộc chúng. Bài test của redirect và callback nên tách riêng: fake redirect chứng minh route gọi flow đúng, fake callback chứng minh mapping/account-linking, còn smoke test staging mới xác minh cấu hình OAuth bên provider.

## Chọn Socialite, Sanctum hay Passport

| Nhu cầu | Công cụ |
| --- | --- |
| Đăng nhập bằng identity ngoài (Google/GitHub/Slack…) | Socialite |
| First-party SPA session hoặc personal access token đơn giản | Sanctum |
| OAuth2 authorization server, client credentials/delegated clients | Passport |

Social login trả identity để ứng dụng tự tạo session/token. Socialite không phát token của API bạn; Sanctum không làm OAuth login provider; Passport không cần thiết chỉ để thêm nút “Login with Google”.

## Ví dụ trọng tâm

API này minh họa cách tách provider identity khỏi local session và authorization context.

```php
$providerUser = Socialite::driver('github')->user();
$identity = SocialAccount::query()->where([
    'provider' => 'github',
    'provider_user_id' => (string) $providerUser->getId(),
])->firstOrFail();

Auth::login($identity->user);
// Output: callback profile được map bằng provider identity; session local chỉ tạo sau policy/account check.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| Socialite | Web browser OAuth identity | State/CSRF, callback và account linking |
| Sanctum | first-party/mobile token | ability/expiry/revoke |
| Passport/OAuth | ủy quyền cho bên thứ ba | grant/scope/consent |

## Lưu ý khi sử dụng

> [!WARNING]
> Socialite là OAuth identity flow; Sanctum cấp first-party API auth; Passport là delegated authorization.

## Tham khảo

- [Laravel Socialite 13.x](https://laravel.com/docs/13.x/socialite)
- [Sanctum](https://laravel.com/docs/13.x/sanctum)
- [Passport](https://laravel.com/docs/13.x/passport)

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
