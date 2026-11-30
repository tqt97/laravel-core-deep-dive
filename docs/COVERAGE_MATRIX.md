# Laravel coverage matrix

Đây là bản đồ coverage của repo, không phải checklist “đã đọc tên tính năng”. `Deep` nghĩa là có flow/invariant/trade-off; `Reference` nghĩa là có semantics API; `Scenario` nghĩa là có bài dựng và quan sát; `Runtime` chỉ được đánh dấu khi có bằng chứng chạy trên driver mục tiêu.

| Miền năng lực | Topic | API reference | Scenario | Trạng thái hiện tại |
| --- | --- | --- | --- | --- |
| PHP/Composer/DI | 01, 03 | 08 | container-provider | Deep + Scenario |
| Request lifecycle/routing | 02, 04 | 02, 08 | request-lifecycle, routing-exception | Deep + Scenario |
| Session/cookie/redirect/response | 17 | 02, 11 | http-state-contract | Bổ sung trong đợt này |
| Authentication/authorization | 13 | 02 | api-idempotency, tenant-isolation | Deep + partial scenario |
| Validation/API boundary | 11 | 02, 10 | api-idempotency, webhook-security | Deep + Scenario |
| Database/Eloquent | 05 | 01 | database-concurrency, query-performance | Deep + Scenario |
| Redis/cache/rate limiting | 18 | 12 | cache-stampede, redis-rate-limiting | Bổ sung rate-limit/Redis map |
| Queue/event/realtime | 14 | 03 | production-systems, outbox-relay | Deep + Scenario |
| Filesystem/mail/notification | 15 | 09 | secure-file-uploads | Deep + partial scenario |
| Blade/Vite/frontend delivery | 17 | 13 | http-state-contract | Bổ sung trong đợt này |
| Console/scheduler/process | 16 | 10 | package-testbench | Reference + partial scenario |
| Testing/evidence | 09 | 10 | mọi example | Deep + static evidence |
| Architecture/extensibility/package | 19 | 08, 13 | architecture-patterns, package-testbench | Bổ sung trong đợt này |
| Observability/operations | 08, 16, 20 | 05, 06 | rolling-deploy | Deep + partial scenario |
| Deploy/schema compatibility | 08, 10, 20 | 01, 05 | zero-downtime-migration, rolling-deploy | Bổ sung release model |
| First-party ecosystem | 06 | 06 | package-testbench | Rộng, package-specific caveat |
| Local developer tooling | 21 | 14 | browser-contract-testing, package-testbench | Bổ sung tooling boundaries |
| Search/indexing | 22 | 15 | search-index-consistency | Bổ sung trong đợt này |
| External resilience | 23 | 16 | external-service-resilience, webhook-security | Bổ sung integration protocol |
| API representations/contracts | 24 | 17 | api-representation-contract | Bổ sung trong đợt này |
| First-party auth/frontend adapters | 25 | 18 | first-party-auth-frontend | Bổ sung package lifecycle |
| Advanced database access | 26 | 19 | multi-connection-read-model | Bổ sung trong đợt này |
| Configuration/secrets | 27 | 20 | config-cache-deploy | Bổ sung release/config lifecycle |
| Performance/capacity | 28 | 21 | capacity-baseline | Bổ sung evidence model |
| Data lifecycle/maintenance | 29 | 22 | data-retention-pruning | Bổ sung retention/prune protocol |
| Upgrade compatibility | 30 | 23 | upgrade-compatibility | Bổ sung trong đợt này |
| Security threat modeling | 31 | 24 | abuse-control | Bổ sung abuse/negative matrix |
| Application bootstrap/starter kits | 32 | 25 | starter-kit-bootstrap | Bổ sung composition root |
| Queue orchestration | 33 | 26 | queue-batch-orchestration | Bổ sung batch/chain workflow |
| Events/observers | 34 | 27 | event-observer-contract | Bổ sung lifecycle/side effects |

## Quy ước đọc trạng thái

- `Deep + Scenario`: có thể học cơ chế rồi dựng một flow, nhưng không mặc nhiên là production proof.
- `Reference + partial scenario`: API đã có nhưng scenario chưa bao phủ mọi driver/provider.
- `Static evidence`: source/doc inspection; không đồng nghĩa benchmark, browser, DB concurrency hay provider delivery.
- Một miền chỉ được xem là “đủ dùng” khi người đọc biết object nhận lời gọi, invariant cần bảo vệ, failure mode và cách kiểm chứng.

## Backlog có chủ đích

Các miền như Inertia/Livewire, Folio, Vapor/Cloud, Passport/Fortify chuyên sâu và database/queue provider riêng nên được tách thành package-specific modules khi có nhu cầu thực tế. Không trộn chúng vào core topic chỉ để làm coverage matrix trông đầy đủ.
