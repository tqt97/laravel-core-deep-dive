# Fortify và Passport lifecycle

## Fortify backend auth

Fortify đăng ký authentication actions/contracts/routes theo feature config. Login cần throttle, credential validation, session rotation và event/telemetry; password reset/email verification/MFA có token/expiry/recovery lifecycle riêng.

## Passport OAuth2

Passport quản lý client, authorization/consent, access token, refresh token, scopes và key material. Client principal khác user principal; client credentials không được tự suy ra user. Access/refresh revoke, expiry và key rotation phải có runbook.

## Chọn đúng stack

Fortify không phải OAuth authorization server; Passport không cần thiết cho first-party SPA cookie. Sanctum PAT/SPA thường đơn giản hơn khi không cần delegated OAuth. Test token expiry, revoke, scope, policy và migration/key provisioning trên package version mục tiêu.
