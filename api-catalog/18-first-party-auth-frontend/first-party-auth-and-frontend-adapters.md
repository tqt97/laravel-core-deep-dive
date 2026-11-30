# First-party auth và frontend adapters

## Fortify

Fortify cung cấp routes/actions/contracts cho authentication backend như login, reset, verification và MFA; UI là trách nhiệm ứng dụng/starter kit. Giữ rate limit, session rotation, password confirmation, recovery code và passkey origin/RP ID đúng environment.

## Passport

Passport là OAuth2 authorization server. Chọn khi cần client registry, delegated consent, scopes, refresh tokens hoặc client credentials; không dùng chỉ để phát personal token đơn giản. Access/refresh token revoke, key provisioning và client principal cần lifecycle riêng.

## Folio, Inertia, Livewire

Folio maps filesystem pages to routes; vẫn cần middleware/authorization và route inventory sau discovery. Inertia chuyển page props/history giữa server và client; props là public representation. Livewire round-trip state cần validate/authorize mỗi action, vì hidden/disabled UI không phải security.

## Testing

Test package config/routes/provider discovery separately from business feature tests. Browser/E2E mới chứng minh hydration/navigation; feature test mới chứng minh server policy/error contract. Fake package adapter không chứng minh browser/provider behavior.
