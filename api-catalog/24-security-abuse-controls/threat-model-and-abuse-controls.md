# Threat model và abuse controls

## Ma trận control

| Rủi ro | Control chính | Bằng chứng cần có |
| --- | --- | --- |
| IDOR/cross-tenant | scoped query + policy | negative tests trên mọi entry point |
| Replay | timestamp + signature + inbox/idempotency | duplicate/conflict fixture |
| SSRF | URL allowlist + redirect/IP/size/timeout policy | redirect/private-IP tests |
| Resource exhaustion | body/file/page/time/queue caps | large input/timeout metrics |
| Credential abuse | throttle/MFA/session rotation | 401/429/audit behavior |
| Log leakage | redaction/context policy | log snapshot/secret scan |

Rate limit không thay authorization; CSRF/CORS không thay identity; signed URL không thay resource policy; validation không thay database constraint. Security boundary phải được lặp lại ở HTTP, job, command, export, webhook và storage path.
