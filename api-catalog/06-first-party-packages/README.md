# 06 · First-party packages và tích hợp hệ sinh thái

Nhóm bài về package Laravel và tích hợp phổ biến. API, khả năng và support policy có thể thay đổi độc lập với framework; luôn đối chiếu package version đã khóa trong `composer.lock` và tài liệu chính thức tương ứng.

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Laravel AI SDK](laravel-ai-sdk.md) | Tích hợp model/provider và xây agent | tools, approval, MCP/file tools, conversation recovery, structured output, embeddings, failover |
| [Precognition, Pennant, Scout và Sanctum](precognition-pennant-scout-sanctum.md) | Client validation, feature flags, search và SPA auth | live validation, flag lifecycle, cookie/CSRF, token expiry, indexing và semantic search |
| [Socialite và OAuth](socialite-oauth.md) | Đăng nhập/kết nối identity provider | state/callback, account linking, scope và token lifecycle |
| [Laravel MCP](laravel-mcp.md) | Expose tools/resources/prompts hoặc gọi MCP server | authorization, OAuth/Sanctum, MCP Apps và vận hành |
| [Cashier và billing](cashier-billing.md) | Subscription và thanh toán | checkout allowlist, entitlement projection, webhook reconciliation, proration, SCA |
| [Pulse và Telescope](pulse-and-telescope.md) | Thu thập metrics và request/query entries | sampling/retention, Redis ingest, dashboard authorization, filtering/redaction |
| [Laravel Reverb](reverb-websocket-operations.md) | WebSocket realtime | origin/channel security, proxy/TLS, capacity, Redis Pub/Sub và reconnect |
| [MongoDB Laravel Integration](mongodb-laravel-integration.md) | Dùng MongoDB với Laravel | document modeling, relation, aggregation/index, vector search và transaction topology |
| [Laravel Boost cho agent workflows](laravel-boost-agent-workflows.md) | Cung cấp context và công cụ cho coding agent | guidelines/skills, version-aware docs, MCP tools, update và quyền truy cập |
| [Laravel Package Development](package-development.md) | Phát triển package tái sử dụng | provider/discovery, publish resources, `optimizes()`/`reloads()`, Testbench và release |

## Trước khi áp dụng

- Xác nhận package đang được bảo trì, tương thích PHP/Laravel và license phù hợp dự án.
- Tách cấu hình provider/secret khỏi source; giới hạn quyền dashboard, MCP tools và agent theo nguyên tắc tối thiểu.
- Webhook, payment, search index và broadcast thường eventual consistent; thiết kế reconciliation, retry và idempotency.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
