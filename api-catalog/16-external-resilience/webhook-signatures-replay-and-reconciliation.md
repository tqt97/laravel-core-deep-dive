# Webhook signatures, replay và reconciliation

## Verify đúng bytes

Đọc raw request body, xác minh signature bằng constant-time comparison và kiểm tra timestamp/replay window trước khi parse/dispatch. Payload JSON đã parse không còn là bytes được provider ký.

## Durable receipt

Ghi inbox với unique `(provider, event_id)` và payload hash. Duplicate cùng bytes nên ACK an toàn; cùng event ID nhưng bytes khác là conflict cần alert. Inbox receipt không có nghĩa business side effect đã hoàn tất.

## Recovery

Dispatch sau commit hoặc relay từ inbox/outbox. Có trạng thái attempt, retry/backoff, dead-letter và reconcile API/provider khi response mơ hồ. Không log secret, signature hoặc raw PII.
