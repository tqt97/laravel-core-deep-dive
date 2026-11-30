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

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by threat model and abuse controls. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến an attacker changes an identifier or resource URL to cross a trust boundary. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của threat model and abuse controls là the state transition and correlation evidence for threat model and abuse controls. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
