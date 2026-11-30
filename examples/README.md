# Thư viện examples Laravel

Examples là các kịch bản thực hành gắn vào ứng dụng Laravel mới, không phải package độc lập. Tên thư mục mô tả năng lực cần luyện; mỗi bài nêu phiên bản, dependency, setup, đoạn mã theo file, cách quan sát kết quả và giới hạn. Mọi kết luận phụ thuộc database/cache/queue phải xác minh trên driver mục tiêu.

## Cách đọc một example

1. Đọc mục tiêu và invariant trước khi copy code.
2. Dựng baseline có lỗi hoặc có rủi ro để thấy vấn đề thật.
3. Áp dụng thay đổi tối thiểu, rồi quan sát HTTP, SQL, queue hoặc cache.
4. Chạy failure cases và ghi rõ bằng chứng là static, fake, integration hay runtime thật.
5. Link ngược về topic để hiểu cơ chế và API catalog để tra semantics; example không thay thế hai nguồn đó.

## Chọn example theo mục tiêu

| Mục tiêu | Example | Mức / môi trường chính |
| --- | --- | --- |
| Trace HTTP lifecycle và middleware unwind | [Request lifecycle](request-lifecycle/README.md) | Cơ bản · Laravel app |
| Thay implementation qua container/provider | [Container/provider](container-provider/README.md) | Trung cấp · Laravel app |
| Route binding và exception contract | [Routing/exception](routing-exception/README.md) | Trung cấp · Laravel + SQLite |
| Đo N+1, query shape và execution plan | [Eloquent query performance](eloquent-query-performance/README.md) | Nâng cao · Laravel + MySQL/PostgreSQL |
| Rollout đổi schema qua nhiều release | [Zero-downtime migration](zero-downtime-migration/README.md) | Nâng cao · MySQL/PostgreSQL + app/worker nhiều version |
| Transaction, row lock và inventory race | [Database concurrency](database-concurrency/README.md) | Nâng cao · MySQL/InnoDB |
| Auth API và replay an toàn khi client retry | [HTTP idempotency](api-idempotency/README.md) | Nâng cao · Sanctum + database thật |
| Xác thực webhook và chống replay | [Webhook security](webhook-security/README.md) | Nâng cao · HMAC + database/outbox |
| Job sau commit và handler chạy lặp | [Production systems](production-systems/README.md) | Nâng cao · database queue/cache lock |
| Gộp cache miss và phục vụ stale | [Cache stampede](cache-stampede/README.md) | Nâng cao · Redis + nhiều worker |
| Redis lock, rate limit và outage policy | [Redis/rate limiting](redis-rate-limiting/README.md) | Nâng cao · Redis + nhiều worker |
| Upload private, scan và kiểm soát download | [Secure file uploads](secure-file-uploads/README.md) | Nâng cao · filesystem + queue + scanner adapter |
| Strategy, service tags và Pipeline | [Architecture patterns](architecture-patterns/README.md) | Trung cấp · Laravel + Pest |
| HTTP session/cookie/redirect/download contract | [HTTP state contract](http-state-contract/README.md) | Trung cấp · Laravel + browser/API headers |
| Provider, package config và Testbench seam | [Package Testbench](package-testbench/README.md) | Nâng cao · package + Testbench |
| Tenant scope qua DB/request/queue/storage | [Tenant isolation](tenant-isolation/README.md) | Nâng cao · MySQL/PostgreSQL |
| Rolling release và schema compatibility | [Rolling deploy](rolling-deploy/README.md) | Nâng cao · request/worker nhiều version |
| Search index lag, replay và reindex | [Search index consistency](search-index-consistency/README.md) | Nâng cao · Scout/search engine |
| Browser journey và frontend contract | [Browser contract testing](browser-contract-testing/README.md) | Nâng cao · Laravel Dusk |
| Downstream timeout, retry và reconciliation | [External service resilience](external-service-resilience/README.md) | Nâng cao · HTTP provider |
| API resource, JSON:API và version contract | [API representation contract](api-representation-contract/README.md) | Nâng cao · Resources/JSON:API |
| Fortify/Passport và frontend adapter boundary | [First-party auth/frontend](first-party-auth-frontend/README.md) | Nâng cao · package/browser |
| Primary/reporting connection và read model | [Multiple connections](multi-connection-read-model/README.md) | Nâng cao · DB topology thật |
| Config cache, worker reload và secret rotation | [Config cache deploy](config-cache-deploy/README.md) | Nâng cao · release/process lifecycle |
| Request/query/queue/provider capacity baseline | [Capacity baseline](capacity-baseline/README.md) | Nâng cao · metrics/driver thật |
| Retention, pruning và orphan cleanup | [Data retention pruning](data-retention-pruning/README.md) | Nâng cao · DB/storage/search |
| Framework/package upgrade compatibility | [Upgrade compatibility](upgrade-compatibility/README.md) | Nâng cao · version matrix/rolling deploy |
| IDOR, replay, SSRF và resource abuse | [Abuse control](abuse-control/README.md) | Nâng cao · security negative cases |
| Skeleton, starter kit và bootstrap inventory | [Starter kit bootstrap](starter-kit-bootstrap/README.md) | Trung cấp · app/provider/asset cache |
| Chain/batch progress, cancel và replay | [Queue orchestration](queue-batch-orchestration/README.md) | Nâng cao · queue database/Redis/SQS |
| Observer/event/after-commit side effects | [Event observer contract](event-observer-contract/README.md) | Nâng cao · DB + queue |
| Outbox relay, crash window và inbox dedupe | [Transactional outbox](outbox-relay/README.md) | Nâng cao · DB + queue broker |

## Trình tự gợi ý

1. [Database concurrency](database-concurrency/README.md) để hiểu invariant và transaction.
2. [HTTP idempotency](api-idempotency/README.md) để nối client retry với unique key và response replay.
3. [Production systems](production-systems/README.md) để hiểu worker retry, `afterCommit` và handler idempotent.
4. [Transactional outbox](outbox-relay/README.md) để đóng crash window DB-to-broker.
5. [Cache stampede](cache-stampede/README.md) và [query performance](eloquent-query-performance/README.md) để tối ưu dưới concurrency dựa trên metrics.
6. [Webhook security](webhook-security/README.md) và [secure uploads](secure-file-uploads/README.md) để bảo vệ input từ hệ thống ngoài/người dùng.
7. [Zero-downtime migration](zero-downtime-migration/README.md) để triển khai schema tương thích request/worker nhiều release.
8. [Tenant isolation](tenant-isolation/README.md) để đưa authorization boundary xuyên mọi subsystem.

## Trước khi copy code

- Đọc version/PHP/driver ở đầu bài; so với `composer.lock` ứng dụng.
- Thay placeholder, policy, schema và auth theo domain; không dùng token/test secret thật.
- Dùng dữ liệu giả, database/cache namespace tách biệt; không flush cache hoặc chạy migration trên môi trường dùng chung.
- Ghi expected observation, actual result, engine/version và mọi sai khác. Một fake/SQLite run không chứng minh semantics MySQL, PostgreSQL, Redis, SQS hay provider thật.
- Chạy tests của ứng dụng sau khi tích hợp code; hướng dẫn trong repo chưa runtime-verified trừ khi có evidence riêng.
