# Ma trận chất lượng API Catalog

> Matrix này phân biệt mức đã review thủ công từng API với mức mới chỉ có API cards bước một. Không đánh dấu đạt chỉ vì bài có thêm một ví dụ tổng quát.

## Trạng thái

| Trạng thái | Ý nghĩa |
| --- | --- |
| api-level-wave-2 | Đã review thủ công từng API theo template chuyên sâu | mỗi API có code/output/diễn giải/boundary/trade-off/cảnh báo riêng |
| api-card-wave-1 | Đã tách API cards bước một từ các API xuất hiện trong section/code hiện có | cần editorial review để bổ sung edge cases và trade-off riêng từng API |
| needs-api-level-upgrade | Chưa đạt review thủ công từng API | backlog không được xem là đã hoàn thành |

## Tổng quan audit

| Chỉ số | Số bài |
| --- | ---: |
| Tổng số bài | 68 |
| Đã review thủ công API-level | 33 |
| Đã có API cards wave 1 | 42 |
| Còn cần review thủ công | 28 |

## Artifact matrix

| Artifact | Words | H2 | API headings (H3/H4) | Status |
| --- | ---: | ---: | ---: | --- |
| [api-catalog/01-eloquent-database/collections-and-streaming.md](../api-catalog/01-eloquent-database/collections-and-streaming.md) | 5363 | 12 | 33 | api-level-wave-2 |
| [api-catalog/01-eloquent-database/eloquent-casts-scopes-and-hooks.md](../api-catalog/01-eloquent-database/eloquent-casts-scopes-and-hooks.md) | 3022 | 13 | 23 | api-level-wave-2 |
| [api-catalog/01-eloquent-database/eloquent-query-and-write.md](../api-catalog/01-eloquent-database/eloquent-query-and-write.md) | 10234 | 21 | 60 | api-level-wave-2 |
| [api-catalog/01-eloquent-database/eloquent-relationships-and-state.md](../api-catalog/01-eloquent-database/eloquent-relationships-and-state.md) | 5364 | 16 | 29 | api-level-wave-2 |
| [api-catalog/01-eloquent-database/pagination-and-query-navigation.md](../api-catalog/01-eloquent-database/pagination-and-query-navigation.md) | 2462 | 10 | 12 | api-level-wave-2 |
| [api-catalog/01-eloquent-database/resources-filesystem-and-db-observability.md](../api-catalog/01-eloquent-database/resources-filesystem-and-db-observability.md) | 4800 | 10 | 27 | api-level-wave-2 |
| [api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md](../api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md) | 3354 | 14 | 16 | api-level-wave-2 |
| [api-catalog/02-http-security/api-authentication-tokens-jwt-and-passport.md](../api-catalog/02-http-security/api-authentication-tokens-jwt-and-passport.md) | 3805 | 13 | 6 | api-level-wave-2 |
| [api-catalog/02-http-security/authentication-session-and-crypto.md](../api-catalog/02-http-security/authentication-session-and-crypto.md) | 4454 | 16 | 8 | api-level-wave-2 |
| [api-catalog/02-http-security/authorization-and-routing.md](../api-catalog/02-http-security/authorization-and-routing.md) | 6511 | 12 | 27 | api-level-wave-2 |
| [api-catalog/02-http-security/csrf-cors-and-browser-boundaries.md](../api-catalog/02-http-security/csrf-cors-and-browser-boundaries.md) | 3010 | 12 | 4 | api-level-wave-2 |
| [api-catalog/02-http-security/exception-reporting-and-rendering.md](../api-catalog/02-http-security/exception-reporting-and-rendering.md) | 2279 | 12 | 7 | api-level-wave-2 |
| [api-catalog/02-http-security/http-client-and-responses.md](../api-catalog/02-http-security/http-client-and-responses.md) | 8154 | 15 | 46 | api-level-wave-2 |
| [api-catalog/02-http-security/security-headers-and-csp.md](../api-catalog/02-http-security/security-headers-and-csp.md) | 2511 | 12 | 6 | api-level-wave-2 |
| [api-catalog/02-http-security/validation-and-requests.md](../api-catalog/02-http-security/validation-and-requests.md) | 5780 | 15 | 20 | api-level-wave-2 |
| [api-catalog/03-queues-events/broadcasting-and-realtime.md](../api-catalog/03-queues-events/broadcasting-and-realtime.md) | 3944 | 13 | 17 | api-level-wave-2 |
| [api-catalog/03-queues-events/events-notifications-mail.md](../api-catalog/03-queues-events/events-notifications-mail.md) | 6293 | 11 | 38 | api-level-wave-2 |
| [api-catalog/03-queues-events/queues-and-cache.md](../api-catalog/03-queues-events/queues-and-cache.md) | 10377 | 13 | 51 | api-level-wave-2 |
| [api-catalog/04-content-presentation/image-manipulation.md](../api-catalog/04-content-presentation/image-manipulation.md) | 5611 | 12 | 29 | api-level-wave-2 |
| [api-catalog/04-content-presentation/localization-and-string-apis.md](../api-catalog/04-content-presentation/localization-and-string-apis.md) | 3683 | 12 | 17 | api-level-wave-2 |
| [api-catalog/04-content-presentation/views-blade-and-components.md](../api-catalog/04-content-presentation/views-blade-and-components.md) | 4847 | 14 | 24 | api-level-wave-2 |
| [api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md](../api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md) | 4022 | 12 | 18 | api-level-wave-2 |
| [api-catalog/05-runtime-operations/configuration-logging-and-diagnostics.md](../api-catalog/05-runtime-operations/configuration-logging-and-diagnostics.md) | 2631 | 13 | 8 | api-level-wave-2 |
| [api-catalog/05-runtime-operations/context-processes-scheduling.md](../api-catalog/05-runtime-operations/context-processes-scheduling.md) | 2655 | 10 | 9 | api-level-wave-2 |
| [api-catalog/05-runtime-operations/octane-and-horizon.md](../api-catalog/05-runtime-operations/octane-and-horizon.md) | 2245 | 10 | 7 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/cashier-billing.md](../api-catalog/06-first-party-packages/cashier-billing.md) | 2047 | 13 | 4 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/laravel-ai-sdk.md](../api-catalog/06-first-party-packages/laravel-ai-sdk.md) | 3016 | 17 | 7 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/laravel-boost-agent-workflows.md](../api-catalog/06-first-party-packages/laravel-boost-agent-workflows.md) | 1844 | 12 | 5 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/laravel-mcp.md](../api-catalog/06-first-party-packages/laravel-mcp.md) | 2516 | 14 | 4 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/mongodb-laravel-integration.md](../api-catalog/06-first-party-packages/mongodb-laravel-integration.md) | 1755 | 12 | 3 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/package-development.md](../api-catalog/06-first-party-packages/package-development.md) | 2187 | 13 | 11 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/precognition-pennant-scout-sanctum.md](../api-catalog/06-first-party-packages/precognition-pennant-scout-sanctum.md) | 2624 | 11 | 5 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/pulse-and-telescope.md](../api-catalog/06-first-party-packages/pulse-and-telescope.md) | 1755 | 12 | 4 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/reverb-websocket-operations.md](../api-catalog/06-first-party-packages/reverb-websocket-operations.md) | 1993 | 14 | 6 | api-level-wave-2 |
| [api-catalog/06-first-party-packages/socialite-oauth.md](../api-catalog/06-first-party-packages/socialite-oauth.md) | 1567 | 11 | 4 | api-level-wave-2 |
| [api-catalog/07-laravel-13-additions/laravel-13-lesser-known-apis.md](../api-catalog/07-laravel-13-additions/laravel-13-lesser-known-apis.md) | 4199 | 11 | 24 | api-level-wave-2 |
| [api-catalog/08-core-runtime-apis/container-providers-and-resolution.md](../api-catalog/08-core-runtime-apis/container-providers-and-resolution.md) | 2699 | 10 | 17 | api-level-wave-2 |
| [api-catalog/08-core-runtime-apis/helpers-arr-and-data-access.md](../api-catalog/08-core-runtime-apis/helpers-arr-and-data-access.md) | 2558 | 12 | 19 | api-level-wave-2 |
| [api-catalog/09-storage-communication/filesystem-and-temporary-urls.md](../api-catalog/09-storage-communication/filesystem-and-temporary-urls.md) | 1449 | 9 | 8 | api-level-wave-2 |
| [api-catalog/09-storage-communication/mail-and-notifications.md](../api-catalog/09-storage-communication/mail-and-notifications.md) | 1510 | 9 | 10 | api-level-wave-2 |
| [api-catalog/10-testing-developer-tools/console-scheduling-process.md](../api-catalog/10-testing-developer-tools/console-scheduling-process.md) | 1186 | 8 | 6 | api-level-wave-2 |
| [api-catalog/10-testing-developer-tools/testing-http-database-fakes.md](../api-catalog/10-testing-developer-tools/testing-http-database-fakes.md) | 1311 | 8 | 8 | api-level-wave-2 |
| [api-catalog/11-http-state-and-responses/responses-streaming-and-conditional-requests.md](../api-catalog/11-http-state-and-responses/responses-streaming-and-conditional-requests.md) | 1201 | 9 | 6 | api-level-wave-2 |
| [api-catalog/11-http-state-and-responses/sessions-cookies-redirects-urls.md](../api-catalog/11-http-state-and-responses/sessions-cookies-redirects-urls.md) | 1366 | 10 | 8 | api-level-wave-2 |
| [api-catalog/12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md](../api-catalog/12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md) | 1583 | 9 | 9 | api-level-wave-2 |
| [api-catalog/13-frontend-and-extensibility/package-macros-contracts-and-prompts.md](../api-catalog/13-frontend-and-extensibility/package-macros-contracts-and-prompts.md) | 1009 | 9 | 5 | api-level-wave-2 |
| [api-catalog/13-frontend-and-extensibility/prompts-and-cli.md](../api-catalog/13-frontend-and-extensibility/prompts-and-cli.md) | 1133 | 9 | 6 | api-level-wave-2 |
| [api-catalog/13-frontend-and-extensibility/vite-blade-and-frontend-adapters.md](../api-catalog/13-frontend-and-extensibility/vite-blade-and-frontend-adapters.md) | 889 | 9 | 4 | api-level-wave-2 |
| [api-catalog/14-local-development-tooling/dusk-and-browser-contracts.md](../api-catalog/14-local-development-tooling/dusk-and-browser-contracts.md) | 879 | 8 | 5 | api-level-wave-2 |
| [api-catalog/14-local-development-tooling/sail-pint-tinker-and-envoy.md](../api-catalog/14-local-development-tooling/sail-pint-tinker-and-envoy.md) | 893 | 9 | 5 | api-level-wave-2 |
| [api-catalog/14-local-development-tooling/tinker-and-data-inspection.md](../api-catalog/14-local-development-tooling/tinker-and-data-inspection.md) | 903 | 8 | 4 | api-level-wave-2 |
| [api-catalog/15-search-indexing/scout-indexing-and-consistency.md](../api-catalog/15-search-indexing/scout-indexing-and-consistency.md) | 1619 | 9 | 10 | api-level-wave-2 |
| [api-catalog/16-external-resilience/http-resilience-timeouts-retries.md](../api-catalog/16-external-resilience/http-resilience-timeouts-retries.md) | 1961 | 10 | 8 | api-level-wave-2 |
| [api-catalog/16-external-resilience/webhook-signatures-replay-and-reconciliation.md](../api-catalog/16-external-resilience/webhook-signatures-replay-and-reconciliation.md) | 1866 | 11 | 8 | api-level-wave-2 |
| [api-catalog/17-api-representations/resources-json-api-and-contracts.md](../api-catalog/17-api-representations/resources-json-api-and-contracts.md) | 2387 | 11 | 10 | api-level-wave-2 |
| [api-catalog/18-first-party-auth-frontend/first-party-auth-and-frontend-adapters.md](../api-catalog/18-first-party-auth-frontend/first-party-auth-and-frontend-adapters.md) | 1890 | 10 | 9 | api-level-wave-2 |
| [api-catalog/18-first-party-auth-frontend/folio-inertia-livewire.md](../api-catalog/18-first-party-auth-frontend/folio-inertia-livewire.md) | 1701 | 10 | 8 | api-level-wave-2 |
| [api-catalog/18-first-party-auth-frontend/fortify-and-passport-lifecycle.md](../api-catalog/18-first-party-auth-frontend/fortify-and-passport-lifecycle.md) | 1659 | 8 | 8 | api-level-wave-2 |
| [api-catalog/19-advanced-database/advanced-query-builder-and-connections.md](../api-catalog/19-advanced-database/advanced-query-builder-and-connections.md) | 2153 | 10 | 10 | api-level-wave-2 |
| [api-catalog/19-advanced-database/transactions-and-read-replicas.md](../api-catalog/19-advanced-database/transactions-and-read-replicas.md) | 2386 | 11 | 11 | api-level-wave-2 |
| [api-catalog/20-configuration-secrets/config-cache-and-secret-lifecycle.md](../api-catalog/20-configuration-secrets/config-cache-and-secret-lifecycle.md) | 2712 | 10 | 11 | api-level-wave-2 |
| [api-catalog/21-performance-capacity/profiling-query-telemetry-and-capacity.md](../api-catalog/21-performance-capacity/profiling-query-telemetry-and-capacity.md) | 1982 | 11 | 8 | api-level-wave-2 |
| [api-catalog/22-data-lifecycle/retention-pruning-and-maintenance.md](../api-catalog/22-data-lifecycle/retention-pruning-and-maintenance.md) | 2218 | 10 | 10 | api-level-wave-2 |
| [api-catalog/23-upgrade-compatibility/upgrade-and-compatibility-checklist.md](../api-catalog/23-upgrade-compatibility/upgrade-and-compatibility-checklist.md) | 1851 | 10 | 9 | api-level-wave-2 |
| [api-catalog/24-security-abuse-controls/threat-model-and-abuse-controls.md](../api-catalog/24-security-abuse-controls/threat-model-and-abuse-controls.md) | 2084 | 10 | 10 | api-level-wave-2 |
| [api-catalog/25-application-bootstrap/bootstrap-providers-and-starter-kit-boundaries.md](../api-catalog/25-application-bootstrap/bootstrap-providers-and-starter-kit-boundaries.md) | 1932 | 11 | 9 | api-level-wave-2 |
| [api-catalog/26-queue-orchestration/chains-batches-and-workflow-state.md](../api-catalog/26-queue-orchestration/chains-batches-and-workflow-state.md) | 2159 | 10 | 11 | api-level-wave-2 |
| [api-catalog/27-events-observers/model-events-observers-and-dispatch.md](../api-catalog/27-events-observers/model-events-observers-and-dispatch.md) | 2933 | 10 | 15 | api-level-wave-2 |

## Template bắt buộc cho từng API

1. Heading dạng `###` + tên API + `` ` ``.
2. Code sample có input/context và comment `// Kết quả mong đợi:` hoặc output minh họa.
3. Diễn giải bản chất: input/output, lifecycle, side effect, boundary và invariant.
4. Khi nào dùng, khi nào không dùng, ưu/nhược điểm, API tương đồng và khác biệt.
5. Cảnh báo dùng `> [!NOTE]`, `> [!IMPORTANT]` hoặc `> [!WARNING]`.
6. Runtime evidence chỉ đánh dấu khi ví dụ đã chạy trong app/DB/queue/browser thật.
