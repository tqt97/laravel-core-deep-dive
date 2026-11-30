# Kế hoạch phát triển bộ tài liệu

## Mục tiêu phiên bản

### v0.1 — Nền tảng

- Khung repo, lộ trình, template bài học, quy ước version/source.
- Bài mẫu request lifecycle và Eloquent retrieval/write APIs.
- Glossary và nguồn tham khảo chính thức.

### v0.2 — Luồng cốt lõi

- Container/provider, routing/middleware, exception/response.
- Diagrams và source trace trên Laravel 12/13.
- Trạng thái nội dung: đã bổ sung bài phân tích và lab hướng dẫn tại `topics/03-container-providers`, `topics/04-routing-middleware` và `examples/`; runtime chưa xác minh trong môi trường ứng dụng Laravel.

### v0.3 — Tính đúng đắn dữ liệu

- Query builder, Eloquent persistence, relationships, transactions, locks, deadlocks, retries.
- API catalog mở rộng cho collections, validation, HTTP, queues.
- Trạng thái nội dung: đã bổ sung chuyên đề Database/Eloquent, API selection/catalog và lab MySQL transaction/concurrency tại `topics/05-database-eloquent`, `api-catalog` và `examples/database-concurrency`.
- Còn lại trước khi xem là verified: chạy lab trên Laravel 12/13 và MySQL được hỗ trợ; xác minh lock/retry/deadlock trên engine thật; bổ sung version matrix/runtime evidence.

### v0.4 — Hệ thống production

- Auth, events, queues, cache, filesystem, mail, scheduler, logging.
- Observability, deployment, performance và security.
- Trạng thái nội dung: đã bổ sung hai chuyên đề production, API catalog Laravel 13 và example queue idempotent/after-commit tại `topics/06-application-systems`, `topics/08-operations-performance`, `api-catalog/QUICK_REFERENCE.md` và `examples/production-systems`.
- Còn lại trước khi xem là verified: chạy lab trên Laravel 13.44.1+ và worker/database/cache driver thật; xác minh middleware/queue attributes theo `composer.lock`; cần bổ sung quan sát metrics/runtime evidence.

### v0.5 — PHP foundation và patterns

- Mở rộng PHP nền để đọc source; phân tích Facade, Strategy/driver, Manager, Adapter, Pipeline, Observer và trade-offs kiến trúc.
- Thêm lab Strategy + container tags + Pipeline.
- Trạng thái nội dung: đã bổ sung tại `topics/01-php-foundation`, `topics/07-patterns-architecture` và `examples/architecture-patterns`; runtime/tests chưa được chạy.

### v0.6 — Request lifecycle trace

- Hoàn thiện bài lifecycle từ front controller đến `send`/`terminate`; phân biệt HTTP và console, middleware short-circuit, exception và long-lived worker.
- Thêm lab instrumentation an toàn với expected observations cho route thường, short-circuit, not-found và exception.
- Trạng thái nội dung: đã cập nhật `topics/02-request-lifecycle`, `examples/request-lifecycle`, README và learning path; chưa chạy runtime.

### v0.7 — Kiểm thử và workflow tin cậy

- Bổ sung chuyên đề nâng cao về ranh giới unit/feature/integration/contract, test quyền/tenant, database concurrency, fakes và idempotency.
- Bổ sung chuyên đề outbox/inbox, at-least-once, publisher lease, provider idempotency, ordering, retry/dead-letter và saga compensation.
- Bổ sung chuyên đề API boundary: Form Request, policy, allowlist resource serialization, JSON:API, versioning, rate limiting, signed URL và upload/download security.
- Trạng thái nội dung: đã thêm `topics/09-testing-strategy`, `topics/10-reliable-workflows`, `topics/11-api-boundaries`; examples là hướng dẫn/mã minh họa, chưa được chạy trên Laravel/database/broker thật.

### v0.8 — API catalog chuyên sâu

- Tách catalog thành các nhóm tra cứu về Eloquent query/write, relationships/model state, casts/scopes/query hooks, Collection/streaming, validation/request, HTTP client/response, authorization/routing, authentication/session/crypto, Socialite/OAuth, Octane/Horizon, queue/cache, events/notifications/mail, pagination, Artisan/testing/concurrency, Context/Process/Scheduling, Broadcasting/realtime, Configuration/Logging/diagnostics, Localization/String APIs, Views/Blade/components, Exception reporting/rendering, Schema/Migrations, Image manipulation, Laravel AI SDK, Precognition/Pennant/Scout/Sanctum, API ít được chú ý của Laravel 13 và Resource/Filesystem/DB observability.
- Tổ chức `api-catalog` thành 8 thư mục chủ đề, giữ `README.md` làm landing/index và `QUICK_REFERENCE.md` làm trang tra nhanh; các topic/package chưa có bài riêng được ghi thành backlog trong index.
- Bổ sung API theo input/output/side effect/exception/driver limitation, cùng snippets và so sánh semantics; rà tài liệu Laravel 13.x. Đợt rà soát tiếp bổ sung middleware stack/group/priority, exclusions và terminable middleware vào bài authorization/routing.
- Trạng thái nội dung: hoàn thiện 68 bài chuyên sâu và quick reference trong `api-catalog`, gồm Eloquent/database, HTTP/security/auth/state, queue/events/orchestration, runtime, first-party packages, core helpers, storage/communication, Redis/rate limiting, frontend/extensibility, local tooling, search/indexing, external resilience, API representations, first-party auth/frontend, advanced database, config/secrets, performance/capacity, retention/pruning, upgrade compatibility, threat modeling, bootstrap/starter kits và testing/developer tools. Đối chiếu lại changelog Laravel 13 đến v13.44.1 ngày 29-11-2026; snippet chưa được chạy trên runtime của project.
- Đợt cập nhật docs hiện tại đồng bộ các thay đổi gần đây về route metadata, PostgreSQL transaction pooler, nullable JSON casts, Collection `chunkBy`, Mercure trong Echo và assertion mail/notification gửi đúng một lần; các chi tiết đã được đưa vào bài tra cứu theo domain.
- Các đợt review toàn repo thiết lập ranh giới topics/API catalog, refactor phần trùng chức năng, thêm security baseline cuối 2026, dọn thuật ngữ/nguồn lặp và làm ví dụ PHP có imports/inputs/assumptions rõ hơn.

### v0.9 — Multi-tenant isolation

- Thêm chuyên đề tenant identity/membership, tenancy model trade-offs, query/schema isolation, scoped lifecycle, worker context, cache/storage/search/broadcast partition, PostgreSQL RLS và provisioning/offboarding.
- Thêm lab shared-schema workspace/project/task với composite FK, middleware membership, scoped lookup/policy và cross-tenant feature-test matrix.
- Trạng thái: nội dung hướng dẫn và snippets đã thêm; chưa chạy migration/tests trên MySQL/PostgreSQL, Laravel runtime hoặc queue worker thật.

### v0.10 — Transactional outbox relay lab

- Bổ sung bài thực hành publisher claim/lease, event identity, publish retry, stale-claim compare-and-set và inbox idempotency; nối với topic Reliable Workflows.
- Trạng thái: quy trình và snippets đã viết; chưa chạy hai publisher process, diễn tập crash, xác minh SQL lock/plan hay tích hợp broker trên engine thật.

### v0.11 — Labs nâng cao về API, query và cache

- Bổ sung HTTP idempotency theo actor/operation/payload hash; Eloquent N+1/query-plan/index profiling; Redis cache stampede với atomic lock và `Cache::flexible()`.
- Tạo landing page `examples/README.md` phân loại dependency, mức độ và trình tự học; nối các bài vào topics, roadmap và root README.
- Trạng thái: hướng dẫn/snippets/expected observations đã thêm; chưa chạy HTTP race trên hai process, EXPLAIN trên engine thật hoặc Redis nhiều worker.

### v0.12 — Labs security, storage và schema rollout

- Bổ sung webhook signature/timestamp/inbox/outbox, upload quarantine/scan/private download authorization và expand-backfill-contract khi web/worker nhiều release cùng chạy.
- Cập nhật examples library, security/data/deploy learning path và content-boundary map.
- Trạng thái: quy trình và snippets hướng dẫn đã thêm; chưa kết nối provider/antivirus, chạy storage thật hoặc diễn tập rolling deploy/DDL lock trên DB mục tiêu.

### v1.0 — Bài tổng hợp và phiên bản đã kiểm chứng

- Capstone hoàn chỉnh, tests/instructions chạy được, version matrix.
- Capstone nối route/authz → validation → container/use case → Eloquent transaction/lock/constraint → event/outbox/queue → response và observability.
- Có test not-found/authorization/validation/rollback/idempotency và chạy cạnh tranh trên MySQL; hướng dẫn deployment, retry/recovery và giới hạn driver.
- Rà soát link, thuật ngữ, diagrams, source references.

## Quy tắc chất lượng

- Mỗi API entry ghi: tên, loại object, version đã xác minh, input/output, exception/side effect, ví dụ, giới hạn, đối chiếu API gần nghĩa, link docs/source.
- Mỗi bài chuyên đề có diagram, source map, runnable snippet hoặc chỉ dẫn tạo môi trường, lỗi thường gặp và câu hỏi ôn tập.
- Không tạo method giả hoặc gộp method khác lớp thành một API. Phân biệt Eloquent Model, Eloquent Builder, Query Builder, Collection và Relation.
- Mọi ví dụ ghi rõ phần lược bỏ như authorization, validation hoặc schema.
- Giữ một nguồn chuẩn cho mỗi nội dung: topics giải thích cơ chế/invariant/failure flow; API catalog giải thích method/semantics/version; examples ghi quy trình thực hành/evidence. Khu vực còn lại tóm tắt hệ quả và dẫn link theo [ranh giới nội dung](../docs/CONTENT_BOUNDARIES.md).
- Khi cập nhật tính năng Laravel mới, chỉ sửa topic nếu nó làm đổi quyết định/flow; chi tiết API cập nhật tại catalog để tránh đồng bộ cùng một đoạn ở nhiều nơi.

## Công việc ưu tiên còn lại

1. Xác minh các flow/API v0.2–v0.3 trên Laravel 12 và 13, cập nhật version matrix và runtime evidence.
2. Chạy lab transaction/concurrency với MySQL/Sail và ghi kết quả race condition/deadlock; hoàn thiện exception mapping trong route demo.
3. Theo dõi API Laravel 13.x mới theo minor release; chỉ thêm bài khi có API đáng tra cứu, kèm version/input-output/side-effect/limits và cập nhật các README nhóm liên quan.
4. Dựng ứng dụng kiểm chứng tách biệt, pin Laravel/PHP/driver trong `composer.lock`, rồi xác minh các ví dụ subsystem và bổ sung runbook observability/deploy.
5. Hoàn thiện glossary Anh–Việt, hướng dẫn debug bằng IDE và capstone xuyên suốt trước v1.0; ghi rõ patch Laravel/runtime đã dùng.
6. Bổ sung source traces có tag pin và kiểm chứng lab lifecycle trên PHP-FPM cùng một runtime worker dài hạn trước khi đánh dấu verified.
7. Chạy lab outbox/inbox trên database + queue broker mục tiêu; thêm test hai process và diễn tập crash/retry trước khi tuyên bố delivery guarantee.
