# Ranh giới nội dung: Topics và API Catalog

Hai khu vực cùng nói về Laravel nhưng trả lời hai câu hỏi khác nhau. Chúng có thể liên kết và dùng chung một ví dụ, nhưng không nên chép cùng một bài giải thích vào cả hai nơi.

| Khu vực | Câu hỏi chính | Nội dung chuẩn | Không biến thành |
| --- | --- | --- | --- |
| `topics/` | Vì sao hệ thống cần cơ chế này, luồng nào xảy ra, invariant/failure nào phải bảo vệ? | 12 bài mô hình/kiến trúc, thứ tự xử lý, transaction/trust boundary, trade-off, cách đọc source, bài tập và bằng chứng cần thu | Danh sách method, chữ ký đầy đủ, bảng tra API theo phiên bản |
| `api-catalog/` | API nào làm việc này, gọi trên object nào, input/output và giới hạn ra sao? | 38 bài tra cứu, semantics từng API, ví dụ nhỏ, shorthand, so sánh API gần nghĩa, version/driver/package caveat và link reference | Bài kiến trúc tổng quát hoặc bản sao nguyên chương của topic |
| `examples/labs/` | Làm thế nào dựng và quan sát một kịch bản cụ thể? | 14 lab, mã/runbook, fixtures, lệnh, expected observations, giới hạn kiểm chứng và dependency thực tế | Tài liệu tra cứu API thay cho reference |

## Quy tắc duy trì

1. Đặt phần giải thích sâu tại một nguồn chuẩn. Nếu chi tiết là API-specific, chuẩn là bài trong `api-catalog/`; nếu là flow/invariant nhiều subsystem, chuẩn là `topics/`.
2. Khu vực còn lại giữ một câu nêu hệ quả và link tới nguồn chuẩn. Không chép lại bảng API, snippet cấu hình hoặc lịch sử feature chỉ để trang có vẻ đầy.
3. Topic có thể dùng một API đại diện để minh họa cơ chế, nhưng phần precedence, overload, return value, driver/version caveat thuộc catalog.
4. Catalog có thể tóm tắt rủi ro nghiệp vụ, nhưng khi giải thích outbox, idempotency, tenant boundary, rollout hay concurrency protocol thì link sang topic tương ứng.
5. Khi thêm tính năng Laravel mới: cập nhật bài tra API trước; chỉ sửa topic nếu tính năng làm đổi flow/decision/trade-off. Sau đó cập nhật landing page, quick reference và changelog nếu có thay đổi tương ứng.
6. README của mỗi khu vực phải nói rõ audience, câu hỏi được trả lời và nơi chuyển tiếp; mỗi nhóm `api-catalog/01`–`08` có README riêng để tra theo mục tiêu. Lộ trình học trỏ vào topic, tra cứu nhanh trỏ vào catalog, thực hành trỏ vào lab.
7. Khi thêm/đổi bài, đồng bộ README nhóm tương ứng, README tổng khu vực, root README hoặc roadmap nếu ảnh hưởng điều hướng, rồi ghi changelog. Không tăng số đếm bài nếu chỉ thêm README chỉ mục.

## Bản đồ nguồn chuẩn

| Ý định đọc | Nguồn chuẩn | Liên kết bổ trợ |
| --- | --- | --- |
| Eloquent method, relationship, cast, query và schema API | [API Catalog 01 index](../api-catalog/01-eloquent-database/README.md) | [Topic Database/Eloquent](../topics/05-database-eloquent/README.md) giải thích hydration, invariant và contention |
| Authentication/authorization, validation, HTTP security | [API Catalog 02 index](../api-catalog/02-http-security/README.md) | [Topic API boundaries](../topics/11-api-boundaries/README.md) ghép các boundary thành contract |
| Queue/cache/event API | [API Catalog 03 index](../api-catalog/03-queues-events/README.md) | [Topics Application Systems](../topics/06-application-systems/README.md) và [Reliable Workflows](../topics/10-reliable-workflows/README.md) giải thích delivery/failure model |
| View, locale, image và presentation APIs | [API Catalog 04 index](../api-catalog/04-content-presentation/README.md) | Topic liên quan về boundary; lab upload cho lifecycle file |
| Deploy, worker, testing và observability APIs | [API Catalog 05 index](../api-catalog/05-runtime-operations/README.md) | [Topic Operations/Performance](../topics/08-operations-performance/README.md) giải thích SLO, rollout và runbook |
| First-party package APIs | [API Catalog 06 index](../api-catalog/06-first-party-packages/README.md) | Kiểm tra package version, provider docs và integration contract |
| Framework 13 additions | [API Catalog 07 index](../api-catalog/07-laravel-13-additions/README.md) | Dẫn về catalog subsystem để đọc caveat đầy đủ |
| Container và helper APIs | [API Catalog 08 index](../api-catalog/08-core-runtime-apis/README.md) | [Topic Patterns/Architecture](../topics/07-patterns-architecture/README.md) giải thích vai trò trong thiết kế |
| Tenant identity/isolation xuyên nhiều subsystem | [Topic Multi-tenancy](../topics/12-tenant-isolation/README.md) | API cụ thể tra ở auth, Eloquent, container, queue, cache và filesystem catalog |
| Outbox/inbox delivery và crash recovery | [Topic Reliable Workflows](../topics/10-reliable-workflows/README.md) | [Outbox relay lab](../examples/labs/outbox-relay/README.md) triển khai claim/retry/idempotency trên DB và queue mục tiêu |
| API command retry và response replay | [Topic API boundaries](../topics/11-api-boundaries/README.md) | [HTTP idempotency lab](../examples/labs/api-idempotency/README.md) mô phỏng unique-key race và payload mismatch |
| Query performance trong Eloquent | [Topic Database/Eloquent](../topics/05-database-eloquent/README.md) | [Query performance lab](../examples/labs/eloquent-query-performance/README.md) đo N+1, query plan và index |
| Cache stampede và stale data | [Topic Application Systems](../topics/06-application-systems/README.md) | [Cache lab](../examples/labs/cache-stampede/README.md) so sánh `remember`, atomic lock và `flexible` |
| Webhook authentication/replay/delivery | [Topic API boundaries](../topics/11-api-boundaries/README.md) | [Webhook security lab](../examples/labs/webhook-security/README.md) ký raw body, inbox dedupe và persist outbox intent |
| File upload/storage/download authorization | [Topic Application Systems](../topics/06-application-systems/README.md) | [Secure upload lab](../examples/labs/secure-file-uploads/README.md) thực hành quarantine, scan state và private download |
| Schema rollout qua request/worker versions | [Topic Operations](../topics/08-operations-performance/README.md) | [Zero-downtime migration lab](../examples/labs/zero-downtime-migration/README.md) thực hành expand/backfill/contract |
| API test assertion cụ thể | [API Catalog Testing](../api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md) | [Topic Testing Strategy](../topics/09-testing-strategy/README.md) chọn evidence/test boundary |
| Chọn lab theo kỹ năng/dependency | [Labs index](../examples/labs/README.md) | Mỗi lab dẫn ngược tới topic kiến trúc và catalog API liên quan |

## Dấu hiệu nội dung bắt đầu trùng

- Cùng một tính năng 13.x có đoạn giải thích dài, snippet cấu hình và caveat ở cả topic lẫn catalog.
- Topic có bảng liệt kê nhiều API/attribute mà không gắn với một quyết định kiến trúc hoặc failure mode.
- Catalog lặp lại sơ đồ nhiều subsystem, checklist nghiệp vụ hoặc bài tập đã có ở topic.
- Người đọc phải sửa cùng một sự thật/version note ở nhiều trang mỗi lần framework đổi.

Khi gặp các dấu hiệu này, giữ ví dụ và chi tiết tại nguồn chuẩn, rút nơi còn lại thành hệ quả ngắn + link, rồi cập nhật chỉ mục và changelog.
