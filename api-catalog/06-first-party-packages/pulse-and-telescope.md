# Pulse và Telescope: observability, sampling và an toàn dữ liệu

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn công cụ theo câu hỏi vận hành](#chon-cong-cu-theo-cau-hoi-van-hanh)
- [Pulse: storage, ingestion và sampling](#pulse-storage-ingestion-va-sampling)
- [Dashboard phải có authorization rõ](#dashboard-phai-co-authorization-ro)
- [Telescope: filter từng entry và cả batch](#telescope-filter-tung-entry-va-ca-batch)
- [Dữ liệu, access và retention](#du-lieu-access-va-retention)
- [Runbook ngắn](#runbook-ngan)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| Pulse sampling/recorders | Thu thập metric aggregate với volume có kiểm soát | Sampling tạo số liệu xấp xỉ; retention/storage là operational cost |
| Telescope `Telescope::filter()` | Lọc entry trước khi lưu/hiển thị | Không coi filter là redaction duy nhất nếu payload đã nhạy cảm |
| `filterBatch()` | Lọc một nhóm entry theo điều kiện | Cần biết batch semantics và query/storage cost |
| `Telescope::tag()` | Gắn tag để truy vấn entry | Tag phải ổn định, không chứa secret/PII raw |
| `viewTelescope` Gate | Bảo vệ dashboard production | Dashboard lộ operational metadata; cần authz mạnh |

## Chọn công cụ theo câu hỏi vận hành

| Câu hỏi | Pulse | Telescope |
| --- | --- | --- |
| Endpoint/job nào chậm hoặc có tải cao theo thời gian? | Metrics, slow requests/jobs, throughput, usage | Có thể tìm từng request/job, nhưng không phải metrics dashboard tối ưu cho trend lớn |
| Điều gì xảy ra trong một request cụ thể? | Không phải mục tiêu chính | Request, query, log, exception, job, mail, notification, cache và watcher khác |
| Chi phí lưu trữ | Aggregation, sampling, retention/trimming | Entry chi tiết có thể tăng nhanh và lưu payload nhạy cảm |
| Cách vận hành ingest | Database trực tiếp hoặc Redis stream + worker | Ghi entry qua watchers và database storage |

Pulse phù hợp phát hiện “triệu chứng/đường xu hướng”; Telescope giúp điều tra “request nào và entry nào”. Chọn retention, database và sampling trước khi bật rộng.

## Pulse: storage, ingestion và sampling

#### `config/pulse.php` recorder và sampling

```php
// config/pulse.php
'recorders' => [
    SlowJobs::class => ['sample_rate' => 0.1],
],

// Output: volume giảm theo sampling; dashboard là số liệu ước lượng, không phải audit log đầy đủ.
```

**Bản chất.** Pulse first-party storage cần MySQL, MariaDB hoặc PostgreSQL; app dùng database khác có thể cấu hình một DB riêng cho telemetry. Trên high traffic, dùng Redis ingest (Redis 6.2+ và client được hỗ trợ), chạy `pulse:work` dưới process monitor và restart graceful bằng `pulse:restart` khi deploy.

**Khi dùng.** Dùng sampling để kiểm soát ingest/storage cost, nhưng giữ recorder đầy đủ cho signal bảo mật hoặc audit cần exactness. Tách Redis ingest khỏi queue nếu burst telemetry có thể làm nghẽn workload nghiệp vụ.

> [!NOTE]
> Khi kiểm tra, sampled dashboard không được dùng làm audit count; signal security/compliance phải có recorder/retention riêng.

Pulse first-party storage cần MySQL, MariaDB hoặc PostgreSQL; app dùng database khác có thể cấu hình một DB riêng cho telemetry. Trên high traffic, dùng Redis ingest (Redis 6.2+ và client được hỗ trợ), chạy `pulse:work` dưới process monitor và restart graceful bằng `pulse:restart` khi deploy. Không dùng cùng Redis connection với queue nếu docs/kiến trúc khuyên tách để ingest spikes không tranh tài nguyên queue.

```env
PULSE_DB_CONNECTION=pulse
PULSE_INGEST_DRIVER=redis
PULSE_REDIS_CONNECTION=pulse
# Output: Pulse dùng connection `pulse` và Redis ingest riêng; sampling 0.1 giảm volume nhưng dashboard không phải audit count.
```

Sampling giảm volume nhưng dashboard sẽ hiển thị giá trị xấp xỉ (dấu `~`); không dùng sampled data cho billing, compliance count hay alert cần chính xác tuyệt đối. Chọn rate theo volume và metric, đo error bars, và giữ recorder cho exception/security event ở chế độ phù hợp với yêu cầu incident response.

Pulse trimming tự loại entry ngoài dashboard window trong quá trình ingest theo policy cấu hình; xác nhận retention thực tế và disk growth. Nếu capture Pulse lỗi, framework mặc định im lặng để telemetry không làm hỏng app request; gắn `Pulse::handleExceptionsUsing()` để phát operational signal mà không tạo log storm.

## Dashboard phải có authorization rõ

Pulse mặc định giới hạn dashboard ở `local`; production cần định nghĩa `viewPulse` Gate theo admin/ops role. Đừng chỉ ẩn link trong UI hoặc dựa vào VPN: endpoint dashboard trả thông tin về user activity, slow queries, jobs và runtime.

```php
Gate::define('viewPulse', fn (User $user) => $user->isOperationsAdmin());
// Output: chỉ operations admin được qua Gate viewPulse; ẩn link UI không thay authorization.
```

Pulse có thể expose user identity/URL/query/usage tuỳ recorder/card; chỉ thu thập dữ liệu cần cho mục tiêu vận hành. Custom card phải aggregate an toàn, lọc tenant và không đưa raw request payload hoặc secret vào labels.

## Telescope: filter từng entry và cả batch

#### `Telescope::filter()`

```php
Telescope::filter(function (IncomingEntry $entry): bool {
    if (app()->environment('local')) {
        return true;
    }

    return $entry->isReportableException()
        || $entry->isFailedJob()
        || $entry->isSlowQuery()
        || $entry->hasMonitoredTag();
});
// Output: local giữ toàn bộ entry; production chỉ giữ exception, failed job, slow query và monitored tag trước storage.
```

**Bản chất.** `Telescope::filter()` quyết định giữ/bỏ từng `IncomingEntry` trước storage. Nó không phải dashboard authorization và không thay redaction ở watcher/input boundary.

**Khi dùng.** Dùng để giảm entry không có giá trị điều tra trong môi trường production; giữ exception/failed job và signal security theo policy riêng.

> [!NOTE]
> Khi kiểm tra, entry không reportable bị loại trước storage còn exception/failed job cần điều tra vẫn được giữ; filter không phải access control.

#### `filterBatch()`

```php
Telescope::filterBatch(function (Collection $entries): bool {
    return app()->environment('local')
        || $entries->contains(fn (IncomingEntry $entry): bool =>
            $entry->isReportableException()
            || $entry->isFailedJob()
            || $entry->isSlowQuery()
            || $entry->hasMonitoredTag()
        );
});
// Output: cả batch được giữ nếu có signal cần điều tra; health-check batch không có signal bị loại.
```

**Bản chất.** `filterBatch()` quyết định giữ/bỏ cả batch entry của một request/command. Nó khác `Telescope::filter()` ở lifecycle batch và có thể loại nhiều entry cùng lúc.

**Khi dùng.** Dùng khi muốn quyết định theo aggregate request/command, chẳng hạn bỏ health check noise; không dùng để thay quyền truy cập dashboard hoặc redaction.

> [!NOTE]
> Khi kiểm tra, cả batch của request/command bị loại cùng nhau; không dùng để che riêng một entry nhạy cảm mà quên batch metadata.

Telescope mặc định cho phép dashboard trong local; production cần bảo vệ `viewTelescope` Gate và giới hạn watcher/filter. `Telescope::filter()` lọc entry riêng lẻ; `filterBatch()` loại cả nhóm entry của một request/command. Filter tốt để giảm volume, nhưng không thay redaction: dữ liệu nhạy cảm không nên được capture rồi hy vọng filter luôn chạy đúng.

```php
Telescope::filter(function (IncomingEntry $entry): bool {
    if (app()->environment('local')) {
        return true;
    }

    return $entry->isReportableException()
        || $entry->isFailedJob()
        || $entry->isSlowQuery()
        || $entry->hasMonitoredTag();
});
// Output: filter từng entry trước storage; dữ liệu nhạy cảm vẫn phải được redact trước khi watcher capture.
```

Gọi `hideSensitiveRequestDetails()` trong Telescope service provider và rà watcher cho Authorization/cookie, password/reset token, webhook payload, SQL bindings, mail body, notification và job payload. Không bật `DumpWatcher` hoặc capture mọi request trên production nếu không có retention/access/redaction policy phù hợp.

## Dữ liệu, access và retention

#### `Telescope::tag()`

```php
$tags = Telescope::tag(function (IncomingEntry $entry): array {
    $tenantId = $entry->content['tenant_id'] ?? 'unknown';

    return ['tenant:'.$tenantId];
});

// Output: entry có tag ổn định để filter; không đưa raw token/PII vào tag.
```

**Bản chất.** `Telescope::tag()` gắn metadata truy vấn được vào entry. Tag giúp điều tra nhưng không phải access-control filter và không thay redaction trước storage.

**Khi dùng.** Dùng tag có cardinality vừa phải như tenant/request/job class. Tránh tag theo UUID/user input không giới hạn vì làm storage/index phình to.

> [!NOTE]
> Khi kiểm tra, tag có cardinality bounded và không chứa token/PII; tag chỉ hỗ trợ query, không thay redaction hoặc authorization.

- Dashboard access và telemetry data access là hai policy riêng: bảo vệ route, database backup/export và operator role.
- Dùng `Telescope::tag()` cho traceable business IDs không nhạy cảm; tag không phải partition/authorization boundary và có thể làm lộ ID nếu dashboard share rộng.
- Tắt watcher không cần thiết; dùng filter cho noisy event và prune Telescope data theo retention đã định. Rà scheduled prune command cùng backup policy.
- Redact ở nguồn trước khi ghi, tránh PII/secrets trong exception message, SQL comments, log context và custom Pulse entries.
- Tách Pulse DB/Redis ingest khỏi workload app khi cần; theo dõi queue/process `pulse:work`, database growth và Redis memory.
- Giữ một số incident signal có fidelity cao; sampling chỉ cho các metrics phù hợp, còn synthetic checks/error counters/SLO nên nằm ở hệ thống alerting đúng mục tiêu.

## Runbook ngắn

1. Xác định câu hỏi: trend/aggregate dùng Pulse, điều tra entry dùng Telescope.
2. Chọn DB/Redis topology, retention, sampling và worker restart policy.
3. Cấu hình `viewPulse`/`viewTelescope` gates trước production enablement.
4. Redact PII/secret trước capture và giới hạn watcher/card/tag fields.
5. Test dashboard access bằng non-admin, retention/pruning, Redis outage và telemetry DB failure.
6. Alert khi `pulse:work` dừng hoặc telemetry storage phình; đừng để observability gây cạn connection/memory của application.

## Ví dụ trọng tâm

API này minh họa telemetry sampling, retention and dashboard access.

```php
Pulse::record('orders.created', 1);
// Output: metric entry được ingest theo storage/sampling config; dashboard access vẫn cần authorize.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| Pulse | Trend/metric ở volume lớn | Sampling/storage window; không phải audit ledger |
| Telescope | Điều tra request/job/entry cụ thể | Chi tiết hơn nhưng tốn storage và chứa PII risk |
| Filter/tag | Giảm volume hoặc tăng queryability | Không thay redaction hoặc dashboard authorization |

## Lưu ý khi sử dụng

> [!WARNING]
> Pulse cho metrics; Telescope cho request/query/debug entries; sampling và retention ảnh hưởng evidence.

## Tham khảo

- [Laravel Pulse](https://laravel.com/docs/13.x/pulse)
- [Pulse authorization](https://laravel.com/docs/13.x/pulse#dashboard-authorization)
- [Pulse Redis ingest and sampling](https://laravel.com/docs/13.x/pulse#redis-ingest)
- [Laravel Telescope](https://laravel.com/docs/13.x/telescope)
- [Telescope filtering](https://laravel.com/docs/13.x/telescope#filtering)
- [Telescope dashboard authorization](https://laravel.com/docs/13.x/telescope#dashboard-authorization)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
