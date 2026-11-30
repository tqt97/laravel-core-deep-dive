# Content quality matrix

> Matrix này đo chất lượng theo evidence, không đo số lượng chữ. Một bài chỉ được xem là nâng cấp khi có luận điểm riêng, contract, flow, invariant, failure mode và cách verify; static metrics chỉ là triage.

## Quy ước đánh giá

| Status | Ý nghĩa | Điều kiện |
|---|---|---|
| reviewed-static | Baseline đủ dày để review chuyên môn tiếp | nội dung cũ có cấu trúc, code/table và kiểm chứng tĩnh |
| upgraded-wave-1 | Đã thay phần template bằng nội dung riêng theo artifact | có luận điểm đặc thù, failure matrix và proof recipe; chưa runtime-verified |
| usable-deepen | Có hướng dẫn nhưng còn thiếu chiều sâu | cần source map/fixture/edge cases riêng |
| needs-upgrade | Chưa đủ để học chuyên sâu | thiếu contract, failure hoặc evidence |

Runtime evidence được ghi riêng để không nhầm static review với kiểm chứng bằng Laravel application, database, queue worker, browser hay provider thật.

## Definition of upgraded

Bài đạt wave khi trả lời được: API/contract nào, flow nào, invariant nào, failure nào, trade-off nào, source nào và fixture nào chứng minh. Nội dung generic hoặc lặp lại giữa các bài không được tính là nâng cấp.

## Audit summary

| Root | Số artifact | Reviewed static | Upgraded wave 1 | Usable, deepen | Needs upgrade | Runtime evidence |
|---|---:|---:|---:|---:|---:|---|
| topics | 35 | 12 | 23 | 0 | 0 | not-run |
| api-catalog | 68 | 38 | 30 | 0 | 0 | not-run |
| examples | 32 | 0 | 32 | 0 | 0 | not-run |

## Artifact matrix

| Artifact | Role | Words | H2 | Code blocks | Table rows | Static status | Upgrade wave | Runtime evidence |
|---|---|---:|---:|---:|---:|---|---|---|
| [topics/01-php-foundation/README.md](../topics/01-php-foundation/README.md) | concept map | 1429 | 14 | 9 | 8 | reviewed-static | baseline review | not-run |
| [topics/02-request-lifecycle/README.md](../topics/02-request-lifecycle/README.md) | concept map | 1784 | 10 | 3 | 17 | reviewed-static | baseline review | not-run |
| [topics/03-container-providers/README.md](../topics/03-container-providers/README.md) | concept map | 1123 | 9 | 2 | 14 | reviewed-static | baseline review | not-run |
| [topics/04-routing-middleware/README.md](../topics/04-routing-middleware/README.md) | concept map | 1282 | 10 | 2 | 10 | reviewed-static | baseline review | not-run |
| [topics/05-database-eloquent/API_SELECTION.md](../topics/05-database-eloquent/API_SELECTION.md) | concept map | 636 | 4 | 3 | 6 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/05-database-eloquent/README.md](../topics/05-database-eloquent/README.md) | concept map | 2397 | 14 | 4 | 23 | reviewed-static | baseline review | not-run |
| [topics/06-application-systems/README.md](../topics/06-application-systems/README.md) | concept map | 2286 | 13 | 2 | 24 | reviewed-static | baseline review | not-run |
| [topics/07-patterns-architecture/README.md](../topics/07-patterns-architecture/README.md) | concept map | 1615 | 12 | 5 | 23 | reviewed-static | baseline review | not-run |
| [topics/08-operations-performance/README.md](../topics/08-operations-performance/README.md) | concept map | 1475 | 8 | 1 | 14 | reviewed-static | baseline review | not-run |
| [topics/09-testing-strategy/README.md](../topics/09-testing-strategy/README.md) | concept map | 1899 | 12 | 2 | 27 | reviewed-static | baseline review | not-run |
| [topics/10-reliable-workflows/README.md](../topics/10-reliable-workflows/README.md) | concept map | 1903 | 12 | 4 | 24 | reviewed-static | baseline review | not-run |
| [topics/11-api-boundaries/README.md](../topics/11-api-boundaries/README.md) | concept map | 1504 | 10 | 1 | 0 | reviewed-static | baseline review | not-run |
| [topics/12-tenant-isolation/README.md](../topics/12-tenant-isolation/README.md) | concept map | 2716 | 14 | 8 | 33 | reviewed-static | baseline review | not-run |
| [topics/13-authentication-authorization/README.md](../topics/13-authentication-authorization/README.md) | concept map | 465 | 7 | 1 | 12 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/14-queues-events-realtime/README.md](../topics/14-queues-events-realtime/README.md) | concept map | 356 | 8 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/15-filesystem-mail-notifications/README.md](../topics/15-filesystem-mail-notifications/README.md) | concept map | 304 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/16-console-scheduling-observability/README.md](../topics/16-console-scheduling-observability/README.md) | concept map | 261 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/17-http-state-and-frontend/README.md](../topics/17-http-state-and-frontend/README.md) | concept map | 407 | 9 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/18-redis-cache-rate-limiting/README.md](../topics/18-redis-cache-rate-limiting/README.md) | concept map | 345 | 8 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/19-extensibility-and-packages/README.md](../topics/19-extensibility-and-packages/README.md) | concept map | 299 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/20-deployment-release-engineering/README.md](../topics/20-deployment-release-engineering/README.md) | concept map | 294 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/21-local-development-and-tooling/README.md](../topics/21-local-development-and-tooling/README.md) | concept map | 307 | 7 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/22-search-indexing-and-retrieval/README.md](../topics/22-search-indexing-and-retrieval/README.md) | concept map | 283 | 7 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/23-resilience-external-integrations/README.md](../topics/23-resilience-external-integrations/README.md) | concept map | 255 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/24-api-representation-and-contracts/README.md](../topics/24-api-representation-and-contracts/README.md) | concept map | 273 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/25-first-party-auth-and-frontend/README.md](../topics/25-first-party-auth-and-frontend/README.md) | concept map | 283 | 6 | 0 | 7 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/26-advanced-database-access/README.md](../topics/26-advanced-database-access/README.md) | concept map | 271 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/27-configuration-secrets-environments/README.md](../topics/27-configuration-secrets-environments/README.md) | concept map | 297 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/28-performance-capacity-evidence/README.md](../topics/28-performance-capacity-evidence/README.md) | concept map | 276 | 7 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/29-data-lifecycle-maintenance/README.md](../topics/29-data-lifecycle-maintenance/README.md) | concept map | 275 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/30-upgrade-compatibility/README.md](../topics/30-upgrade-compatibility/README.md) | concept map | 251 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/31-security-threat-modeling/README.md](../topics/31-security-threat-modeling/README.md) | concept map | 262 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/32-application-bootstrap-starter-kits/README.md](../topics/32-application-bootstrap-starter-kits/README.md) | concept map | 263 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/33-queue-orchestration/README.md](../topics/33-queue-orchestration/README.md) | concept map | 272 | 6 | 0 | 5 | upgraded-wave-1 | wave-1 complete | not-run |
| [topics/34-events-observers/README.md](../topics/34-events-observers/README.md) | concept map | 259 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/01-eloquent-database/collections-and-streaming.md](../api-catalog/01-eloquent-database/collections-and-streaming.md) | API reference | 1355 | 7 | 5 | 32 | reviewed-static | baseline review | not-run |
| [api-catalog/01-eloquent-database/eloquent-casts-scopes-and-hooks.md](../api-catalog/01-eloquent-database/eloquent-casts-scopes-and-hooks.md) | API reference | 1472 | 10 | 12 | 18 | reviewed-static | baseline review | not-run |
| [api-catalog/01-eloquent-database/eloquent-query-and-write.md](../api-catalog/01-eloquent-database/eloquent-query-and-write.md) | API reference | 4390 | 16 | 28 | 40 | reviewed-static | baseline review | not-run |
| [api-catalog/01-eloquent-database/eloquent-relationships-and-state.md](../api-catalog/01-eloquent-database/eloquent-relationships-and-state.md) | API reference | 2271 | 11 | 15 | 19 | reviewed-static | baseline review | not-run |
| [api-catalog/01-eloquent-database/pagination-and-query-navigation.md](../api-catalog/01-eloquent-database/pagination-and-query-navigation.md) | API reference | 766 | 5 | 4 | 11 | reviewed-static | baseline review | not-run |
| [api-catalog/01-eloquent-database/resources-filesystem-and-db-observability.md](../api-catalog/01-eloquent-database/resources-filesystem-and-db-observability.md) | API reference | 1649 | 5 | 6 | 43 | reviewed-static | baseline review | not-run |
| [api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md](../api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md) | API reference | 1404 | 9 | 7 | 11 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/api-authentication-tokens-jwt-and-passport.md](../api-catalog/02-http-security/api-authentication-tokens-jwt-and-passport.md) | API reference | 2095 | 8 | 5 | 22 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/authentication-session-and-crypto.md](../api-catalog/02-http-security/authentication-session-and-crypto.md) | API reference | 2871 | 11 | 14 | 26 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/authorization-and-routing.md](../api-catalog/02-http-security/authorization-and-routing.md) | API reference | 2221 | 7 | 9 | 34 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/csrf-cors-and-browser-boundaries.md](../api-catalog/02-http-security/csrf-cors-and-browser-boundaries.md) | API reference | 1677 | 7 | 6 | 13 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/exception-reporting-and-rendering.md](../api-catalog/02-http-security/exception-reporting-and-rendering.md) | API reference | 866 | 7 | 4 | 13 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/http-client-and-responses.md](../api-catalog/02-http-security/http-client-and-responses.md) | API reference | 2581 | 9 | 10 | 49 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/security-headers-and-csp.md](../api-catalog/02-http-security/security-headers-and-csp.md) | API reference | 1171 | 7 | 3 | 15 | reviewed-static | baseline review | not-run |
| [api-catalog/02-http-security/validation-and-requests.md](../api-catalog/02-http-security/validation-and-requests.md) | API reference | 2071 | 10 | 9 | 39 | reviewed-static | baseline review | not-run |
| [api-catalog/03-queues-events/broadcasting-and-realtime.md](../api-catalog/03-queues-events/broadcasting-and-realtime.md) | API reference | 1470 | 8 | 8 | 13 | reviewed-static | baseline review | not-run |
| [api-catalog/03-queues-events/events-notifications-mail.md](../api-catalog/03-queues-events/events-notifications-mail.md) | API reference | 1541 | 6 | 8 | 22 | reviewed-static | baseline review | not-run |
| [api-catalog/03-queues-events/queues-and-cache.md](../api-catalog/03-queues-events/queues-and-cache.md) | API reference | 3158 | 8 | 11 | 45 | reviewed-static | baseline review | not-run |
| [api-catalog/04-content-presentation/image-manipulation.md](../api-catalog/04-content-presentation/image-manipulation.md) | API reference | 1064 | 7 | 6 | 14 | reviewed-static | baseline review | not-run |
| [api-catalog/04-content-presentation/localization-and-string-apis.md](../api-catalog/04-content-presentation/localization-and-string-apis.md) | API reference | 1169 | 7 | 9 | 17 | reviewed-static | baseline review | not-run |
| [api-catalog/04-content-presentation/views-blade-and-components.md](../api-catalog/04-content-presentation/views-blade-and-components.md) | API reference | 1328 | 9 | 8 | 14 | reviewed-static | baseline review | not-run |
| [api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md](../api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md) | API reference | 1596 | 7 | 8 | 22 | reviewed-static | baseline review | not-run |
| [api-catalog/05-runtime-operations/configuration-logging-and-diagnostics.md](../api-catalog/05-runtime-operations/configuration-logging-and-diagnostics.md) | API reference | 1155 | 8 | 7 | 14 | reviewed-static | baseline review | not-run |
| [api-catalog/05-runtime-operations/context-processes-scheduling.md](../api-catalog/05-runtime-operations/context-processes-scheduling.md) | API reference | 1049 | 5 | 5 | 18 | reviewed-static | baseline review | not-run |
| [api-catalog/05-runtime-operations/octane-and-horizon.md](../api-catalog/05-runtime-operations/octane-and-horizon.md) | API reference | 877 | 5 | 4 | 13 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/cashier-billing.md](../api-catalog/06-first-party-packages/cashier-billing.md) | API reference | 1203 | 8 | 4 | 6 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/laravel-ai-sdk.md](../api-catalog/06-first-party-packages/laravel-ai-sdk.md) | API reference | 1910 | 12 | 7 | 0 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/laravel-boost-agent-workflows.md](../api-catalog/06-first-party-packages/laravel-boost-agent-workflows.md) | API reference | 992 | 7 | 3 | 7 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/laravel-mcp.md](../api-catalog/06-first-party-packages/laravel-mcp.md) | API reference | 1716 | 9 | 6 | 6 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/mongodb-laravel-integration.md](../api-catalog/06-first-party-packages/mongodb-laravel-integration.md) | API reference | 1109 | 7 | 5 | 5 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/package-development.md](../api-catalog/06-first-party-packages/package-development.md) | API reference | 1071 | 8 | 4 | 11 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/precognition-pennant-scout-sanctum.md](../api-catalog/06-first-party-packages/precognition-pennant-scout-sanctum.md) | API reference | 1619 | 6 | 7 | 10 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/pulse-and-telescope.md](../api-catalog/06-first-party-packages/pulse-and-telescope.md) | API reference | 895 | 7 | 3 | 9 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/reverb-websocket-operations.md](../api-catalog/06-first-party-packages/reverb-websocket-operations.md) | API reference | 1047 | 9 | 4 | 0 | reviewed-static | baseline review | not-run |
| [api-catalog/06-first-party-packages/socialite-oauth.md](../api-catalog/06-first-party-packages/socialite-oauth.md) | API reference | 737 | 6 | 3 | 5 | reviewed-static | baseline review | not-run |
| [api-catalog/07-laravel-13-additions/laravel-13-lesser-known-apis.md](../api-catalog/07-laravel-13-additions/laravel-13-lesser-known-apis.md) | API reference | 1154 | 9 | 10 | 0 | reviewed-static | baseline review | not-run |
| [api-catalog/08-core-runtime-apis/container-providers-and-resolution.md](../api-catalog/08-core-runtime-apis/container-providers-and-resolution.md) | API reference | 1361 | 8 | 8 | 23 | reviewed-static | baseline review | not-run |
| [api-catalog/08-core-runtime-apis/helpers-arr-and-data-access.md](../api-catalog/08-core-runtime-apis/helpers-arr-and-data-access.md) | API reference | 2474 | 15 | 14 | 44 | reviewed-static | baseline review | not-run |
| [api-catalog/09-storage-communication/filesystem-and-temporary-urls.md](../api-catalog/09-storage-communication/filesystem-and-temporary-urls.md) | API reference | 323 | 6 | 1 | 6 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/09-storage-communication/mail-and-notifications.md](../api-catalog/09-storage-communication/mail-and-notifications.md) | API reference | 262 | 5 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/10-testing-developer-tools/console-scheduling-process.md](../api-catalog/10-testing-developer-tools/console-scheduling-process.md) | API reference | 253 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/10-testing-developer-tools/testing-http-database-fakes.md](../api-catalog/10-testing-developer-tools/testing-http-database-fakes.md) | API reference | 260 | 5 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/11-http-state-and-responses/responses-streaming-and-conditional-requests.md](../api-catalog/11-http-state-and-responses/responses-streaming-and-conditional-requests.md) | API reference | 260 | 4 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/11-http-state-and-responses/sessions-cookies-redirects-urls.md](../api-catalog/11-http-state-and-responses/sessions-cookies-redirects-urls.md) | API reference | 297 | 7 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md](../api-catalog/12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md) | API reference | 322 | 7 | 2 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/13-frontend-and-extensibility/package-macros-contracts-and-prompts.md](../api-catalog/13-frontend-and-extensibility/package-macros-contracts-and-prompts.md) | API reference | 298 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/13-frontend-and-extensibility/prompts-and-cli.md](../api-catalog/13-frontend-and-extensibility/prompts-and-cli.md) | API reference | 304 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/13-frontend-and-extensibility/vite-blade-and-frontend-adapters.md](../api-catalog/13-frontend-and-extensibility/vite-blade-and-frontend-adapters.md) | API reference | 268 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/14-local-development-tooling/dusk-and-browser-contracts.md](../api-catalog/14-local-development-tooling/dusk-and-browser-contracts.md) | API reference | 251 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/14-local-development-tooling/sail-pint-tinker-and-envoy.md](../api-catalog/14-local-development-tooling/sail-pint-tinker-and-envoy.md) | API reference | 258 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/14-local-development-tooling/tinker-and-data-inspection.md](../api-catalog/14-local-development-tooling/tinker-and-data-inspection.md) | API reference | 275 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/15-search-indexing/scout-indexing-and-consistency.md](../api-catalog/15-search-indexing/scout-indexing-and-consistency.md) | API reference | 255 | 5 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/16-external-resilience/http-resilience-timeouts-retries.md](../api-catalog/16-external-resilience/http-resilience-timeouts-retries.md) | API reference | 249 | 5 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/16-external-resilience/webhook-signatures-replay-and-reconciliation.md](../api-catalog/16-external-resilience/webhook-signatures-replay-and-reconciliation.md) | API reference | 241 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/17-api-representations/resources-json-api-and-contracts.md](../api-catalog/17-api-representations/resources-json-api-and-contracts.md) | API reference | 289 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/18-first-party-auth-frontend/first-party-auth-and-frontend-adapters.md](../api-catalog/18-first-party-auth-frontend/first-party-auth-and-frontend-adapters.md) | API reference | 307 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/18-first-party-auth-frontend/folio-inertia-livewire.md](../api-catalog/18-first-party-auth-frontend/folio-inertia-livewire.md) | API reference | 220 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/18-first-party-auth-frontend/fortify-and-passport-lifecycle.md](../api-catalog/18-first-party-auth-frontend/fortify-and-passport-lifecycle.md) | API reference | 251 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/19-advanced-database/advanced-query-builder-and-connections.md](../api-catalog/19-advanced-database/advanced-query-builder-and-connections.md) | API reference | 274 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/19-advanced-database/transactions-and-read-replicas.md](../api-catalog/19-advanced-database/transactions-and-read-replicas.md) | API reference | 248 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/20-configuration-secrets/config-cache-and-secret-lifecycle.md](../api-catalog/20-configuration-secrets/config-cache-and-secret-lifecycle.md) | API reference | 287 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/21-performance-capacity/profiling-query-telemetry-and-capacity.md](../api-catalog/21-performance-capacity/profiling-query-telemetry-and-capacity.md) | API reference | 265 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/22-data-lifecycle/retention-pruning-and-maintenance.md](../api-catalog/22-data-lifecycle/retention-pruning-and-maintenance.md) | API reference | 247 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/23-upgrade-compatibility/upgrade-and-compatibility-checklist.md](../api-catalog/23-upgrade-compatibility/upgrade-and-compatibility-checklist.md) | API reference | 258 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/24-security-abuse-controls/threat-model-and-abuse-controls.md](../api-catalog/24-security-abuse-controls/threat-model-and-abuse-controls.md) | API reference | 247 | 4 | 0 | 8 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/25-application-bootstrap/bootstrap-providers-and-starter-kit-boundaries.md](../api-catalog/25-application-bootstrap/bootstrap-providers-and-starter-kit-boundaries.md) | API reference | 245 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/26-queue-orchestration/chains-batches-and-workflow-state.md](../api-catalog/26-queue-orchestration/chains-batches-and-workflow-state.md) | API reference | 258 | 6 | 1 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [api-catalog/27-events-observers/model-events-observers-and-dispatch.md](../api-catalog/27-events-observers/model-events-observers-and-dispatch.md) | API reference | 248 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/abuse-control/README.md](../examples/abuse-control/README.md) | hands-on scenario | 205 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/api-idempotency/README.md](../examples/api-idempotency/README.md) | hands-on scenario | 1477 | 8 | 8 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/api-representation-contract/README.md](../examples/api-representation-contract/README.md) | hands-on scenario | 224 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/architecture-patterns/README.md](../examples/architecture-patterns/README.md) | hands-on scenario | 1145 | 11 | 14 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/browser-contract-testing/README.md](../examples/browser-contract-testing/README.md) | hands-on scenario | 229 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/cache-stampede/README.md](../examples/cache-stampede/README.md) | hands-on scenario | 1250 | 9 | 8 | 6 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/capacity-baseline/README.md](../examples/capacity-baseline/README.md) | hands-on scenario | 214 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/config-cache-deploy/README.md](../examples/config-cache-deploy/README.md) | hands-on scenario | 240 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/container-provider/README.md](../examples/container-provider/README.md) | hands-on scenario | 532 | 6 | 7 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/data-retention-pruning/README.md](../examples/data-retention-pruning/README.md) | hands-on scenario | 213 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/database-concurrency/README.md](../examples/database-concurrency/README.md) | hands-on scenario | 1437 | 12 | 11 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/eloquent-query-performance/README.md](../examples/eloquent-query-performance/README.md) | hands-on scenario | 1282 | 9 | 10 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/event-observer-contract/README.md](../examples/event-observer-contract/README.md) | hands-on scenario | 222 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/external-service-resilience/README.md](../examples/external-service-resilience/README.md) | hands-on scenario | 227 | 6 | 0 | 7 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/first-party-auth-frontend/README.md](../examples/first-party-auth-frontend/README.md) | hands-on scenario | 217 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/http-state-contract/README.md](../examples/http-state-contract/README.md) | hands-on scenario | 313 | 7 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/multi-connection-read-model/README.md](../examples/multi-connection-read-model/README.md) | hands-on scenario | 228 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/outbox-relay/README.md](../examples/outbox-relay/README.md) | hands-on scenario | 2003 | 11 | 10 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/package-testbench/README.md](../examples/package-testbench/README.md) | hands-on scenario | 251 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/production-systems/README.md](../examples/production-systems/README.md) | hands-on scenario | 1067 | 11 | 6 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/queue-batch-orchestration/README.md](../examples/queue-batch-orchestration/README.md) | hands-on scenario | 211 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/redis-rate-limiting/README.md](../examples/redis-rate-limiting/README.md) | hands-on scenario | 260 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/request-lifecycle/README.md](../examples/request-lifecycle/README.md) | hands-on scenario | 1000 | 12 | 4 | 6 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/rolling-deploy/README.md](../examples/rolling-deploy/README.md) | hands-on scenario | 256 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/routing-exception/README.md](../examples/routing-exception/README.md) | hands-on scenario | 716 | 9 | 7 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/search-index-consistency/README.md](../examples/search-index-consistency/README.md) | hands-on scenario | 241 | 6 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/secure-file-uploads/README.md](../examples/secure-file-uploads/README.md) | hands-on scenario | 1340 | 9 | 7 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/starter-kit-bootstrap/README.md](../examples/starter-kit-bootstrap/README.md) | hands-on scenario | 215 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/tenant-isolation/README.md](../examples/tenant-isolation/README.md) | hands-on scenario | 1580 | 12 | 10 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/upgrade-compatibility/README.md](../examples/upgrade-compatibility/README.md) | hands-on scenario | 214 | 5 | 0 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/webhook-security/README.md](../examples/webhook-security/README.md) | hands-on scenario | 1479 | 9 | 7 | 0 | upgraded-wave-1 | wave-1 complete | not-run |
| [examples/zero-downtime-migration/README.md](../examples/zero-downtime-migration/README.md) | hands-on scenario | 1379 | 11 | 6 | 0 | upgraded-wave-1 | wave-1 complete | not-run |

## Next review order

1. Re-review wave 1 theo domain bằng source map và đọc chéo API ↔ topic ↔ example; bài chỉ giữ status khi luận điểm riêng không bị trùng.
2. Bổ sung wave 2 cho các bài còn thiếu executable fixture, version matrix hoặc source citation.
3. Chạy link check, fence check và git diff --check; runtime evidence chỉ đánh dấu khi có app, database, worker hoặc browser fixture thật.

## Evidence boundary

Repo là knowledge repository, không có Laravel application runtime, composer.json, database, queue broker hoặc browser fixture để chạy end-to-end. Matrix xác nhận static content only; mọi hàng runtime vẫn là not-run.
