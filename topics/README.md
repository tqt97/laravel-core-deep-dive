# Mục lục topics

`topics/` là lộ trình bài học về cơ chế, kiến trúc, invariant và failure model. Dùng [learning path](../roadmap/LEARNING_PATH.md) để học theo thứ tự; dùng [API catalog](../api-catalog/README.md) khi cần semantics/chữ ký cụ thể của method. Quy tắc ranh giới nằm trong [CONTENT_BOUNDARIES](../docs/CONTENT_BOUNDARIES.md).

| # | Topic | Trọng tâm |
| --- | --- | --- |
| 01 | [Nền tảng PHP](01-php-foundation/README.md) | Composer, type system, closure, attributes, reflection và cách PHP features hỗ trợ Laravel |
| 02 | [Request lifecycle](02-request-lifecycle/README.md) | Bootstrap, HTTP/console flow, middleware unwind, terminate và state trong long-lived process |
| 03 | [Container và providers](03-container-providers/README.md) | Dependency resolution, binding lifetime, contextual composition và provider lifecycle |
| 04 | [Routing và middleware](04-routing-middleware/README.md) | Route matching, parameter binding, middleware pipeline, response và exception boundary |
| 05 | [Database và Eloquent](05-database-eloquent/README.md) | Hydration, persistence, relationship query shape, invariant, transaction và concurrency |
| 06 | [Application systems](06-application-systems/README.md) | Auth, event, queue, cache, storage/mail và consistency giữa subsystem |
| 07 | [Patterns và architecture](07-patterns-architecture/README.md) | Facade, Strategy/driver, Manager, Pipeline, Observer, modular monolith và CQRS |
| 08 | [Operations và performance](08-operations-performance/README.md) | Rolling deploy, SLO, capacity, security posture, observability và runbook |
| 09 | [Testing strategy](09-testing-strategy/README.md) | Test boundary/evidence, authorization matrix, DB concurrency và fake limitations |
| 10 | [Reliable workflows](10-reliable-workflows/README.md) | Idempotency, outbox/inbox, leases/fencing, ordering, retry budget và compensation |
| 11 | [API boundaries](11-api-boundaries/README.md) | Authentication/authorization, validation, serialization, versioning và abuse control |
| 12 | [Multi-tenant isolation](12-tenant-isolation/README.md) | Tenant identity/membership, schema constraints, context lifecycle, RLS và cross-tenant proof |
| 13 | [Authentication và authorization](13-authentication-authorization/README.md) | Principal, guard, session/token, policy, impersonation và revocation |
| 14 | [Queues, events và realtime](14-queues-events-realtime/README.md) | Delivery semantics, retry, ordering, broadcast và eventual consistency |
| 15 | [Filesystem, mail và notifications](15-filesystem-mail-notifications/README.md) | File trust, delivery, privacy, channel routing và retry |
| 16 | [Console, scheduling và observability](16-console-scheduling-observability/README.md) | Command, scheduler, process lifecycle, metrics, logs và health |
| 17 | [HTTP state và frontend delivery](17-http-state-and-frontend/README.md) | Session, cookie, redirect, response, asset và frontend adapter |
| 18 | [Redis, cache và rate limiting](18-redis-cache-rate-limiting/README.md) | Cache freshness, locks, limiter atomicity, outage và stale policy |
| 19 | [Extensibility và packages](19-extensibility-and-packages/README.md) | Contracts, provider seams, macros, package compatibility và Testbench |
| 20 | [Deployment và release engineering](20-deployment-release-engineering/README.md) | Rolling deploy, schema compatibility, worker lifecycle và rollback |
| 21 | [Local development và developer tooling](21-local-development-and-tooling/README.md) | Sail, Tinker, Pint, Dusk, Envoy và feedback loop |
| 22 | [Search, indexing và retrieval](22-search-indexing-and-retrieval/README.md) | Scout, freshness, reindex, tenant filter và authorization |
| 23 | [Resilience và external integrations](23-resilience-external-integrations/README.md) | Deadline, retry, circuit budget, webhook và reconciliation |
| 24 | [API representation và contract evolution](24-api-representation-and-contracts/README.md) | Resources, JSON:API, sparse fields, versioning và error contract |
| 25 | [First-party auth và frontend adapters](25-first-party-auth-and-frontend/README.md) | Fortify, Passport, Folio, Inertia, Livewire và lifecycle |
| 26 | [Advanced database access](26-advanced-database-access/README.md) | Raw SQL, multiple connections, replica lag và read models |
| 27 | [Configuration, secrets và environments](27-configuration-secrets-environments/README.md) | Config cache, worker reload, rotation và release compatibility |
| 28 | [Performance, capacity và evidence](28-performance-capacity-evidence/README.md) | Profiling, telemetry, SLO, worker/memory và capacity model |
| 29 | [Data lifecycle và maintenance](29-data-lifecycle-maintenance/README.md) | Retention, pruning, archive, orphan cleanup và legal hold |
| 30 | [Upgrade compatibility và framework versions](30-upgrade-compatibility/README.md) | Version matrix, deprecation, old payload và rolling upgrade |
| 31 | [Security threat modeling và abuse control](31-security-threat-modeling/README.md) | Threat model, IDOR, replay, SSRF, exhaustion và recovery |
| 32 | [Application bootstrap và starter kits](32-application-bootstrap-starter-kits/README.md) | Composition root, providers, middleware, auth UI và cache artifacts |
| 33 | [Queue orchestration](33-queue-orchestration/README.md) | Chains, batches, progress, cancellation và workflow state |
| 34 | [Events, observers và domain side effects](34-events-observers/README.md) | Lifecycle hooks, quiet operations, after-commit và listener semantics |

## Examples theo chủ đề

Mở [thư viện examples](../examples/README.md) để chọn theo mục tiêu và dependency. Examples hiện trải từ idempotency/query/cache tới webhook, file security và zero-downtime migration.

## Bản đồ học theo năng lực

| Năng lực | Topics chính | Câu hỏi kiểm tra |
| --- | --- | --- |
| Framework runtime | 01–04 | Request đi qua những seam nào, dependency được resolve ở đâu? |
| Data correctness | 05, 10, 12 | Invariant được bảo vệ bởi code, database hay protocol nào? |
| Application capabilities | 06, 11 | Trust boundary nằm ở đâu giữa client, app và provider? |
| Architecture | 07 | Abstraction này tạo leverage hay chỉ là pass-through? |
| Production engineering | 08, 09 | Bằng chứng nào cho thấy hệ thống chịu được retry, load và failure? |
