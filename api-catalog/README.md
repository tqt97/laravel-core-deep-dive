# Danh mục API Laravel

Catalog được chia theo nhóm chức năng để tra method, semantics, ví dụ ngắn và giới hạn version/driver/package. Có **68 bài tra cứu chuyên sâu** và một [quick reference](QUICK_REFERENCE.md). Xem [ma trận chất lượng API](../docs/API_CATALOG_QUALITY_MATRIX.md), [báo cáo review chất lượng](../docs/API_CATALOG_REVIEW.md) và [scorecard từng bài](../docs/API_CATALOG_SCORECARD.md) để phân biệt bài đã review thủ công với bài mới có API cards bước một. Catalog là nguồn chuẩn cho chi tiết API; phần giải thích cơ chế, kiến trúc và failure model nằm trong [`topics/`](../topics/README.md) và [bản đồ ranh giới nội dung](../docs/CONTENT_BOUNDARIES.md).

Nội dung ưu tiên Laravel **13.44.1** theo framework source `13.x`, đối chiếu ngày **29-11-2026**. Nhánh `13.x` là rolling reference; kiểm tra `composer.lock`, PHP version, database/queue/cache driver và package version của ứng dụng trước khi copy ví dụ.

Mỗi nhóm có README riêng để tra theo mục tiêu: [01 Eloquent/Database](01-eloquent-database/README.md) · [02 HTTP/Security](02-http-security/README.md) · [03 Queue/Events](03-queues-events/README.md) · [04 Content/Presentation](04-content-presentation/README.md) · [05 Runtime/Operations](05-runtime-operations/README.md) · [06 First-party packages](06-first-party-packages/README.md) · [07 Laravel 13 additions](07-laravel-13-additions/README.md) · [08 Core runtime/helpers](08-core-runtime-apis/README.md) · [09 Storage/Communication](09-storage-communication/README.md) · [10 Testing/Developer tools](10-testing-developer-tools/README.md) · [11 HTTP state/responses](11-http-state-and-responses/README.md) · [12 Redis/cache/rate limiting](12-redis-cache-rate-limiting/README.md) · [13 Frontend/extensibility](13-frontend-and-extensibility/README.md) · [14 Local tooling](14-local-development-tooling/README.md) · [15 Search/indexing](15-search-indexing/README.md) · [16 External resilience](16-external-resilience/README.md) · [17 API representations](17-api-representations/README.md) · [18 First-party auth/frontend](18-first-party-auth-frontend/README.md) · [19 Advanced database](19-advanced-database/README.md) · [20 Configuration/secrets](20-configuration-secrets/README.md) · [21 Performance/capacity](21-performance-capacity/README.md) · [22 Data lifecycle](22-data-lifecycle/README.md) · [23 Upgrade compatibility](23-upgrade-compatibility/README.md) · [24 Security/abuse controls](24-security-abuse-controls/README.md) · [25 Application bootstrap](25-application-bootstrap/README.md) · [26 Queue orchestration](26-queue-orchestration/README.md) · [27 Events/observers](27-events-observers/README.md).

## Mục lục

### 01 · Eloquent và database

| Bài viết | Trọng tâm |
| --- | --- |
| [Eloquent: truy vấn và ghi](01-eloquent-database/eloquent-query-and-write.md) | `sole`, `firstOrCreate` race recovery/lazy values, `saveOrIgnore`, model `save/update/deleteOrFail`, transaction retry/after-commit, `whereNullSafeEquals`, driver-specific `upsert`, scalar/multi-result reads, vector/read replica |
| [Eloquent: quan hệ và trạng thái model](01-eloquent-database/eloquent-relationships-and-state.md) | `chaperone`, `withOnly`/`without`, automatic eager loading, pivot `OrFail`, grouped `orWhere`, `push()` graph save, touch controls, `ofMany`, dirty tracking, `toQuery` |
| [Eloquent: casts, scopes và hooks](01-eloquent-database/eloquent-casts-scopes-and-hooks.md) | value/encrypted/vector/nullable casts, JSON `null` vs SQL `NULL`, `#[Scope]`, `withAttributes`, `afterQuery`, soft delete restore-or-create macros |
| [Collection và streaming](01-eloquent-database/collections-and-streaming.md) | Collection/LazyCollection, `ensure`, `pipeThrough`, `tapEach`, `chunkBy`, `remember()` memory semantics, cursor/chunk |
| [Pagination và điều hướng kết quả](01-eloquent-database/pagination-and-query-navigation.md) | offset/simple/cursor pagination, cursor stability, giới hạn per-page, consistency của count và page |
| [Schema, migrations và introspection](01-eloquent-database/schema-migrations-and-database-introspection.md) | constraints, `change`, `hasIndex`/schema introspection, PostgreSQL transaction pooler/direct connection, scoped FK disabling, DDL rollout, factories/seeders |
| [Resources, Filesystem và DB observability](01-eloquent-database/resources-filesystem-and-db-observability.md) | Resource serialization, signed storage URLs, upload/copy/move giữa disks, query/transaction telemetry, `db:monitor`, Vitess OLAP |

### 02 · HTTP và bảo mật

| Bài viết | Trọng tâm |
| --- | --- |
| [Authentication, Session và Crypto](02-http-security/authentication-session-and-crypto.md) | login throttling, session/cookie lifecycle, Fortify TOTP/passkeys, password confirmation, reset/verification, `Timebox`, Hash và Crypt |
| [API authentication, token, JWT, Sanctum và Passport](02-http-security/api-authentication-tokens-jwt-and-passport.md) | Chọn stack theo client, Sanctum PAT abilities/expiry/revoke, Passport OAuth2 grant/scope lifecycle, JWT validation/key rotation/revocation |
| [Authorization và routing](02-http-security/authorization-and-routing.md) | Gate/Policy, middleware stack, scoped/soft-delete binding, route metadata, signed URL body boundary, `Uri`, rate limit/proxy trust, QUERY/CSRF |
| [CSRF, CORS và ranh giới trình duyệt](02-http-security/csrf-cors-and-browser-boundaries.md) | `PreventRequestForgery` Laravel 13, CORS credentials/preflight, Sanctum SPA cookies, webhook signature/inbox/idempotency |
| [Security headers và CSP](02-http-security/security-headers-and-csp.md) | CSP Report-Only/nonce với Vite, HSTS qua proxy, frame ancestors, cache/content headers |
| [Validation và Request](02-http-security/validation-and-requests.md) | input bag selection, `safe`, `exclude`/`prohibited`, nested allowlist, numeric resource-exhaustion bounds, file quarantine, Form Request normalization, typed input, tenant-scoped model resolution |
| [HTTP Client và Response](02-http-security/http-client-and-responses.md) | URI templates/SSRF redirects, middleware/macro, timeout/retry/pool/batch/fake, streaming và response |
| [Exception reporting và rendering](02-http-security/exception-reporting-and-rendering.md) | report/render boundary, JSON negotiation, context, throttling và log storm |

### 03 · Queue, event và realtime

| Bài viết | Trọng tâm |
| --- | --- |
| [Queue và cache](03-queues-events/queues-and-cache.md) | after-commit/outbox, payload/model restore + relation constraints, retry/timeout/visibility, FIFO groups/SQS overflow, listener debounce, global pause/resume, Redis safe retries, overlap lock, backlog/retention, cache consistency |
| [Events, Notifications và Mail](03-queues-events/events-notifications-mail.md) | queued listener retry/event cache, after-commit/defer, per-channel routing, one-time fake assertions, notification veto/telemetry/missing-model, locale và outbox |
| [Broadcasting và realtime](03-queues-events/broadcasting-and-realtime.md) | private/presence authorization, Sanctum SPA route, Mercure Echo connector, `toOthers`/socket ID, `ShouldRescue`, reconnect và delivery limits |

### 04 · Nội dung và presentation

| Bài viết | Trọng tâm |
| --- | --- |
| [Image manipulation](04-content-presentation/image-manipulation.md) | immutable/conditional pipeline, crop/encode, custom transforms/drivers, GD/Imagick, SSRF và resource limits |
| [Localization và String APIs](04-content-presentation/localization-and-string-apis.md) | translations/allowlisted locale, pluralization, Number parse/format, Markdown XSS policy và fluent strings |
| [Views, Blade và components](04-content-presentation/views-blade-and-components.md) | escaping/XSS, composers, nested component `@aware`, fragments, inline Blade render, stacks và view cache |

### 05 · Runtime và vận hành

| Bài viết | Trọng tâm |
| --- | --- |
| [Artisan, testing và concurrency](05-runtime-operations/artisan-testing-and-concurrency.md) | command APIs, DB/HTTP contract assertions, time travel, scoped fakes, `Concurrency`, deferred work |
| [Configuration, Logging và diagnostics](05-runtime-operations/configuration-logging-and-diagnostics.md) | config cache, Cloud runtime detection, structured context, redaction, query diagnostics và health probes |
| [Context, Process và Scheduling](05-runtime-operations/context-processes-scheduling.md) | context propagation, process timeout, scheduler locks, sub-minute tasks và deploy interrupt |
| [Octane và Horizon](05-runtime-operations/octane-and-horizon.md) | long-lived worker state, scoped binding, Horizon autoscaling strategy, metrics snapshot và dashboard Gate |

### 06 · First-party packages

| Bài viết | Trọng tâm |
| --- | --- |
| [Laravel AI SDK](06-first-party-packages/laravel-ai-sdk.md) | agents, approval, provider/MCP/file tools, conversation recovery, structured output, embeddings, failover và testing |
| [Precognition, Pennant, Scout và Sanctum](06-first-party-packages/precognition-pennant-scout-sanctum.md) | live validation, flag eager loading/lifecycle, SPA cookie/CSRF, token expiry, queued index và semantic search |
| [Socialite và OAuth](06-first-party-packages/socialite-oauth.md) | state/callback, account-linking/unlink, scopes/token lifecycle, fake testing; so sánh Sanctum/Passport |
| [Laravel MCP](06-first-party-packages/laravel-mcp.md) | server/client, tools/resources/prompts, OAuth/Sanctum, authorization, MCP Apps và vận hành an toàn |
| [Cashier và billing](06-first-party-packages/cashier-billing.md) | Stripe/Paddle, entitlement projection, checkout allowlist, webhook reconciliation, proration, SCA và trạng thái subscription |
| [Pulse và Telescope](06-first-party-packages/pulse-and-telescope.md) | metrics/entry observability, Redis ingest, sampling/retention, dashboard Gate, filtering và redaction |
| [Laravel Reverb](06-first-party-packages/reverb-websocket-operations.md) | origin/channel security, reverse proxy/TLS, host-port mapping, connection capacity, Redis Pub/Sub scaling và reconnect/delivery |
| [MongoDB Laravel Integration](06-first-party-packages/mongodb-laravel-integration.md) | document modeling, embedded/reference relations, aggregation/index, vector search, transaction topology và feature compatibility |
| [Laravel Boost cho agent workflows](06-first-party-packages/laravel-boost-agent-workflows.md) | guidelines/skills/rules, docs version-aware, MCP tools, update workflow và quyền truy cập dữ liệu/code |
| [Laravel Package Development](06-first-party-packages/package-development.md) | package skeleton, provider/discovery, config/routes/migrations publishing, `optimizes()`/`reloads()`, Testbench và release discipline |

### 07 · Laravel 13 additions

| Bài viết | Trọng tâm |
|---|---|
| [Các API Laravel 13 ít được chú ý](07-laravel-13-additions/laravel-13-lesser-known-apis.md) | Form Request model lookup/strict input, QUERY/CSRF, Markdown negotiation, JSON:API Resources, `Cache::touch`, Vitess `olap`, scheduler locks; API liên quan nằm thêm ở Eloquent, Validation, HTTP và Testing |

### 08 · Core runtime và helper APIs

| Bài viết | Trọng tâm |
| --- | --- |
| [Service Container, Providers và dependency resolution](08-core-runtime-apis/container-providers-and-resolution.md) | binding/lifetime, contextual attributes, `BindWhen`, tags, resolution hooks, `Container::call` nullable defaults Laravel 13 và provider lifecycle |
| [Helpers, Arr và data access](08-core-runtime-apis/helpers-arr-and-data-access.md) | `data_get` wildcard, `Arr` dot/value filters và typed getters, `blank`/`filled`, `rescue`, `retry`, `defer`, `Pipeline::withinTransaction`, `Benchmark`, `Uri`, `Sleep`, `Timebox`, `Lottery` |

### 09 · Storage và Communication

| Bài viết | Trọng tâm |
| --- | --- |
| [Filesystem và temporary URLs](09-storage-communication/filesystem-and-temporary-urls.md) | disks, visibility, upload/download, signed URL, streaming và cleanup |
| [Mail và Notifications](09-storage-communication/mail-and-notifications.md) | channel routing, queued delivery, locale, retry, fake và duplicate policy |

### 10 · Testing và Developer tools

| Bài viết | Trọng tâm |
| --- | --- |
| [HTTP, database và fakes](10-testing-developer-tools/testing-http-database-fakes.md) | feature test, invariant, fake boundary, time và queue assertions |
| [Console, Scheduling và Process](10-testing-developer-tools/console-scheduling-process.md) | command contract, scheduler overlap, process timeout và exit code |

### 11 · HTTP state và responses

| Bài viết | Trọng tâm |
| --- | --- |
| [Sessions, cookies, redirects và URLs](11-http-state-and-responses/sessions-cookies-redirects-urls.md) | session lifecycle, cookie flags, flash state, signed URL và redirect contract |
| [Response, streaming và conditional requests](11-http-state-and-responses/responses-streaming-and-conditional-requests.md) | JSON/redirect/stream/download, headers, ETag, range và memory |

### 12 · Redis, Cache và Rate Limiting

| Bài viết | Trọng tâm |
| --- | --- |
| [Redis, cache locks và rate limiting](12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md) | store/prefix, atomic lock, limiter key/window, retry và outage behavior |

### 13 · Frontend và Extensibility

| Bài viết | Trọng tâm |
| --- | --- |
| [Vite, Blade và frontend adapters](13-frontend-and-extensibility/vite-blade-and-frontend-adapters.md) | manifest, asset versioning, CSP nonce, SSR/SPA boundary và progressive enhancement |
| [Macros, contracts và Laravel Prompts](13-frontend-and-extensibility/package-macros-contracts-and-prompts.md) | extension seams, macro ownership, package contracts và CLI UX |
| [Laravel Prompts và CLI ergonomics](13-frontend-and-extensibility/prompts-and-cli.md) | interactive input, non-interactive mode, secret masking, dry-run và exit code |

### 14 · Local development và tooling

| Bài viết | Trọng tâm |
| --- | --- |
| [Sail, Pint, Tinker và Envoy](14-local-development-tooling/sail-pint-tinker-and-envoy.md) | local services, formatting, exploration, SSH task và reproducibility |
| [Tinker và data inspection an toàn](14-local-development-tooling/tinker-and-data-inspection.md) | application shell, read-only exploration, fixture, transaction và evidence |
| [Dusk và browser contract](14-local-development-tooling/dusk-and-browser-contracts.md) | browser lifecycle, selectors, auth state, isolation và flaky timing |

### 15 · Search và indexing

| Bài viết | Trọng tâm |
| --- | --- |
| [Scout, indexing và consistency](15-search-indexing/scout-indexing-and-consistency.md) | index lifecycle, queued sync, stale result, reindex, tenant filter và authorization |

### 16 · External resilience

| Bài viết | Trọng tâm |
| --- | --- |
| [HTTP resilience](16-external-resilience/http-resilience-timeouts-retries.md) | deadline, transient classification, backoff/jitter, bulkhead và ambiguous result |
| [Webhook signatures và reconciliation](16-external-resilience/webhook-signatures-replay-and-reconciliation.md) | raw bytes, timestamp, inbox, idempotency, ACK và recovery |

### 17 · API representations

| Bài viết | Trọng tâm |
| --- | --- |
| [Resources, JSON:API và contract evolution](17-api-representations/resources-json-api-and-contracts.md) | allowlist, includes, sparse fields, pagination, errors và compatibility |

### 18 · First-party auth và frontend

| Bài viết | Trọng tâm |
| --- | --- |
| [First-party auth và frontend adapters](18-first-party-auth-frontend/first-party-auth-and-frontend-adapters.md) | Fortify, Passport, Folio, Inertia, Livewire và lifecycle boundaries |
| [Fortify và Passport lifecycle](18-first-party-auth-frontend/fortify-and-passport-lifecycle.md) | auth actions, MFA/reset, OAuth clients, token expiry/revoke và scopes |
| [Folio, Inertia và Livewire lifecycle](18-first-party-auth-frontend/folio-inertia-livewire.md) | route discovery, props, round-trip state, authorization và testing |

### 19 · Advanced database access

| Bài viết | Trọng tâm |
| --- | --- |
| [Advanced Query Builder và connections](19-advanced-database/advanced-query-builder-and-connections.md) | raw SQL, expressions, multiple connections, read/write split và replica lag |
| [Transactions, read replicas và consistency](19-advanced-database/transactions-and-read-replicas.md) | transaction scope, retry, sticky read, multiple DB và reconciliation |

### 20 · Configuration và secrets

| Bài viết | Trọng tâm |
| --- | --- |
| [Config cache và secret lifecycle](20-configuration-secrets/config-cache-and-secret-lifecycle.md) | env/config precedence, cache artifact, worker reload, rotation và redaction |

### 21 · Performance và capacity

| Bài viết | Trọng tâm |
| --- | --- |
| [Profiling, query telemetry và capacity](21-performance-capacity/profiling-query-telemetry-and-capacity.md) | `Benchmark`, query events, thresholds, queue age, worker/memory và SLO |

### 22 · Data lifecycle và maintenance

| Bài viết | Trọng tâm |
| --- | --- |
| [Retention, pruning và maintenance](22-data-lifecycle/retention-pruning-and-maintenance.md) | `Prunable`/`MassPrunable`, dry-run, batch, event, archive và orphan cleanup |

### 23 · Upgrade compatibility

| Bài viết | Trọng tâm |
| --- | --- |
| [Upgrade và compatibility checklist](23-upgrade-compatibility/upgrade-and-compatibility-checklist.md) | version matrix, deprecation, config/cache, old payload và rolling deploy |

### 24 · Security và abuse controls

| Bài viết | Trọng tâm |
| --- | --- |
| [Threat model và abuse controls](24-security-abuse-controls/threat-model-and-abuse-controls.md) | IDOR, replay, SSRF, resource exhaustion, rate limit, redaction và recovery |

### 25 · Application bootstrap

| Bài viết | Trọng tâm |
| --- | --- |
| [Bootstrap, providers và starter kit boundaries](25-application-bootstrap/bootstrap-providers-and-starter-kit-boundaries.md) | `bootstrap/app.php`, provider lifecycle, middleware, auth UI, Vite và cache artifact |

### 26 · Queue orchestration

| Bài viết | Trọng tâm |
| --- | --- |
| [Chains, batches và workflow state](26-queue-orchestration/chains-batches-and-workflow-state.md) | `Bus::chain`, `Bus::batch`, progress, cancel, failures, retry và idempotency |

### 27 · Events và observers

| Bài viết | Trọng tâm |
| --- | --- |
| [Model events, observers và dispatch](27-events-observers/model-events-observers-and-dispatch.md) | lifecycle hooks, quiet operations, after-commit, listener ordering và side effects |

## Cách dùng catalog

1. Xác định object nhận lời gọi: facade, request, response, model, builder, collection hay package class.
2. Đọc input/output, exception, side effect, version và driver assumptions trước khi dùng.
3. Tách validation, authorization, transaction và database constraint; một API tiện lợi hiếm khi thay cả bốn boundary.
4. Với queue/cache/streaming, kiểm tra retry, idempotency, lock, process lifecycle và eventual consistency.
5. Snippet minh họa cần được lắp vào model/provider/config thật và xác minh trên runtime mục tiêu. Fake không chứng minh provider hoặc production driver hoạt động.

Catalog cố ý không lặp lại bài học về transaction/outbox, idempotency, API boundary, deploy rollout hay testing evidence. Mỗi bài liên kết tới topic liên quan khi cần hiểu flow và quyết định xuyên subsystem.

## Phạm vi và chủ đề chưa có bài riêng

Catalog bao phủ Laravel Framework và một số first-party package phổ biến; package-specific APIs được tách riêng khi semantics/provider khác nhau. Các hướng mở rộng tiếp theo có thể là đào sâu riêng **Passport/Fortify**, **Inertia/Livewire/Folio**, **Vapor/Cloud** hoặc từng database/queue/cache driver khi repo có nhu cầu sử dụng cụ thể. Danh sách nguồn chính thức nằm trong [REFERENCES](../docs/REFERENCES.md).

## Lộ trình học liên quan

- [Database/Eloquent](../topics/05-database-eloquent/README.md) · [Chọn chiến lược persistence](../topics/05-database-eloquent/API_SELECTION.md)
- [API boundaries](../topics/11-api-boundaries/README.md) · [Testing strategy](../topics/09-testing-strategy/README.md) · [Reliable workflows](../topics/10-reliable-workflows/README.md)
- [Tenant isolation](../topics/12-tenant-isolation/README.md) · [Lab](../examples/tenant-isolation/README.md): cách ghép API auth, Eloquent, container, queue và filesystem để ngăn cross-tenant access.
- [Reliable workflows](../topics/10-reliable-workflows/README.md) · [Outbox relay lab](../examples/outbox-relay/README.md): relay là workflow ứng dụng, không phải queue API tự bảo đảm atomicity.
- Examples thực hành liên quan: [HTTP idempotency](../examples/api-idempotency/README.md), [Eloquent query performance](../examples/eloquent-query-performance/README.md), [cache stampede](../examples/cache-stampede/README.md).
- Security/storage/deploy labs: [webhook verification](../examples/webhook-security/README.md), [private upload/download](../examples/secure-file-uploads/README.md), [zero-downtime schema rollout](../examples/zero-downtime-migration/README.md).
- [Laravel version matrix](../docs/VERSION_MATRIX.md) · [Official references](../docs/REFERENCES.md)
