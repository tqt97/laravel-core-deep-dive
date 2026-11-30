# First-party auth và frontend adapters

## Package không phải framework magic

Fortify cung cấp backend authentication primitives; Passport cung cấp OAuth2 authorization server; Folio cung cấp file-based routing; Inertia/Livewire là frontend adapters với lifecycle riêng. Mỗi package thêm provider, config, route và upgrade contract.

## Chọn theo seam

| Nhu cầu | Chọn | Rủi ro chính |
| --- | --- | --- |
| Headless auth backend | Fortify | endpoint/UI contract, rate limit, MFA lifecycle |
| OAuth2 delegated clients | Passport | consent, scopes, key/TTL/revoke, client principal |
| File-based pages | Folio | route discovery, naming, middleware/authorization |
| Server-driven SPA | Inertia | props/versioning, asset, history/navigation |
| Stateful component UI | Livewire | request round-trip, authorization mỗi action, state tampering |

Adapter không được làm mất server-side policy, validation hoặc tenant scope. Browser UI state là cache/interaction state, không phải source of truth.

## Bài tập

Viết cùng một order action cho Blade, Inertia/Livewire và API; so sánh error shape, auth state, asset lifecycle và test boundary. Xem [auth/frontend API](../../api-catalog/18-first-party-auth-frontend/first-party-auth-and-frontend-adapters.md).
