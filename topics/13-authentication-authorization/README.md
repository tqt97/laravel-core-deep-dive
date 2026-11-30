# Authentication và authorization: ai đang được phép làm gì?

## Câu hỏi trung tâm

Authentication trả lời “principal là ai?”. Authorization trả lời “principal đó được làm gì trên resource nào?”. Hai câu hỏi này có thể dùng chung user model nhưng không được gộp thành một lớp kiểm tra.

## Flow chuẩn

```text
request -> resolve credentials -> authenticate principal
        -> resolve tenant/resource -> authorize action
        -> execute use case -> serialize permitted result
```

Guard quyết định cách đọc danh tính. Session, Sanctum token, Passport OAuth và custom guard có vòng đời, khả năng thu hồi và trust model khác nhau. Policy/Gate quyết định quyền trên hành động; middleware chỉ nên chặn sớm các điều kiện chung.

## Những invariant phải giữ

- Không nhận `user_id`, `tenant_id` hoặc role từ client làm nguồn sự thật.
- Authorization phải chạy sau khi resource được resolve trong đúng scope.
- Token hết hạn/thu hồi phải thất bại nhất quán trên mọi entry point.
- Response không được serialize field chỉ vì model đã load field đó.
- Hành động nhạy cảm cần audit actor, target, reason và request/correlation ID.

## Sai lầm gần gũi

`auth()->check()` chỉ nói request đã có principal; nó không chứng minh principal có quyền sửa order cụ thể. `can:update,order` cũng không thay cho tenant-scoped lookup. Nếu lookup toàn cục xảy ra trước policy, endpoint có thể rò sự tồn tại của resource khác tenant qua 403/404 timing hoặc message.

## Quyết định kiến trúc

| Nhu cầu | Primitive phù hợp | Cần kiểm tra thêm |
| --- | --- | --- |
| Web browser của app | session cookie | CSRF, session rotation, logout/revocation |
| SPA cùng first-party domain | Sanctum cookie | stateful domains, CORS credentials, CSRF |
| Mobile/personal token | Sanctum PAT | ability, expiry, per-device revoke |
| Delegated third-party access | OAuth2/Passport | redirect/state, scope, consent, rotation |

## Bài tập

Thiết kế ma trận actor × action × resource × tenant. Thêm test cho not-found, forbidden, cross-tenant lookup, revoked token và response field leakage. Đối chiếu chi tiết API ở [authentication catalog](../../api-catalog/02-http-security/authentication-session-and-crypto.md).

## Ma trận lỗi và điều kiện chứng minh

| Failure | Rủi ro | Proof cần có |
| --- | --- | --- |
| Credential đúng nhưng principal bị disable | truy cập vẫn thành công | auth middleware/guard test và revoke/disable propagation |
| Resource tồn tại ở tenant khác | IDOR hoặc resource enumeration | scoped lookup, policy result và response indistinguishability |
| Token/session bị replay hoặc stale | side effect nhạy cảm lặp | expiry/revocation test, rotation và audit event |
| Authorization pass nhưng response leak field | lộ PII/secret | resource allowlist và serialized payload assertion |

Phân biệt rõ authentication, authorization, resource scoping và representation filtering; mỗi lớp có actor, input và failure evidence riêng. Bài chỉ được xem là hoàn chỉnh khi ma trận quyền được kiểm tra qua HTTP entry point và use case nội bộ, vì gọi service trực tiếp có thể bỏ qua middleware nhưng không được bỏ qua policy.
