# 03 · Queue, Event và Realtime

Nhóm API cho công việc bất đồng bộ, điều phối cache, phát sự kiện và cập nhật client. Chú ý phân biệt “đã dispatch”, “đã xử lý” và “đã giao tới người nhận”; retry khiến handler có thể chạy nhiều lần.

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Queue, event dispatch và cache coordination](queues-and-cache.md) | Gửi job, điều khiển retry/lock hoặc cache | after-commit, payload/model restore, timeout/visibility, FIFO, debounce, overlap, cache consistency |
| [Events, Notifications và Mail](events-notifications-mail.md) | Tách side effect và gửi thông báo | queued listener, after-commit/defer, channel routing, locale, fakes/assertions và delivery telemetry |
| [Broadcasting và realtime](broadcasting-and-realtime.md) | Cập nhật giao diện qua WebSocket/EventSource | private/presence authorization, Echo/Mercure, `toOthers`, reconnect và giới hạn delivery |

## Lộ trình tra cứu

1. Đọc [Queue và cache](queues-and-cache.md) để chọn retry, timeout, lock và retention phù hợp.
2. Dùng [Events/Notifications/Mail](events-notifications-mail.md) cho side effect; dùng [Broadcasting](broadcasting-and-realtime.md) như tín hiệu realtime cho client.
3. Với cập nhật cần bền vững giữa DB và broker, tham khảo [transactional outbox lab](../../examples/labs/outbox-relay/README.md); với retry an toàn từ client, xem [idempotency lab](../../examples/labs/api-idempotency/README.md).

> Unique job hoặc cache lock không tự đảm bảo exactly-once. Thiết kế handler idempotent, đặt `timeout` thấp hơn broker visibility/`retry_after`, và theo dõi backlog, failed jobs, dead-letter cùng thời gian xử lý.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
