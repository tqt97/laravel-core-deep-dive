# Lộ trình học Laravel Core Deep Dive

## Cách dùng lộ trình

Đi lần lượt theo dependency, nhưng học theo lát cắt nhỏ. Mỗi tuần nên hoàn thành một flow có thể giải thích và kiểm chứng thay vì đọc nhiều class mà chưa nối được thành bức tranh.

Topics là lộ trình học cơ chế và thiết kế. Mở [API catalog](../api-catalog/README.md) để tra method/semantics khi cần; không cần đọc cả hai bản song song. Xem [ranh giới nội dung](../docs/CONTENT_BOUNDARIES.md) nếu chưa rõ nên bắt đầu ở đâu.

| Giai đoạn | Chủ đề | Kết quả cần đạt | Bài thực hành |
| --- | --- | --- | --- |
| 0 | PHP nền cho Laravel | Giải thích Composer PSR-4, reflection, attributes, exception, closure, generator, type system và DI | Làm bài tập trong [chuyên đề PHP](../topics/01-php-foundation/README.md) rồi trace container resolve |
| 1 | Request lifecycle | Phân biệt bootstrap, xử lý HTTP, middleware unwind, send/terminate và console path | Làm [example trace lifecycle](../examples/request-lifecycle/README.md); so sánh route thường, short-circuit và exception |
| 2 | Container & providers | Giải thích binding, resolution, singleton, boot | Tạo interface + implementation, bind và inject |
| 3 | Routing & middleware | Hiểu route match, middleware pipeline, binding | Theo request qua middleware và route model binding |
| 4 | Database & Eloquent | Phân biệt Query/Eloquent Builder, hydration, persistence, relationships, N+1, transaction và concurrency | Làm [example query performance](../examples/eloquent-query-performance/README.md), [concurrency](../examples/database-concurrency/README.md) và [zero-downtime migration](../examples/zero-downtime-migration/README.md) |
| 5 | Hệ thống ứng dụng | Phân biệt authentication/authorization, event, queue, cache, filesystem, mail, scheduler và logging | Chạy [production example](../examples/production-systems/README.md), [cache stampede](../examples/cache-stampede/README.md) và [secure upload](../examples/secure-file-uploads/README.md) |
| 6 | Pattern & kiến trúc | Trace pattern theo vai trò thật, phân biệt facade/driver/pipeline/observer và đánh giá abstraction | Chạy [architecture example](../examples/architecture-patterns/README.md); so sánh Strategy với nhánh `match` đơn giản |
| 7 | Vận hành & hiệu năng | Đo bottleneck, deploy an toàn, quản lý worker, secrets và observability | Đo query và cache stampede; xem [cache example](../examples/cache-stampede/README.md), ghi p95/query/queue |
| 8 | Chiến lược kiểm thử | Chọn test boundary; phân biệt fake với integration evidence; bảo vệ quyền và concurrency | Làm ma trận actor-resource-action; thiết kế test hai connection trên DB mục tiêu |
| 9 | Workflow tin cậy | Thiết kế idempotency, outbox/inbox, retries, ordering và compensation | Làm [HTTP idempotency](../examples/api-idempotency/README.md) rồi [outbox relay](../examples/outbox-relay/README.md) |
| 10 | Ranh giới API | Bảo vệ contract đầu vào/đầu ra, JSON:API, versioning, rate limit và private downloads | Làm [HTTP idempotency](../examples/api-idempotency/README.md) và [webhook security](../examples/webhook-security/README.md); review auth/input/replay/abuse |
| 11 | Multi-tenant isolation | Tin cậy tenant identity, enforce membership và ngăn cross-tenant access qua DB/queue/cache/storage | Làm [tenant isolation example](../examples/tenant-isolation/README.md), thêm test cross-tenant và context reset |

## Nhánh đào sâu sau lộ trình lõi

Sau 12 giai đoạn, không nên học mọi package theo một hàng dọc. Chọn nhánh theo công việc cần làm:

| Nhánh | Topic | API/example nên làm |
| --- | --- | --- |
| HTTP application surface | [HTTP state và frontend](../topics/17-http-state-and-frontend/README.md) | [sessions/cookies/responses](../api-catalog/11-http-state-and-responses/sessions-cookies-redirects-urls.md), [HTTP state example](../examples/http-state-contract/README.md) |
| Capacity và abuse control | [Redis/cache/rate limiting](../topics/18-redis-cache-rate-limiting/README.md) | [Redis API](../api-catalog/12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md), [Redis example](../examples/redis-rate-limiting/README.md) |
| Framework extension | [Extensibility/packages](../topics/19-extensibility-and-packages/README.md) | [package API](../api-catalog/13-frontend-and-extensibility/package-macros-contracts-and-prompts.md), [Testbench example](../examples/package-testbench/README.md) |
| Release engineering | [Deployment/release](../topics/20-deployment-release-engineering/README.md) | [rolling deploy example](../examples/rolling-deploy/README.md), [zero-downtime migration](../examples/zero-downtime-migration/README.md) |
| Local development | [Developer tooling](../topics/21-local-development-and-tooling/README.md) | [Dusk/browser contracts](../examples/browser-contract-testing/README.md), Sail/Pint/Tinker/Envoy API |
| Search | [Search/indexing](../topics/22-search-indexing-and-retrieval/README.md) | [search consistency](../examples/search-index-consistency/README.md), Scout indexing API |
| Integrations | [External resilience](../topics/23-resilience-external-integrations/README.md) | [external service resilience](../examples/external-service-resilience/README.md), webhook reconciliation |
| Public API design | [API representation](../topics/24-api-representation-and-contracts/README.md) | [API representation contract](../examples/api-representation-contract/README.md), Resources/JSON:API |
| Package-driven apps | [First-party auth/frontend](../topics/25-first-party-auth-and-frontend/README.md) | [auth/frontend example](../examples/first-party-auth-frontend/README.md), Fortify/Passport/Folio adapters |
| Data platform | [Advanced database](../topics/26-advanced-database-access/README.md) | [multiple connections](../examples/multi-connection-read-model/README.md), EXPLAIN/read model/reconciliation |
| Release configuration | [Configuration/secrets](../topics/27-configuration-secrets-environments/README.md) | [config cache deploy](../examples/config-cache-deploy/README.md), worker reload và rotation |
| Performance engineering | [Performance/capacity](../topics/28-performance-capacity-evidence/README.md) | [capacity baseline](../examples/capacity-baseline/README.md), query/queue/provider evidence |
| Data operations | [Data lifecycle](../topics/29-data-lifecycle-maintenance/README.md) | [retention/pruning](../examples/data-retention-pruning/README.md), archive/orphan/recovery |
| Upgrade work | [Upgrade compatibility](../topics/30-upgrade-compatibility/README.md) | [upgrade example](../examples/upgrade-compatibility/README.md), old payload/cache/schema matrix |
| Security review | [Threat modeling](../topics/31-security-threat-modeling/README.md) | [abuse control](../examples/abuse-control/README.md), negative cases and recovery |
| App composition | [Bootstrap/starter kits](../topics/32-application-bootstrap-starter-kits/README.md) | [starter-kit bootstrap](../examples/starter-kit-bootstrap/README.md), provider/middleware/cache inventory |
| Async orchestration | [Queue orchestration](../topics/33-queue-orchestration/README.md) | [queue batch orchestration](../examples/queue-batch-orchestration/README.md), progress/cancel/replay |
| Domain side effects | [Events/observers](../topics/34-events-observers/README.md) | [event observer contract](../examples/event-observer-contract/README.md), rollback/after-commit/quiet paths |

## Gợi ý lịch 8 tuần (khoảng 2h/ngày)

- Tuần 1: PHP nền + Composer/autoload.
- Tuần 2: lifecycle request, exception và response.
- Tuần 3: container, providers, facade.
- Tuần 4: router, middleware, model binding.
- Tuần 5–6: query builder, Eloquent, transactions, concurrency.
- Tuần 7: validation, auth, events, queues, cache.
- Tuần 8: pattern, performance, tổng kết capstone.

Đây là nhịp tham khảo; phần Database/Concurrency có thể cần thêm thời gian để chạy thử trên MySQL/Redis.

Tài liệu giai đoạn 4: [bài Database và Eloquent](../topics/05-database-eloquent/README.md), [chọn chiến lược persistence](../topics/05-database-eloquent/API_SELECTION.md), [example concurrency](../examples/database-concurrency/README.md). Lab hiện là hướng dẫn; trạng thái runtime cần được ghi sau khi chạy trên DB engine mục tiêu.

Tài liệu giai đoạn 5/7: [hệ thống ứng dụng](../topics/06-application-systems/README.md), [vận hành và bảo mật](../topics/08-operations-performance/README.md), [example queue](../examples/production-systems/README.md), [ma trận phiên bản](../docs/VERSION_MATRIX.md).

Tài liệu giai đoạn 0/6: [PHP foundation](../topics/01-php-foundation/README.md), [patterns/architecture](../topics/07-patterns-architecture/README.md), [Strategy/Pipeline lab](../examples/architecture-patterns/README.md).

Tài liệu giai đoạn 1: [Request lifecycle Laravel 13](../topics/02-request-lifecycle/README.md), [example trace](../examples/request-lifecycle/README.md). Skeleton/source được đối chiếu theo nhánh 13.x; hãy pin tag theo `composer.lock` khi tự debug.

Tài liệu giai đoạn 8–10: [chiến lược kiểm thử](../topics/09-testing-strategy/README.md), [workflow bất đồng bộ tin cậy](../topics/10-reliable-workflows/README.md), [outbox relay lab](../examples/outbox-relay/README.md) và [ranh giới API](../topics/11-api-boundaries/README.md). Các phần concurrency/outbox cần kiểm chứng trên database và queue driver thật; test tuần tự/fake không chứng minh được toàn bộ delivery semantics.

Tài liệu giai đoạn 11: [tenant isolation](../topics/12-tenant-isolation/README.md) và [example](../examples/tenant-isolation/README.md). Cần kiểm chứng composite FK, RLS (nếu dùng) và worker lifecycle trên database/queue thực tế.

## Tiêu chí hoàn thành mỗi giai đoạn

1. Tóm tắt cơ chế bằng lời của mình trong 3–5 phút.
2. Vẽ flow có điểm bắt đầu, biến đổi dữ liệu, nhánh lỗi và điểm kết thúc.
3. Chỉ ra source path và method đã xác minh trên tag Laravel cụ thể.
4. Chạy snippet tối thiểu và ghi output/kết quả.
5. Nêu ít nhất một trade-off, một failure mode và một tình huống không nên dùng.

## Bài tổng hợp

Xây endpoint tạo đơn hàng trong multi-tenant app: resolve tenant + membership, policy/authz, validate request, resolve use case từ container, đọc sản phẩm có tenant scope, khóa tồn kho trong transaction, tạo order/items với tenant constraints, ghi outbox/dispatch sau commit, trả response; test cross-tenant, not-found, authorization, rollback, cạnh tranh MySQL, retry và idempotency. Viết trace từ HTTP entrypoint đến SQL/queue worker và ghi driver/version.
