# Fortify và Passport lifecycle

## Fortify backend auth

Fortify đăng ký authentication actions/contracts/routes theo feature config. Login cần throttle, credential validation, session rotation và event/telemetry; password reset/email verification/MFA có token/expiry/recovery lifecycle riêng.

## Passport OAuth2

Passport quản lý client, authorization/consent, access token, refresh token, scopes và key material. Client principal khác user principal; client credentials không được tự suy ra user. Access/refresh revoke, expiry và key rotation phải có runbook.

## Chọn đúng stack

Fortify không phải OAuth authorization server; Passport không cần thiết cho first-party SPA cookie. Sanctum PAT/SPA thường đơn giản hơn khi không cần delegated OAuth. Test token expiry, revoke, scope, policy và migration/key provisioning trên package version mục tiêu.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by fortify and passport lifecycle. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến state from a previous request remains reachable in a new worker cycle. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của fortify and passport lifecycle là the state transition and correlation evidence for fortify and passport lifecycle. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
