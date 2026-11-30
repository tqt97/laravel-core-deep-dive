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

## Câu hỏi trung tâm

Topic này giải thích identity and authorization context. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó a principal from tenant B reaches a tenant A resource after session/token state changes. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 25 first party auth and frontend, evidence cần tạo là the state transition and correlation evidence for 25 first party auth and frontend. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
