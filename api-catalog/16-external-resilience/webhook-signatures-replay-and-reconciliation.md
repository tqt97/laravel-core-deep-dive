# Webhook signatures, replay và reconciliation

## Verify đúng bytes

Đọc raw request body, xác minh signature bằng constant-time comparison và kiểm tra timestamp/replay window trước khi parse/dispatch. Payload JSON đã parse không còn là bytes được provider ký.

## Durable receipt

Ghi inbox với unique `(provider, event_id)` và payload hash. Duplicate cùng bytes nên ACK an toàn; cùng event ID nhưng bytes khác là conflict cần alert. Inbox receipt không có nghĩa business side effect đã hoàn tất.

## Recovery

Dispatch sau commit hoặc relay từ inbox/outbox. Có trạng thái attempt, retry/backoff, dead-letter và reconcile API/provider khi response mơ hồ. Không log secret, signature hoặc raw PII.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by webhook signatures replay and reconciliation. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the same signed event arrives again outside the normal delivery interval. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của webhook signatures replay and reconciliation là the state transition and correlation evidence for webhook signatures replay and reconciliation. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
