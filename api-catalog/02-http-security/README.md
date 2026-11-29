# 02 · HTTP và bảo mật

Nhóm API tại ranh giới HTTP: xác thực, authorization, validation, browser security, outbound HTTP và lỗi. Tách rõ authentication (ai gọi), authorization (được làm gì), validation (input có hợp lệ) và response contract.

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Authentication, Session và Crypto](authentication-session-and-crypto.md) | Xây login web, session, password hoặc mã hóa dữ liệu | throttling, cookie/session lifecycle, password reset/verification, TOTP/passkeys, Hash/Crypt |
| [API authentication, token, JWT, Sanctum và Passport](api-authentication-tokens-jwt-and-passport.md) | Chọn auth cho SPA, mobile, service hoặc OAuth client | Sanctum PAT/abilities, Passport grants/scopes, JWT signature/claims/key rotation/revocation |
| [Authorization và routing](authorization-and-routing.md) | Bảo vệ route/resource và giới hạn request | Gate/Policy, middleware, binding, signed URL, rate limit, proxy trust và URI |
| [CSRF, CORS và browser boundaries](csrf-cors-and-browser-boundaries.md) | Tích hợp browser, SPA hoặc webhook | CSRF, credentialed CORS, Sanctum cookie flow, request forgery và webhook trust boundary |
| [Security headers và CSP](security-headers-and-csp.md) | Thiết lập browser response policy | CSP/nonce/Report-Only, HSTS/proxy, frame ancestors, cache/content headers |
| [Validation và Request](validation-and-requests.md) | Chuẩn hóa/validate input và upload | Form Request, `safe`, `exclude`/`prohibited`, nested allowlist, numeric bounds, tenant-scoped lookup |
| [HTTP Client và Response](http-client-and-responses.md) | Gọi dịch vụ ngoài và xử lý response | timeout/retry/pool/fake, URI templates, SSRF/redirect, middleware và streaming |
| [Exception reporting và rendering](exception-reporting-and-rendering.md) | Chuẩn hóa lỗi HTTP và logging | report/render boundary, JSON negotiation, context, throttling và log storm |

## Chọn bài theo luồng

1. Chọn danh tính client trong bài [API authentication](api-authentication-tokens-jwt-and-passport.md), rồi thiết kế quyền bằng [Authorization](authorization-and-routing.md).
2. Ràng buộc input trong [Validation](validation-and-requests.md); với file riêng tư, xem [lab secure upload](../../examples/labs/secure-file-uploads/README.md).
3. Với browser, đọc [CSRF/CORS](csrf-cors-and-browser-boundaries.md) và [CSP/headers](security-headers-and-csp.md).
4. Với tích hợp ngoài, đọc [HTTP Client](http-client-and-responses.md), [exception contract](exception-reporting-and-rendering.md) và [lab webhook security](../../examples/labs/webhook-security/README.md).

> Không xem CORS, UUID khó đoán, IP allowlist hay JWT như authorization thay thế. Xác minh cấu hình proxy, cookie domain/SameSite, token storage và package version của ứng dụng.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
