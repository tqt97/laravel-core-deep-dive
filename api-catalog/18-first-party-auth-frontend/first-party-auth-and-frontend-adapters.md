# First-party auth và frontend adapters

## Fortify

Fortify cung cấp routes/actions/contracts cho authentication backend như login, reset, verification và MFA; UI là trách nhiệm ứng dụng/starter kit. Giữ rate limit, session rotation, password confirmation, recovery code và passkey origin/RP ID đúng environment.

## Passport

Passport là OAuth2 authorization server. Chọn khi cần client registry, delegated consent, scopes, refresh tokens hoặc client credentials; không dùng chỉ để phát personal token đơn giản. Access/refresh token revoke, key provisioning và client principal cần lifecycle riêng.

## Folio, Inertia, Livewire

Folio maps filesystem pages to routes; vẫn cần middleware/authorization và route inventory sau discovery. Inertia chuyển page props/history giữa server và client; props là public representation. Livewire round-trip state cần validate/authorize mỗi action, vì hidden/disabled UI không phải security.

## Testing

Test package config/routes/provider discovery separately from business feature tests. Browser/E2E mới chứng minh hydration/navigation; feature test mới chứng minh server policy/error contract. Fake package adapter không chứng minh browser/provider behavior.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by first party auth and frontend adapters. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a principal from tenant B reaches a tenant A resource after session/token state changes. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của first party auth and frontend adapters là the state transition and correlation evidence for first party auth and frontend adapters. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
