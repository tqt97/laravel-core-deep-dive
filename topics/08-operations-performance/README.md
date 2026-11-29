# Vận hành, bảo mật và hiệu năng Laravel 13

> Ưu tiên Laravel 13.44.1 · PHP 8.3+ · Kiểm tra tài liệu/source ngày 29-11-2026; dùng patch version trong `composer.lock` làm chuẩn triển khai.

> **Phạm vi bài học:** thiết kế rollout tương thích, SLO, capacity, bảo mật và runbook. Tra lệnh/API cụ thể của Horizon, worker, health route và diagnostics trong [API Catalog · Runtime](../../api-catalog/05-runtime-operations/configuration-logging-and-diagnostics.md); xem [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Tư duy vận hành

Đo trước khi tối ưu. Mỗi kết luận gắn với request/job workload, dữ liệu, PHP/opcache, database/driver, cache, queue và môi trường. Một benchmark local không dự báo production nếu khác topology hoặc dữ liệu.

```mermaid
flowchart LR
    R[Request/job] --> O[Observe latency, errors, saturation]
    O --> H{Có SLO/user impact?}
    H -->|Không| B[Thiết lập baseline]
    H -->|Có| T[Trace chậm/lỗi]
    T --> Q[Query plan, queue, cache, external call]
    Q --> C[Thay đổi nhỏ + rollback plan]
    C --> V[Đo lại cùng workload]
    V --> O
```

## Triển khai và cache bootstrap

Trong pipeline deploy: cài dependencies theo lockfile; build assets; chạy migration theo chiến lược an toàn; dựng config/cache theo quy trình release; chuyển traffic; restart worker; kiểm tra health/metrics; giữ rollback path. Các lệnh như `config:cache`, `route:cache`, `event:cache` tối ưu bootstrap và có ảnh hưởng cách `.env`/route discovery được đọc; không cache nhầm secret vào artifact công khai. Đọc docs Laravel 13 cụ thể và lệnh hỗ trợ trong `artisan list` của app.

### Tương thích giữa release khi deploy

Trong rolling deploy, web process, queue worker và scheduler có thể chạy khác phiên bản cùng lúc. Thay đổi schema/payload nên theo hướng **expand → deploy tương thích → migrate dữ liệu → switch → contract**:

| Thành phần | Rủi ro lệch version | Cách rollout |
|---|---|---|
| Database schema | Worker cũ ghi cột đã xóa/code mới đòi cột chưa có | Thêm nullable/default; deploy code tương thích; backfill; xóa ở release sau |
| Queue payload | Worker mới không đọc job cũ hoặc job cũ ghi semantics cũ | Version payload/default; giữ handler tương thích qua queue retention |
| Cache key | Release mới đọc format key khác | Namespace/version key; cho phép miss/rebuild hoặc dual-read có thời hạn |
| Config/secret | Process giữ config cache hoặc credential cũ | Đồng bộ cache/config; restart worker và xác minh process version |

Drain/restart worker không xóa job đang chờ. Định nghĩa cách xử lý job đang chạy, delayed job và rollback sau migration; rollback code không tự đảo destructive DDL hay side effect ngoài hệ thống.

### Checklist nâng cấp lên Laravel 13

- Rà `cache.serializable_classes`: mặc định mới `false` có thể làm cache object hiện hữu không còn unserialize được; ưu tiên payload scalar/array hoặc allowlist class tối thiểu.
- Rà `CACHE_PREFIX`, `REDIS_PREFIX` và `SESSION_COOKIE`: default naming đổi so với Laravel 12, ảnh hưởng cache continuity, session/cookie hiện có và rollout nhiều release.
- Nếu tự triển khai cache store, bổ sung contract `touch` rồi kiểm tra hành vi TTL của driver.
- Rà lại CSRF migration sang `PreventRequestForgery`; kiểm tra browser origin headers, TLS termination/proxy, webhook exclusions và chế độ origin-only.

Xem [Laravel 13 upgrade guide](https://laravel.com/docs/13.x/upgrade) và [API catalog các thay đổi 13.x](../../api-catalog/QUICK_REFERENCE.md).

Schema thay đổi theo expand-migrate-contract: thêm cột nullable/compatible → deploy code đọc/ghi tương thích → backfill theo chunk → chuyển đọc → xóa cột cũ ở release sau. Migration phá hủy trong lúc worker/request cũ còn chạy có thể gây lỗi. Không chạy migration hai lần đồng thời nếu deployment pipeline không bảo đảm single runner.

Queue worker là process dài hạn và giữ code/config đã boot. Sau deploy, restart worker để tải code mới; cấu hình graceful shutdown, timeout job < visibility/retry timeout của backend tương ứng, và memory limit/`--max-jobs` phù hợp. Worker bị timeout có thể khiến job được giao lại; handler phải idempotent.

Recycle worker theo peak memory và container limit; ngưỡng worker không phải memory isolation cho từng job. Quy tắc deploy/restart và các API worker/dev command cụ thể được tra trong [Runtime API catalog](../../api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md).

## Hiệu năng: đo và tìm nút thắt

### HTTP và PHP

- Đo p50/p95/p99 và error rate theo route; tách cold start, PHP, database và external dependency.
- Bật OPcache và production PHP settings phù hợp; kiểm tra Composer autoload optimization và Laravel config/route/event/view cache theo pipeline.
- Tránh tạo collection cực lớn; paginate/stream; giới hạn cột và eager load relation thực sự dùng.

### Database

- Ghi query count, latency, bindings an toàn và connection; tìm N+1 trước khi thêm cache.
- `EXPLAIN`/query plan trên dữ liệu gần production, xem cardinality/index/selectivity; composite index theo pattern filter/order thật.
- Tránh index thừa làm tăng chi phí ghi. Đo lock wait/deadlock và transaction duration.
- Read/write splitting có consistency lag; lần đọc ngay sau ghi có thể cần sticky/primary read theo cấu hình.

### Queue và cache

- Theo dõi queue age/wait, runtime, throughput, retries, failed jobs, worker saturation và dead-letter policy.
- Điều chỉnh worker count theo CPU/memory, concurrency của downstream, timeout và backend; số worker lớn hơn không luôn tăng throughput.
- Chọn autoscaling theo SLO: ưu tiên latency/độ công bằng giữa queue hay throughput tổng. So sánh queue age, throughput và saturation sau rollout; chi tiết Horizon strategy ở [API catalog](../../api-catalog/05-runtime-operations/octane-and-horizon.md).
- Cache hit ratio, miss latency, invalidation và stampede quan trọng hơn chỉ có TTL. Cache lock cần shared atomic store nếu nhiều node.

## Bảo mật theo lớp

- Authentication: password hashing, rate limits/lockout, session rotation, cookie flags, CSRF và token expiry/revocation.
- Authorization: policy/Gate theo user-resource-action; scoping tenant/owner ở query; test truy cập chéo tenant.
- Input/output: validation, mass assignment, output escaping, parameter binding; identifiers/raw SQL chỉ từ whitelist.
- Secrets: inject từ secret manager/environment; hạn chế log, error page, debug endpoints và build artifacts.
- Upload: validate content, quota, server-generated path, private disk và short-lived URLs.
- Dependencies: update Composer dependencies, audit advisories, lockfile review, provenance.
- Abuse: rate limit theo user/IP/route, size/timeouts, pagination caps và downstream budgets.

Checklist OWASP không thay threat model. Đánh giá quyền theo hành động/tài sản thực tế; log audit có retention và quyền truy cập riêng.

## Khả năng quan sát và ứng phó sự cố

Log có correlation/request/job ID; trace request→DB→queue→external service nếu tracing được cấu hình; metrics cho latency/errors/saturation/business outcomes. Thiết lập alert gắn runbook và owner. Kiểm tra backup restore, queue redrive, deploy rollback, key rotation và database failover theo lịch; backup chưa restore thử không phải evidence phục hồi.

Tách readiness (đủ điều kiện nhận traffic) khỏi liveness (process còn chạy); DB down không nhất thiết có nghĩa phải restart PHP process. Chỉ probe dependency thiết yếu với timeout ngắn, không tiết lộ topology/secret; chi tiết health route và event hook ở [Runtime diagnostics catalog](../../api-catalog/05-runtime-operations/configuration-logging-and-diagnostics.md).

## Lab

Thực hành queue retry, idempotent handler và after-commit trong [production systems lab](../../examples/labs/production-systems/README.md). Thực hành DB contention tại [database concurrency lab](../../examples/labs/database-concurrency/README.md). Ghi baseline/đo lại trong tài liệu của môi trường thật; repo này không có runtime benchmark.

## Bản đồ mã nguồn và tài liệu Laravel 13

| Chủ đề | Điểm tra cứu | Tài liệu |
|---|---|---|
| Queue worker | `Illuminate\Queue\Worker` | [Queues](https://laravel.com/docs/13.x/queues) |
| Scheduler mutex | `Illuminate\Console\Scheduling\Event` / mutex | [Scheduling](https://laravel.com/docs/13.x/scheduling) |
| Cache store/lock | `Illuminate\Cache\Repository` / lock implementation | [Cache](https://laravel.com/docs/13.x/cache) |
| Logging channels | `Illuminate\Log\LogManager` | [Logging](https://laravel.com/docs/13.x/logging) |
| Deploy bootstrap | artisan commands/configured bootstrap | [Deployment](https://laravel.com/docs/13.x/deployment) |
| Security | guards, policies, validation, CSRF, encryption | [Authentication](https://laravel.com/docs/13.x/authentication) · [Authorization](https://laravel.com/docs/13.x/authorization) · [CSRF](https://laravel.com/docs/13.x/csrf) · [Encryption](https://laravel.com/docs/13.x/encryption) · [Hashing](https://laravel.com/docs/13.x/hashing) |

Triển khai nên xem thêm [Laravel deployment](https://laravel.com/docs/13.x/deployment), [queue workers](https://laravel.com/docs/13.x/queues#running-the-queue-worker) và [database migrations](https://laravel.com/docs/13.x/migrations); các lệnh restart/maintenance tùy nền tảng phải được kiểm tra trên môi trường thực tế.

## Câu hỏi tự kiểm tra

1. Chỉ số nào chỉ ra người dùng bị ảnh hưởng? Có baseline trước tối ưu không?
2. Deploy migration có giữ tương thích với request và worker của release trước không?
3. Job chạy lại sau timeout có ghi trùng hoặc gửi thông báo trùng không?
4. Bạn khôi phục được backup nào gần đây nhất, mất dữ liệu tối đa bao lâu?
5. Policy và query scope cùng ngăn truy cập chéo tenant chưa?
