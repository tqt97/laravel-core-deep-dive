# Lịch sử thay đổi

## [Unreleased] - 2026-11-30

- Tái cấu trúc thư viện thực hành: bỏ `examples/labs/`, đưa 14 scenario lên trực tiếp dưới `examples/` và sửa toàn bộ liên kết nội bộ.
- Thêm `docs/CONTENT_ARCHITECTURE.md`, chuẩn hóa glossary Topic/API catalog/Example scenario/Seam và bổ sung bản đồ học theo năng lực.
- Mở rộng curriculum lên 26 topics với auth, queues/realtime, filesystem/communication, console/observability, HTTP state, Redis/rate limiting, extensibility, release engineering, tooling, search, external resilience, API contracts, first-party adapters và advanced database access.
- Mở rộng API catalog lên 60 bài, thêm HTTP state/responses, Redis/rate limiting, frontend/extensibility, CLI Prompts, local tooling, search, external resilience, API representations, first-party auth/frontend và advanced database; kiểm tra 0 liên kết Markdown nội bộ bị thiếu.
- Thêm coverage matrix và 10 scenario mới: HTTP state contract, Redis/rate limiting, package Testbench, rolling deploy, search consistency, browser contracts, external service resilience, API representation, first-party auth/frontend và multiple connections.

## [0.75.0] - 2026-11-29

- Review toàn repo tài liệu và ví dụ PHP; sửa backlog DEVELOPMENT_PLAN để bỏ việc mở rộng catalog đã hoàn tất và xác định rõ cần ứng dụng Laravel kiểm chứng riêng.
- Kiểm tra cấu trúc file và liên kết nội bộ; chưa chạy Laravel runtime hoặc tests.

## [0.74.0] - 2026-11-29

- Làm mới README tổng theo cấu trúc hiện tại: 12 topics, 38 bài API/8 nhóm và 14 labs; thay các mốc lịch sử bằng hướng dẫn điều hướng theo nhu cầu.
- Rà soát toàn bộ `docs/`: đồng bộ content boundary và API group indexes, mở rộng glossary theo webhook/upload/cache/schema rollout, làm rõ kiểm chứng source/runtime và cập nhật nguồn/version baseline Laravel 13.44.1.
- Đối chiếu trạng thái release Laravel 13 qua release notes và GitHub releases; kiểm tra Markdown/link tĩnh, không chạy ứng dụng hoặc test.

## [0.73.0] - 2026-11-29

- Bổ sung README điều hướng cho 8 nhóm `api-catalog/01` đến `08`, mô tả bài viết, mục tiêu tra cứu, caveat và lộ trình liên quan.
- Nối các trang nhóm vào README tổng API Catalog; kiểm tra liên kết nội bộ và code fence Markdown tĩnh.

## [0.72.0] - 2026-11-29

- Bổ sung ba lab nâng cao: webhook HMAC/replay/inbox-outbox, upload quarantine/scan/authorized download, expand-backfill-contract giữa release app/worker.
- Mở rộng lab library, roadmap, README, content-boundary và development plan. Kiểm tra Markdown/link tĩnh; chưa chạy provider, scanner, storage, DDL hoặc rolling deployment trên môi trường thật.

## [0.71.0] - 2026-11-29

- Bổ sung ba lab nâng cao: HTTP idempotency theo actor/operation + request hash, Eloquent N+1/query plan/index profiling và Redis cache stampede/atomic lock/stale-while-revalidate.
- Tạo thư viện labs làm landing page theo mục tiêu/dependency/trình tự; nối topics, README, roadmap và development plan. Kiểm tra link/fence Markdown tĩnh; chưa chạy runtime, concurrency, EXPLAIN hoặc Redis.

## [0.70.0] - 2026-11-29

- Thêm lab transactional outbox relay: business intent cùng transaction, batch claim/lease, ownership token, retry/backoff, crash window, inbox dedupe và ma trận diễn tập nhiều process.
- Nối lab với Reliable Workflows, README, learning path, API catalog và development plan. Kiểm tra Markdown/link tĩnh; chưa chạy Laravel, migration, queue broker hoặc crash test trên MySQL/PostgreSQL.

## [0.69.0] - 2026-11-29

- Bổ sung topic 12 về multi-tenancy/data isolation: tenancy model trade-offs, tenant identity/membership, scoped lifecycle, composite FK, side-channel, PostgreSQL RLS, provisioning/migration/offboarding và test matrix.
- Thêm lab workspace/project/task với membership middleware, tenant-scoped lookup/policy, forged tenant ID tests và worker context; nối README, roadmap, glossary và content-boundary map. Snippets chưa chạy với Laravel/MySQL/PostgreSQL thật.

## [0.68.0] - 2026-11-29

- Rà soát tiếp ví dụ PHP độc lập, bổ sung imports, tham số rõ ràng, kiểu dữ liệu và cảnh báo mass assignment/ModelNotFound; PHP lint không chạy được vì môi trường thiếu PHP CLI.
- Kiểm tra lại version/latest release và changelog Framework chính thức; đồng bộ nguồn tham khảo, security baseline và chỉ mục. Static audit toàn bộ Markdown/link/anchor/fence được chạy; không chạy runtime/tests.

## [0.67.0] - 2026-11-29

- Tiếp tục review full repo: thêm security baseline Laravel 13.44.1 với patched-version thresholds và link gốc cho crafted JSON DoS, numeric validation, mass-assignment và wildcard validation advisories; làm rõ baseline không thay dependency audit.
- Dọn glossary/reference bị lặp, sửa nhãn API Selection theo vai trò mới và đồng bộ source index. Kiểm tra link/anchor/code fence tĩnh; không chạy runtime/tests.

## [0.66.0] - 2026-11-29

- Rà soát ranh giới `topics/` và `api-catalog/` trên toàn repo; tạo quy ước nguồn chuẩn theo loại nội dung và bản đồ điều hướng tại `docs/CONTENT_BOUNDARIES.md`.
- Refactor phần giao nhau ở Database/Eloquent, Application Systems, Routing, API Boundaries, Operations và Testing: topics tập trung cơ chế/invariant/failure model; chi tiết method, attributes, config và version/driver caveat dẫn tới bài catalog tương ứng.
- Cập nhật README, lesson template, roadmap và landing page để người đọc biết nên học topic hay tra API; kiểm tra Markdown/link tĩnh, không chạy runtime/tests.

## [0.65.0] - 2026-11-29

- Đối chiếu tiếp Laravel Framework changelog tháng 8/2026; bổ sung queued listener debounce (`#[DebounceFor]`, `maxWait`), pause/resume queue toàn hệ thống và giới hạn retry lệnh Redis an toàn.
- Bổ sung Laravel Cloud facade/runtime capability detection vào bài configuration; đồng bộ mô tả catalog. Kiểm tra Markdown/link tĩnh, chưa chạy runtime hoặc tích hợp Redis/Cloud.

## [0.64.0] - 2026-11-29

- Đồng bộ full docs/catalog với Framework changelog Laravel 13 tới v13.44.1: thêm Route metadata, PostgreSQL transaction pooler/direct connection, nullable JSON casts và Collection/LazyCollection `chunkBy()` vào các bài API tra cứu.
- Mở rộng Broadcasting với Mercure Echo connector/config, Events/Mail với assertion gửi đúng một lần; cập nhật quick reference, landing page, version matrix, references và development plan (38 bài). Kiểm tra 67 file Markdown, links nội bộ và fences; chưa chạy runtime/tests.

## [0.63.0] - 2026-11-29

- Bổ sung phân tích `upsert()` so với `updateOrCreate()`, yêu cầu unique index theo driver, Eloquent lifecycle bypass và cảnh báo DDL implicit commit trong transaction.
- Mở rộng phần authentication thành lựa chọn session/Sanctum/Passport; phân biệt SPA cookie với PAT bearer, abilities với policy và OAuth2 với token đơn giản. Đối chiếu docs Laravel 13; kiểm tra liên kết/fences tĩnh, chưa chạy runtime/tests.

## [0.62.0] - 2026-11-29

- Rà sâu lần nữa toàn bộ 11 learning topics: bổ sung PHP strict boundary/types; long-lived request/worker state; contextual binding và lifetime mismatch; modular monolith/CQRS; rollout tương thích giữa schema, queue payload, cache và config.
- Mở rộng test determinism/evidence levels; thêm fencing token cho outbox lease, gap handling theo delta/snapshot và retry budget/DLQ; thêm cursor pagination/conditional request cho API, Eloquent `withWhereHas()`/`chaperone()`, conditional SQL write và quan hệ timeout queue/provider. Chưa chạy runtime/tests.

## [0.61.0] - 2026-11-29

- Rà soát toàn bộ learning topics theo Laravel 13 changelog và docs chính thức; bổ sung Route metadata (route cache/group merge và giới hạn authorization), PostgreSQL transaction pooler với direct connection, cast JSON nullable và khác biệt JSON `null`/SQL `NULL`.
- Bổ sung hướng dẫn read-through filesystem cho chuyển đổi storage ít downtime, promotion/race/memory trade-offs và connector Mercure trong Echo; thêm lưu ý SSE authorization, reconnect và tính không bền của broadcast. Cập nhật tham khảo liên quan; chưa chạy runtime/tests.

## [0.60.0] - 2026-11-29

- Rà soát toàn bộ 11 learning topics theo Laravel Framework changelog/release v13.44.1; cập nhật read-after-write trên replica, MySQL in-place index DDL, QUERY/Markdown responses, queue crash accounting, runtime AI provider, file copy giữa disks, worker memory, dev command selection, Horizon autoscaling, queue fake properties và numeric input bounds.
- Sửa đoạn tiếng Anh còn sót trong bài routing, cập nhật README root từ 28 lên 38 API catalog articles; thêm `Collection::chunkBy()` và liên kết cross-topic. Kiểm tra Markdown/link tĩnh, chưa chạy runtime/tests.

## [0.59.0] - 2026-11-29

- Bổ sung MongoDB Laravel Integration chuyên sâu: Eloquent/ObjectId, embedded vs referenced relations, aggregation/index/vector search, multi-document transaction topology, migrations và feature compatibility/testing limits.
- Bổ sung Laravel Boost: phân biệt guidelines/skills/MCP/project rules, version-aware docs, quyền MCP có thể đọc DB/log hoặc chạy code, và workflow cập nhật an toàn.
- Bổ sung Package Development: provider lifecycle, package discovery, config/routes/views/migrations publishing, route/config cache, Testbench và release compatibility. Đồng bộ catalog lên 38 bài; đối chiếu Laravel 13/MongoDB docs và kiểm tra liên kết/fences tĩnh.

## [0.58.0] - 2026-11-29

- Rà soát catalog theo Framework changelog Laravel 13 đến v13.44.1; xác nhận Rule builders, fake assertions theo properties, queue worker `--memory` theo tỷ lệ, `response()->markdown()` và tránh stale replica reads đã được đề cập trong các bài hiện hành.
- Bổ sung bài Reverb về origin/channel security, proxy/TLS, host-port mapping, file descriptor/event-loop capacity, Redis Pub/Sub scaling, reconnect/delivery contract và Pulse monitoring; cập nhật README/quick reference, kiểm tra liên kết/fences tĩnh.

## [0.57.0] - 2026-11-29

- Rà soát toàn bộ API catalog: mở rộng từ 32 lên 34 bài với Cashier (Stripe/Paddle, entitlement, webhook reconciliation, proration/SCA) và Pulse/Telescope (ingest, sampling, retention, authorization, filtering/redaction).
- Sửa hướng dẫn webhook Cashier để dùng đúng biến môi trường riêng của từng package; đồng bộ README/quick reference, rà soát phạm vi chủ đề còn thiếu và kiểm tra Markdown/liên kết tĩnh.

## [0.56.0] - 2026-11-29

- Rà soát toàn bộ 32 bài API catalog và bổ sung cảnh báo numeric validation resource exhaustion (patched Laravel 13.44.1/12.74.0), Scout semantic/hybrid cho Typesense và PostgreSQL, Eloquent `AsVector`, cùng `copyToDisk()`/`moveToDisk()`.
- Sửa checklist AI SDK bị lặp; cập nhật README/quick reference; đối chiếu framework changelog, Scout, Eloquent casting, Filesystem và GHSA; kiểm tra Markdown/liên kết tĩnh, không chạy runtime/provider/DB integrations.

## [0.55.0] - 2026-11-29

- Hoàn tất 10 lượt rà soát `08-core-runtime-apis`: bổ sung semantics Laravel 13 cho `Container::call` nullable defaults, thuộc tính `Bind`/`BindWhen` theo environment và contextual injection; mở rộng helper `defer`, `Pipeline::withinTransaction`, `Benchmark` và `Uri` cùng ranh giới durability/transaction/SSRF.
- Làm rõ Lottery test controls; đồng bộ README/quick reference; đối chiếu Laravel 13 Container, Providers, Helpers và Upgrade Guide; kiểm tra Markdown/liên kết tĩnh, không chạy runtime hoặc benchmark.

## [0.54.0] - 2026-11-29

- Hoàn tất 10 lượt rà soát chuyên sâu `07-laravel-13-additions`: bổ sung JSON:API Resources/discovery, `Cache::touch`, strict typed Request accessors và semantics model lookup; làm rõ QUERY/CSRF, Markdown negotiation/cache variation, include depth, scheduler locks và giới hạn Vitess OLAP.
- Đồng bộ README/quick reference; đối chiếu Laravel 13 Requests, Routing, CSRF, Responses, JSON:API Resources, Cache, Database và Scheduling; kiểm tra Markdown/liên kết tĩnh, không chạy runtime/provider integration.

## [0.53.0] - 2026-11-29

- Hoàn tất 10 lượt rà soát tiếp theo cho `06-first-party-packages`: làm sâu Precognition middleware/validation, Pennant eager loading/purge, Sanctum SPA cookie-CSRF, Scout index queue/soft delete/unique jobs, Socialite callback/account unlink và AI SDK provider/MCP/file tools; thêm bài Laravel MCP chuyên sâu riêng cho server/client, auth và authorization.
- Đồng bộ README/quick reference; đối chiếu Laravel 13 Precognition, Pennant, Sanctum, Scout, Socialite, AI SDK và MCP; kiểm tra Markdown/link tĩnh, không chạy provider/auth/search/MCP integration.

## [0.52.0] - 2026-11-29

- Rà soát chuyên sâu API catalog nhóm 05–06: bổ sung vận hành scheduler sub-minute/deploy interrupt, Process idle timeout, Horizon autoscaling và snapshot metrics; sửa nhãn query telemetry để phản ánh đúng duration của query cuối.
- Mở rộng AI SDK với provider-native tools, conversation failure/retry semantics và model selection ổn định; cập nhật Scout Meilisearch native embedder cùng README/quick reference. Đối chiếu Laravel 13 docs; kiểm tra Markdown tĩnh, không chạy runtime/provider/queue integration.

## [0.51.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `04-content-presentation`: thêm custom/conditional image pipeline, localized number parsing, allowlisted locale và Markdown XSS options; mở rộng Blade fragments, `@aware` caveat và rủi ro RCE của `Blade::render()`.
- Đồng bộ README/quick reference; đối chiếu tài liệu Laravel 13 Images, Localization, Strings, Helpers, Blade và Views; kiểm tra Markdown/link tĩnh, không chạy image/browser integration.

## [0.50.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `03-queues-events`: bổ sung job model rehydration/relationship constraints/missing-model policy, SQS overflow/FIFO grouping, worker deploy/shutdown/failed-job retention, queued listener retry/event cache, notification veto/telemetry/missing-model policy, `toOthers` socket ID, broadcast queue attributes và `ShouldRescue`.
- Sửa chi tiết API broadcast queue theo `#[Connection]`/`#[Queue]`/`broadcastQueue()`; ghi rõ auth endpoint đổi path khi dùng prefix Sanctum. Đồng bộ README/quick reference; đối chiếu Laravel 13 docs và kiểm tra Markdown/link tĩnh, không chạy integration.
- Bổ sung thay đổi Laravel 13 ở queue event properties (`QueueBusy::$connectionName`, `JobAttempted::$exception`) và contract inspection methods cho custom driver.

## [0.49.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `03-queues-events`: bổ sung worker timeout/visibility, backlog alert/batch pruning, `WithoutOverlapping::shared/dontRelease`, queue/channel notification routing và Sanctum SPA private/presence broadcast authorization.
- Đồng bộ README/quick reference; đối chiếu tài liệu Laravel 13 Queues, Notifications, Broadcasting, Events và Sanctum; kiểm tra Markdown/link tĩnh, không chạy worker/queue/broadcast integration.

## [0.48.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `02-http-security`; nâng sâu webhook: Stripe SDK signature verification trên raw body, inbox unique/idempotency, ACK chỉ sau durable write, duplicate/out-of-order, retry/replay, giới hạn payload/PII và recovery gap giữa DB commit với queue dispatch.
- Đồng bộ README/quick reference; đối chiếu Laravel Cashier và Stripe webhook docs; kiểm tra Markdown/link tĩnh, không chạy Stripe/browser integration.

## [0.47.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `02-http-security`: bổ sung Fortify TOTP/2FA và passkeys/WebAuthn lifecycle, relying-party/origin/secret configuration; mở rộng `cache.headers`/ETag với ranh giới shared cache; làm rõ `response()->file()` và yêu cầu filename ASCII của download.
- Đồng bộ quick reference/changelog; đối chiếu Laravel 13 Starter Kits, HTTP Responses, Fortify và passkey API; kiểm tra Markdown/link tĩnh, không chạy auth/cache/browser integration.

## [0.46.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `02-http-security`; bổ sung hướng dẫn security response headers và CSP: Report-Only rollout, nonce Vite, cache per-response, HSTS/proxy/subdomain, MIME/referrer/cache policy và kiểm tra edge headers.
- Đồng bộ README/quick reference; đối chiếu Laravel Vite, OWASP CSP/HTTP Headers và MDN; kiểm tra Markdown/link tĩnh, không chạy browser/proxy integration.

## [0.45.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `02-http-security`; bổ sung bài riêng về API authentication và token: Sanctum PAT hash/abilities/expiry/revoke, Passport OAuth2 grants/scopes/refresh lifecycle, JWT claims validation/key rotation/revocation và lựa chọn theo loại client.
- Đồng bộ README/quick reference và nguồn Laravel 13 Authentication, Sanctum, Passport, Authorization cùng RFC 7519/8725; kiểm tra Markdown tĩnh, không chạy runtime/package integration.

## [0.44.0] - 2026-11-29
- Hoàn tất 10 lượt rà soát tiếp theo cho `02-http-security`: thêm bài chuyên sâu CSRF/CORS và ranh giới trình duyệt, bao gồm `PreventRequestForgery` Laravel 13, Sanctum SPA cookie flow, preflight/credentialed CORS và webhook CSRF exception có xác minh chữ ký.
- Đồng bộ mục lục API catalog; đối chiếu tài liệu Laravel 13 CSRF, Sanctum, Middleware và Configuration; kiểm tra Markdown/link tĩnh, không chạy runtime/browser integration.

## [0.43.0] - 2026-11-29
- Hoàn thành 10 lượt rà soát mới cho `02-http-security`: bổ sung input bag boundary, signed URL không ký body, `scopeBindings`, trusted host cho password reset, `Exceptions::dontFlash`, email verification expiry khi custom URL, upload quarantine, trusted proxy cho IP limiter và cleanup `auth:clear-resets`.
- Đồng bộ README/quick reference và nguồn Laravel 13 Requests, URLs, Routing, Passwords, Verification, Errors; kiểm tra Markdown link/fence tĩnh, không chạy runtime.

## [0.42.0] - 2026-11-29
- Hoàn thành 10 lượt rà soát `api-catalog/02-http-security`: bổ sung Form Request canonicalization, phân biệt `exclude*`/`prohibited*`, login throttling, route restore có `withTrashed` + policy, recent password confirmation, fluent file rules/SVG, signed URL ignored-query risk, SSRF qua redirect chain và giới hạn partial streaming.
- Đồng bộ README/quick reference và nguồn Laravel 13 Validation, Authentication, Routing, HTTP Client; kiểm tra Markdown link/fence tĩnh, không chạy runtime.

## [0.41.0] - 2026-11-29
- Hoàn tất 5 lượt rà soát mới cho `01-eloquent-database`: thêm soft-delete `restoreOrCreate`/`createOrRestore`, eager-load override `withOnly`/`without`, Connection `scalar`/`selectResultSets`, cảnh báo MySQL/MariaDB bỏ qua `upsert.uniqueBy`, và `LazyCollection::tapEach`.
- Đồng bộ README/quick reference; đối chiếu Laravel 13 Eloquent, Relationships, Collections, Query Builder, Upgrade Guide và API; kiểm tra Markdown tĩnh, không chạy runtime/database.

## [0.40.0] - 2026-11-29
- Thực hiện 5 lượt rà soát bổ sung cho toàn bộ `01-eloquent-database`: làm rõ `LazyCollection::remember()` và memory, nhóm `orWhere` trên relation để không thoát parent constraint, thêm `Schema::withoutForeignKeyConstraints()` cho import có kiểm soát, và bổ sung `db:monitor`/`DatabaseBusy` cho connection pressure.
- Đồng bộ README/quick reference; đối chiếu Laravel 13 Collections, Relationships, Migrations, Database và API; kiểm tra Markdown link/fence tĩnh, không chạy runtime/database.

## [0.39.0] - 2026-11-29
- Nâng cấp bài pagination: thêm cap `per_page`, authorization/tenant scope và allowlist sort/filter; giải thích sai lệch có thể có giữa count và page query khi có ghi đồng thời, cùng yêu cầu chọn isolation có chủ đích nếu cần snapshot nhất quán.
- Đồng bộ README và quick reference; đối chiếu Pagination và API Resources Laravel 13; kiểm tra Markdown tĩnh, không chạy runtime/database.

## [0.38.0] - 2026-11-29
- Rà lại toàn bộ `01-eloquent-database`: bổ sung closure values cho `firstOrNew`/`firstOrCreate`/`updateOrCreate`, `whereNullSafeEquals`, `whereValueNotBetween`, `Schema::hasIndex/hasForeignKey` và semantics replay của LazyCollection.
- Sửa ghi chú `change()` để không gợi ý cài Doctrine DBAL theo mặc định trên Laravel hiện hành; giữ cảnh báo DDL/engine/lock. Bổ sung giới hạn generator một lần và filter null-safe.
- Đồng bộ README/quick reference; đối chiếu Laravel 13 Eloquent, Query Builder, Pagination, Schema API; kiểm tra Markdown link/fence tĩnh, không chạy runtime/database.

## [0.37.0] - 2026-11-29
- Rà semantics concurrency Eloquent: đính chính `firstOrCreate()` Laravel 13 bắt unique violation rồi query lại trên write connection; nêu rõ unique index phải khớp và ngoại lệ khi conflict khác khóa hoặc scope che row.
- Làm rõ `DB::transaction(attempts:)` là tổng số lần chạy gồm lần đầu; bổ sung trường hợp `saveOrIgnore()` trả false không đủ để suy ra duplicate vì event có thể hủy save.
- Mở rộng helpers `Arr` với lọc theo value, `pull`, phân biệt list/map, bỏ null và bẫy mutate array; làm rõ khác biệt filter theo key/value.
- Đồng bộ quick reference/README; kiểm tra Markdown link/fence tĩnh, không chạy database runtime.

## [0.36.0] - 2026-11-29
- Rà API Eloquent/DB theo Laravel 13: thêm `saveOrIgnore()` và phân biệt với `upsert`, `save/update/deleteOrFail`; bổ sung callback `DB::afterCommit()`/`afterRollBack()` cùng lưu ý callback lỗi sau commit.
- Nâng sâu dirty tracking với `getPrevious()`/`discardChanges()`, `push()` graph save và cảnh báo rollback không hoàn nguyên object PHP; nhấn mạnh unique index, model connection alignment và ranh giới transactional outbox.
- Đồng bộ README/quick reference/source links; kiểm tra link nội bộ và code fence Markdown tĩnh, không chạy runtime/database.

## [0.35.0] - 2026-11-29
- Rà sâu Eloquent transaction và bổ sung semantics `saveOrFail()`/`updateOrFail()` so với transaction cho toàn use case; ghi rõ nested scope, retry deadlock, after-commit, side effect và giới hạn nhiều connection.
- Thêm ví dụ Builder shorthand `when()`/`unless()`/`whereKey()`, kèm bẫy truthiness với `0`/`'0'` và lưu ý authorization/tenant scope.
- Đồng bộ README, quick reference và nguồn Eloquent/Database/Queue; kiểm tra Markdown link/fence tĩnh, không chạy database runtime.

## [0.34.0] - 2026-11-29
- Mở rộng rà Query Builder sang vector search: thêm `whereVectorSimilarTo`, distance selection/filter/order, threshold và thứ tự mặc định theo cosine similarity.
- Ghi rõ PostgreSQL/pgvector và MariaDB 11.7+, dimensions/index, implicit embedding provider cost, tenant/authorization filtering và similarity không phải quyền truy cập.
- Chỉnh tên viết tắt trong changelog trước thành `whereIntegerNotInRaw`; đồng bộ README/quick reference và kiểm tra link/fence tĩnh.

## [0.33.0] - 2026-11-29
- Rà Query Builder sâu hơn và bổ sung các predicate ít được nhắc: JSON key presence/array length, `whereValueBetween`, `whereBetweenColumns`, `whereIntegerInRaw`/`whereIntegerNotInRaw`.
- Ghi rõ phân biệt hướng so sánh/dải inclusive, JSON path semantics theo driver, yêu cầu integer đã validate và giới hạn của SQL `IN` list rất lớn.
- Đồng bộ quick reference; kiểm tra link/fence Markdown tĩnh, không thực thi truy vấn.

## [0.32.0] - 2026-11-29
- Đối chiếu nhóm predicate Query Builder với Laravel 13 và thấy `whereLike`/`whereNotLike` chưa được phân biệt với full-text search.
- Bổ sung case sensitivity/collation, SQL Server limitation và chi phí pattern `%term%`; cập nhật quick reference và link chính thức.
- Kiểm tra link/fence Markdown tĩnh; không thực thi query trên database.

## [0.31.0] - 2026-11-29
- Rà Query Builder theo tài liệu Laravel 13 và phát hiện nhóm `whereAny/whereAll/whereNone` chưa được giải thích trong phần query nâng cao.
- Bổ sung semantics OR/AND/NOT, grouping với tenant predicate, allowlist cho column identifiers và bẫy NULL/LIKE wildcard theo SQL/driver.
- Cập nhật quick reference; kiểm tra Markdown link/fence tĩnh, không chạy query trên database runtime.

## [0.30.0] - 2026-11-29
- Rà lại HTTP Client testing APIs: thấy `Http::fake()` mới có response tĩnh, chưa hướng dẫn mô phỏng chuỗi retry hoặc đọc cặp request/response đã ghi nhận.
- Bổ sung `Http::sequence()`, `whenEmpty()`, `assertSentCount()` và `Http::recorded()`; ghi rõ sequence cạn giúp bắt retry thừa và response 5xx cần bật retry tường minh.
- Đồng bộ quick reference và nguồn Laravel 13; kiểm tra Markdown link/fence tĩnh, không chạy network/runtime.

## [0.29.0] - 2026-11-29
- Đối chiếu lại toàn bộ mục HTTP Client với Laravel 13 docs; thêm URI Templates/query parameters, per-request/global middleware, global options, macros và request lifecycle events.
- Ghi rõ SSRF risk với URI expansion, rủi ro credential/context ở global mutable state, redirect policy và redaction/sampling trong event telemetry.
- Đồng bộ mục lục/quick reference; kiểm tra Markdown links/fences tĩnh, không chạy outbound network/runtime.

## [0.28.0] - 2026-11-29
- Rà bề mặt HTTP Client Laravel 13: catalog đã có request pooling nhưng thiếu `Http::batch()` và callbacks theo vòng đời batch.
- Bổ sung ví dụ `progress/catch/finally`, `concurrency`, kết quả theo key, counters và `defer()`; nêu rõ batch đã chạy không nhận thêm request, và phân biệt với atomic transaction/durable queue workflow.
- Đồng bộ README, quick reference và nguồn docs; kiểm tra link/fence tĩnh, không chạy network/runtime.

## [0.27.0] - 2026-11-29
- Rà lại bề mặt diagnostics/deployment và phát hiện health route Laravel cùng `DiagnosingHealth` chưa có hướng dẫn chuyên biệt.
- Bổ sung ví dụ đăng ký probe DB, phân biệt liveness/readiness, giới hạn timeout/dependency và cảnh báo không dùng `/up` thay queue/SLO monitoring.
- Đồng bộ README, quick reference và nguồn Deployment; kiểm tra liên kết Markdown nội bộ/code fence tĩnh, không chạy runtime.

## [0.26.0] - 2026-11-29
- Rà chéo Helpers/HTTP/Security và phát hiện các API nhỏ nhưng có semantics đáng kể chưa được ghi: scoped Number locale/currency, `Sleep`, `Timebox` và fluent `Uri`.
- Bổ sung scoped formatting tránh mutable process state, fake/assert sleep để kiểm tra retry không chờ thật, giới hạn Timebox với timing side-channel và URI query mutation/open redirect cautions.
- Đối chiếu sâu Helpers docs để đính chính `Arr` typed getters: chúng xác nhận type và ném `InvalidArgumentException`, không coercion; làm rõ `Arr::has` với key-level `Arr::exists` và `Arr::add` thay cả giá trị hiện có là `null`.
- Đồng bộ mô tả mục lục; đối chiếu Laravel 13 Helpers/URL docs và API reference, kiểm tra link/fence tĩnh, không chạy runtime.

## [0.25.0] - 2026-11-29
- Rà lại danh mục API toàn framework, phát hiện Laravel Helpers/Arr mới chỉ được dùng rải rác trong snippets, chưa có bài giải nghĩa semantics và các API biến đổi dữ liệu.
- Thêm bài `data_get/set/fill/forget`, Arr dot-path/allowlist/query helpers, `blank`/`filled`, `rescue`/`retry`, `tap`/`with`/`once`, `Lottery`; sửa ví dụ retry theo đúng delay callback.
- Đào sâu `defer()` trong bài testing/concurrency: chỉ chạy mặc định khi HTTP/command/job thành công, `always`, cancel named callback, `withoutDefer` trong test và Swoole name collision.
- Đồng bộ README/index/quick reference/roadmap; catalog hiện có 28 bài. Đối chiếu Laravel 13 Helpers docs; kiểm tra link/fence tĩnh, chưa chạy runtime.

## [0.24.0] - 2026-11-29
- Rà bề mặt HTTP còn thiếu và nhận thấy cookie APIs chỉ xuất hiện gián tiếp qua session/encryption, chưa có hướng dẫn lifecycle độc lập.
- Bổ sung đọc/ghi/queue/expire cookie, middleware encryption và ngoại lệ, test cookie; phân biệt Secure/HttpOnly/SameSite với CSRF/authorization.
- Thêm ghi chú APP_KEY rotation tác động cookie/session và cập nhật index/source links. Đối chiếu Laravel 13 requests/responses docs; kiểm tra tĩnh, không chạy runtime.

## [0.23.0] - 2026-11-29
- Rà sâu nhóm testing APIs: phát hiện fakes đã có nhưng thiếu hướng dẫn assertion theo trạng thái DB, public HTTP contract và clock/event fake scope.
- Bổ sung `assertDatabaseHas/Missing/Count/Empty`, model/soft-delete/query-count assertions; JSON exact/path/type, session validation và streamed response checks; time travel và scoped/subset event fakes.
- Ghi rõ giới hạn: query-count assertion dễ brittle, framework HTTP test không đi qua proxy/network, và database assertion cần khớp connection/soft-delete semantics.
- Đối chiếu Laravel 13 HTTP/Database Testing/Mocking docs; kiểm tra link/fence tĩnh, không chạy runtime.

## [0.22.0] - 2026-11-29
- Rà nhóm testing APIs và phát hiện catalog mới liệt kê fakes nhưng chưa hướng dẫn assertion theo database invariant, HTTP payload contract và clock control.
- Bổ sung so sánh database assertions (`assertDatabaseHas`, soft-delete, model/count/query-count), JSON path/exact/streamed/session assertions, time travel và phạm vi `Event::fakeFor`/subset fake.
- Thêm lưu ý về fixture trước khi fake, query-count brittle, test HTTP không đi qua proxy/network và test framework assertions không thay kiểm thử driver/integration.
- Cập nhật README index và nguồn Laravel 13; kiểm tra link/fence tĩnh, không chạy runtime.

## [0.21.0] - 2026-11-29
- Đối chiếu lại Eloquent/Query Builder với Laravel 13 docs và phát hiện thiếu các pattern query nâng cao dù catalog đã bao phủ CRUD/relations.
- Bổ sung lateral joins cho top-N-per-parent, JSON/full-text predicates, binding/raw SQL safety và lưu ý khác biệt grammar/index theo engine.
- Bổ sung automatic eager loading cùng trade-off giữa giảm N+1 và query graph/memory khó thấy; ưu tiên explicit eager loading cho endpoint có contract rõ.
- Cập nhật mục lục và nguồn docs; kiểm tra link/fence tĩnh, không chạy runtime.

## [0.20.0] - 2026-11-29
- Rà lại toàn bộ index và bài API theo Laravel 13; phát hiện middleware mới chỉ được mô tả ở mức lifecycle, thiếu catalog API cho cấu hình stack/group/alias/priority.
- Mở rộng bài Authorization/Routing với `withMiddleware`, global middleware insertion, group mutation, alias/parameters, priority-relative ordering, giới hạn của `withoutMiddleware`, terminable middleware instance/lifecycle và resource controller per-action middleware.
- Bổ sung lưu ý priority ảnh hưởng thứ tự binding/authorization và cảnh báo exclusions; thêm link Controller middleware docs, cập nhật index/roadmap. Chưa chạy runtime.

## [0.19.0] - 2026-11-29
- Rà soát catalog theo Laravel 13.x docs/API; xác định thiếu mục độc lập về Service Container và provider lifecycle dù chủ đề đã có trong lộ trình học.
- Thêm bài chuyên sâu container/provider: auto-resolution, bind/singleton/scoped, contextual binding/attributes, tagged strategies, `makeWith`/`call`, resolution hooks và ranh giới `register`/`boot`; ghi rõ lifetime trên Octane/queue và yêu cầu PHP cho `BindWhen`.
- Nâng cấp cache với semantics stale-while-revalidate, memo, stampede/invalidation/prefix trade-offs; bổ sung Filesystem scoped/read-only/read-through disks, promotion và write failure behavior.
- Cập nhật README, quick reference và index; catalog hiện có 27 bài chuyên sâu. Đối chiếu tài liệu Laravel 13 chính thức; kiểm tra link/fence tĩnh, không chạy PHP/runtime tests.

## [0.18.0] - 2026-11-29
- Tổ chức lại `api-catalog` thành 7 thư mục theo chủ đề: data/Eloquent, HTTP/security, queues/events, content/presentation, runtime/operations, first-party packages và Laravel 13 additions.
- Đổi `other-useful-apis.md` thành `QUICK_REFERENCE.md`, viết lại README thành landing page có mục lục theo nhóm, phạm vi, cách học và package backlog.
- Sửa link nội bộ trong catalog và các tài liệu trỏ tới catalog; xác minh 26 bài chuyên sâu, 26 dòng mục lục, 28 file Markdown, link nội bộ toàn repo và code fences. Không chạy test/runtime.

## [0.17.0] - 2026-11-29
- Bổ sung bài Octane/Horizon về long-lived process: state leakage, scoped binding, worker limits, concurrent task boundaries, Redis supervisor balance, timeout/retry alignment và dashboard Gate.
- Bổ sung bài Socialite/OAuth và API ít được chú ý; đồng bộ cross-links từ Authentication, Scheduling/Process, quick reference, references, index, README và roadmap. Catalog hiện có 26 bài chuyên sâu; nêu rõ Cashier/Passport/Reverb/Pulse/Telescope/Fortify/MCP/Boost/Package Development là phạm vi mở rộng kế tiếp. Đối chiếu docs Laravel 13.x, chưa chạy runtime integration.

## [0.16.0] - 2026-11-29
- Bổ sung bài Socialite/OAuth: state verification, provider identity mapping, account linking, scopes, token secrets, stateless flow và phân biệt Socialite/Sanctum/Passport.
- Nâng cấp Request, routing, scheduler, HTTP response, database diagnostics và queue/testing với model resolution có tenant scope, typed input accessors, QUERY/CSRF, Markdown negotiation, `alwaysOnOneServer`, Vitess `olap()`, property assertions và worker memory percentage.
- Đồng bộ authentication cross-links, quick reference, references, README và roadmap; catalog hiện có 25 bài chuyên sâu. Đối chiếu docs Laravel 13.x; snippet chưa chạy trên runtime.

## [0.15.0] - 2026-11-29
- Rà lại các API Laravel 13 ít được nhắc và bổ sung bài riêng về `Route::query`, `response()->markdown()`, `Schedule::alwaysOnOneServer()`, Vitess `olap()` và Form Request `modelOrFail()/models()`.
- Nâng cấp các bài Request/Validation, Routing, HTTP Response, Scheduling, DB observability; thêm notes về strict casts, Carbon/date parsing, tenant-scoped model resolution, QUERY+CSRF và OLAP workload limits.
- Sửa ví dụ Rule builder bị lặp `required`/`requiredWith`, bổ sung package catalog Precognition/Pennant/Scout/Sanctum; đồng bộ index, quick reference, references, README và roadmap. Catalog hiện có 24 bài chuyên sâu.

## [0.14.0] - 2026-11-29
- Rà soát nhóm package API còn thiếu và bổ sung bài Precognition, Pennant, Scout, Sanctum: live validation, feature rollout/sticky scope, token abilities/expiry, search projection/queue/semantic search.
- Bổ sung so sánh SPA cookie với personal token, feature flag với authorization, Precognition với validation thật, search index với source of truth; ghi rõ các package cài độc lập và điểm mù security/consistency.
- Đồng bộ catalog index, quick reference, references, README và roadmap; hiện có 23 bài chuyên sâu. Đối chiếu docs Laravel 13.x; snippets chưa chạy trên runtime.

## [0.13.0] - 2026-11-29
- Bổ sung bài Laravel AI SDK chuyên sâu: agent/structured output, tool approval, conversation ownership, streaming/queue, provider failover, embeddings/vector search và fake.
- Nêu rõ AI SDK là package first-party cần cài riêng; bổ sung ranh giới authorization, tenant, idempotency, privacy, chi phí và giới hạn khi test bằng fake.
- Đồng bộ catalog index, quick reference, README và roadmap; hiện có 22 bài chuyên sâu. Đối chiếu docs Laravel 13.x; snippets chưa chạy trên runtime.

## [0.12.0] - 2026-11-29
- Bổ sung bài Image Manipulation API: request/storage sources, immutable transformation pipeline, crop/resize/encode/store, GD/Imagick, SSRF và giới hạn CPU/RAM.
- Mở rộng bài Authentication với password reset broker, reset status, email verification request, signed link và `verified` middleware; nêu rủi ro account enumeration và token leakage.
- Mở rộng bài Schema/Migrations với factory/seeders, `Sequence`, relation graph, `recycle`, `WithoutModelEvents` và cảnh báo destructive seed/deploy.
- Đồng bộ index, quick reference, references, README và roadmap; catalog hiện có 21 bài chuyên sâu. Đối chiếu docs Laravel 13.x; snippets chưa chạy trên runtime.

## [0.11.0] - 2026-11-29
- Rà lại các API nâng cao/ít gặp và bổ sung hai bài chuyên sâu: Exception reporting/rendering; Schema Builder/Migrations/database introspection.
- Bổ sung cách phân biệt report với render, JSON negotiation, exception context/throttling/duplicate suppression; hướng dẫn schema constraints/indexes, `change()` modifiers, introspection, DDL locks và expand/backfill/contract.
- Nâng cấp Eloquent với `chaperone`, one-of-many (`ofMany`) và query theo relation; bổ sung `PreventStaleDatabaseReads`, `usingWritePdo()` và validation Rule builders Laravel 13.
- Đồng bộ index, quick reference, references, README và roadmap; catalog hiện có 20 bài chuyên sâu. Đối chiếu docs chính thức Laravel 13.x; chưa chạy snippet trên runtime.

## [0.10.0] - 2026-11-29
- Rà lại danh mục chủ đề Laravel còn thiếu và bổ sung bốn bài chuyên sâu: Broadcasting/realtime; Configuration/Logging/diagnostics; Localization/String APIs; Views/Blade/components.
- Bổ sung flow event→queue→channel→client, authorization private/presence, payload allowlist, reconnect/versioning, after-commit và outbox; phân biệt config/env cache, structured logging, query telemetry/redaction; thêm pluralization, locale lifecycle, format tiền/timestamp; nâng cấp note Blade escaping/XSS, components/slots, composers và view cache.
- Nâng cấp bài hiện hữu với `incrementOrCreate`/`incrementEach`, Eloquent Collection `toQuery`, `Cache::memo`, `Event::defer` và `temporaryUploadUrl`; ghi rõ giới hạn transaction, model events, cache scope và kiểm tra upload.
- Mở rộng index/quick reference, references, README và roadmap; catalog hiện có 18 bài chuyên sâu. Đối chiếu docs/source Laravel 13.x; snippet chưa chạy trên runtime của repo.

## [0.9.2] - 2026-11-29
- Bổ sung bài Authentication/Session/Hashing/Encryption với ví dụ login/logout, session rotation/blocking, thu hồi session thiết bị khác, hash/password và encryption/key rotation.
- Nối bài mới vào index/quick reference/references/roadmap; ghi rõ khác biệt web session, API token, authorization, password hashing và reversible encryption.
- Rà lại danh mục theo các nhóm API Laravel 13 còn thiếu; đối chiếu docs chính thức. Chưa chạy snippets trên runtime PHP/Laravel.

## [0.9.1] - 2026-11-29
- Rà toàn bộ các trang catalog và bổ sung ví dụ thực hành cho pivot relation, nested validation allowlist, paginator đa trang, queue chain/batch, signed download, Artisan command test và Eloquent upsert.
- Thêm bài Eloquent casts/accessors, local/global scopes, soft-delete/pruning, mass-assignment strictness, `withAttributes` và `afterQuery`; nhấn mạnh nguy cơ bypass tenant scope và khác biệt cast/model lifecycle với bulk SQL.
- Sửa ví dụ `withWhereHas` để aggregate chỉ đếm relation đã duyệt, đồng bộ attribute `Authorize` theo route parameter và phân biệt exception của Collection/Query Builder.
- Bổ sung ví dụ xử lý HTTP timeout/status, authorization signed download và DB query fingerprint; chuẩn hóa version note, link nội bộ/code fences. Đối chiếu docs và `Application::VERSION` Laravel 13.44.1; snippets chưa chạy trên PHP/Laravel runtime.

## [0.9.0] - 2026-11-29
- Rà lại API catalog và bổ sung bốn bài chuyên sâu bằng tiếng Việt: Events/Notifications/Mail; pagination và cursor navigation; Artisan/testing/concurrency; Context/Process/Scheduling.
- Bổ sung semantics after-commit, fake vs delivery, outbox boundary, offset/cursor trade-offs, paginator metadata, Artisan command isolation, context propagation và giới hạn độ bền của concurrency/deferred callbacks/process/scheduler.
- Mở rộng index, quick reference, references và roadmap; đối chiếu tài liệu Laravel 13.x ngày 29-11-2026.
- Rà tĩnh link Markdown và code fences trong catalog; chưa chạy snippets trên Laravel runtime.

## [0.8.0] - 2026-11-29
- Mở rộng API catalog với bảy trang tra cứu chuyên sâu mới: Eloquent quan hệ/trạng thái model; Collection/streaming; validation/Form Request; HTTP Client/Response; authorization/routing; queue/cache; Resource/Filesystem/DB observability.
- Bổ sung bảng so sánh theo lớp object, input/output, exception/side effect, driver limits và cách chọn; thêm snippets về lazy iteration, nested validation, outbound retry/fake, policies/rate limit, queue uniqueness/cache locks, pivot `OrFail`/model state và serialization/storage.
- Nâng cấp index, quick reference và bài Eloquent truy vấn/ghi (scalar reads, aggregate, bulk lifecycle); nối catalog từ README, roadmap và tài liệu chủ đề.
- Đối chiếu docs/API Laravel 13.x ngày 29-11-2026; chưa chạy snippets trên Laravel runtime.

## [0.7.0] - 2026-11-29
- Rà toàn bộ cây tài liệu, labs, API catalog, roadmap, glossary và references; chuẩn hóa nội dung mới bằng tiếng Việt, giữ nguyên thuật ngữ/ký hiệu framework cần thiết.
- Thêm bài chuyên sâu về chiến lược kiểm thử: boundary unit/feature/integration/contract, ma trận authorization/tenant, giới hạn của `RefreshDatabase` khi chứng minh concurrency, fakes, after-commit và property testing.
- Thêm bài workflow tin cậy: idempotency scope, transactional outbox/inbox, lease/publish, at-least-once delivery, event ordering/version, retry/dead-letter và saga compensation.
- Thêm bài ranh giới API: Form Request, authorization, allowlist resource serialization, JSON:API, compatibility/versioning, rate limiting, signed URL và upload/download.
- Đính chính mô tả CSRF Laravel 13: origin hợp lệ có thể thông qua middleware; nếu không, chế độ mặc định dùng CSRF token fallback. Không diễn đạt thành yêu cầu luôn phải có cả origin lẫn token.
- Bổ sung lưu ý upgrade Laravel 13 về cache object allowlist (`cache.serializable_classes`), cache/Redis/session prefixes và Cache Store `touch` contract.
- Đồng bộ README, learning path, development plan, glossary và references; ghi rõ nội dung/lab chưa có runtime evidence.
- Đối chiếu tài liệu Laravel 13.x và `Application::VERSION` 13.44.1 ngày 29-11-2026; chưa chạy PHP/Laravel tests.

## [0.6.0] - 2026-11-29
- Nâng cấp bài Request Lifecycle từ sơ đồ khái quát thành phân tích bootstrap/application, HTTP kernel, providers, middleware/router, response send/terminate và khác biệt console.
- Bổ sung source map Laravel 13, sơ đồ sequence/flow, ví dụ đo duration có lưu ý dữ liệu nhạy cảm, failure modes và cảnh báo state trong long-lived worker.
- Thêm lab trace có middleware instrument, nhánh short-circuit/exception và expected observations; hướng dẫn tự kiểm chứng theo tag `composer.lock`.
- Đồng bộ README, learning path và development plan; cập nhật changelog.
- Đối chiếu docs lifecycle và framework source 13.x ngày 29-11-2026; lab chưa chạy runtime.

## [0.5.0] - 2026-11-29
- Mở rộng bài PHP foundation bằng tiếng Việt: Composer/PSR-4, DI, closure scope, reflection, attributes, exceptions, types, traits và generators.
- Thay phần ghi chú pattern bằng chuyên đề Laravel 13: facade proxy, container/provider, driver/strategy, adapter, pipeline, observer/events, command bus và trade-offs repository.
- Thêm architecture lab gồm tagged strategies, resolver qua container, pipeline pipes, endpoint báo giá và Pest test scenarios.
- Cập nhật README, learning path, development plan, lesson template, phương pháp trace source, glossary và references.
- Lab/tests chưa chạy do môi trường không có PHP CLI; source/docs đối chiếu Laravel 13.44.1 ngày 29-11-2026.

## [0.4.0] - 2026-11-29
- Mở rộng chuyên đề hệ thống ứng dụng và vận hành/hiệu năng bằng tiếng Việt: xác thực/phân quyền, sự kiện, queue retry/idempotency, cache lock, filesystem, mail, scheduler, logging, deploy, security và đo hiệu năng.
- Thêm lab queue database về dispatch sau commit, unique/debounce, retries/failed jobs và handler idempotent.
- Bổ sung API catalog cho Laravel 13: controller attributes, queue routing/debounce, `Cache::touch`, request forgery protection, vector search và embeddings.
- Thêm ma trận version; rà release notes/source rolling Laravel 13.44.1, PHP 8.3–8.5 và vòng đời hỗ trợ Laravel 12/13; cập nhật references, README, roadmap và glossary.
- Chưa chạy runtime/test; queue/cache/database semantics cần xác minh trên patch/driver trong `composer.lock`.

## [0.3.0] - 2026-11-29

- Thay topic Database/Eloquent dạng skeleton bằng bài phân tích query builder, hydration, model persistence, relationships, N+1, transaction, locking, deadlocks, retries và trade-offs.
- Mở rộng API selection/catalog với eager loading, bulk operations, chunk-by-ID, locks, concurrency guidance và source links.
- Thêm lab đặt hàng trên MySQL: schema, validation, transaction có retry, lock tồn kho, response mapping, feature-test scenarios và hướng dẫn kiểm tra hai connection cạnh tranh.
- Đồng bộ README, learning path, development plan, glossary và references; ghi rõ runtime MySQL/Laravel chưa xác minh trong repo.

## [0.2.0] - 2026-11-29

- Mở rộng bài request lifecycle và hoàn thiện phân tích container/provider, routing/middleware, exception/response với Mermaid, source map, failure modes và câu hỏi tự kiểm tra.
- Thêm hai code lab hướng dẫn: container/provider với fake trong test; middleware, implicit binding và exception response với feature tests.
- Cập nhật README và kế hoạch để phản ánh nội dung v0.2 cùng backlog data correctness.
- Runtime Laravel/PHP chưa được xác minh trong repo này.

## [0.1.0] - 2026-11-29

- Tạo bộ khung repo học Laravel core bằng tiếng Việt.
- Thêm lộ trình 8 giai đoạn, kế hoạch phát triển và phương pháp trace source.
- Thêm API catalog Eloquent và phân biệt `findOrFail`, `sole`, `firstOrCreate`, `createOrFirst`, `updateOrCreate`, transaction.
- Đính chính `createOrFail()` không phải method Eloquent chuẩn.
- Thêm topic skeleton và Mermaid diagrams cho request lifecycle/API selection.
