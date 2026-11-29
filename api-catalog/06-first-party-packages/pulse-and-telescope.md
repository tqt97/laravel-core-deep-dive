# Pulse và Telescope: observability, sampling và an toàn dữ liệu

> Pulse và Telescope là package cài riêng. Pulse tập trung metrics/aggregates theo thời gian; Telescope lưu entry chi tiết để debug request/job. Hai công cụ bổ trợ nhau, không thay tracing/SLO/alerting hoặc quy trình quản trị log production.

## Chọn công cụ theo câu hỏi vận hành

| Câu hỏi | Pulse | Telescope |
| --- | --- | --- |
| Endpoint/job nào chậm hoặc có tải cao theo thời gian? | Metrics, slow requests/jobs, throughput, usage | Có thể tìm từng request/job, nhưng không phải metrics dashboard tối ưu cho trend lớn |
| Điều gì xảy ra trong một request cụ thể? | Không phải mục tiêu chính | Request, query, log, exception, job, mail, notification, cache và watcher khác |
| Chi phí lưu trữ | Aggregation, sampling, retention/trimming | Entry chi tiết có thể tăng nhanh và lưu payload nhạy cảm |
| Cách vận hành ingest | Database trực tiếp hoặc Redis stream + worker | Ghi entry qua watchers và database storage |

Pulse phù hợp phát hiện “triệu chứng/đường xu hướng”; Telescope giúp điều tra “request nào và entry nào”. Chọn retention, database và sampling trước khi bật rộng.

## Pulse: storage, ingestion và sampling

Pulse first-party storage cần MySQL, MariaDB hoặc PostgreSQL; app dùng database khác có thể cấu hình một DB riêng cho telemetry. Trên high traffic, dùng Redis ingest (Redis 6.2+ và client được hỗ trợ), chạy `pulse:work` dưới process monitor và restart graceful bằng `pulse:restart` khi deploy. Không dùng cùng Redis connection với queue nếu docs/kiến trúc khuyên tách để ingest spikes không tranh tài nguyên queue.

```env
PULSE_DB_CONNECTION=pulse
PULSE_INGEST_DRIVER=redis
PULSE_REDIS_CONNECTION=pulse
```

Sampling giảm volume nhưng dashboard sẽ hiển thị giá trị xấp xỉ (dấu `~`); không dùng sampled data cho billing, compliance count hay alert cần chính xác tuyệt đối. Chọn rate theo volume và metric, đo error bars, và giữ recorder cho exception/security event ở chế độ phù hợp với yêu cầu incident response.

Pulse trimming tự loại entry ngoài dashboard window trong quá trình ingest theo policy cấu hình; xác nhận retention thực tế và disk growth. Nếu capture Pulse lỗi, framework mặc định im lặng để telemetry không làm hỏng app request; gắn `Pulse::handleExceptionsUsing()` để phát operational signal mà không tạo log storm.

## Dashboard phải có authorization rõ

Pulse mặc định giới hạn dashboard ở `local`; production cần định nghĩa `viewPulse` Gate theo admin/ops role. Đừng chỉ ẩn link trong UI hoặc dựa vào VPN: endpoint dashboard trả thông tin về user activity, slow queries, jobs và runtime.

```php
Gate::define('viewPulse', fn (User $user) => $user->isOperationsAdmin());
```

Pulse có thể expose user identity/URL/query/usage tuỳ recorder/card; chỉ thu thập dữ liệu cần cho mục tiêu vận hành. Custom card phải aggregate an toàn, lọc tenant và không đưa raw request payload hoặc secret vào labels.

## Telescope: filter từng entry và cả batch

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
```

Gọi `hideSensitiveRequestDetails()` trong Telescope service provider và rà watcher cho Authorization/cookie, password/reset token, webhook payload, SQL bindings, mail body, notification và job payload. Không bật `DumpWatcher` hoặc capture mọi request trên production nếu không có retention/access/redaction policy phù hợp.

## Dữ liệu, access và retention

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

## Nguồn chính thức

- [Laravel Pulse](https://laravel.com/docs/13.x/pulse)
- [Pulse authorization](https://laravel.com/docs/13.x/pulse#dashboard-authorization)
- [Pulse Redis ingest and sampling](https://laravel.com/docs/13.x/pulse#redis-ingest)
- [Laravel Telescope](https://laravel.com/docs/13.x/telescope)
- [Telescope filtering](https://laravel.com/docs/13.x/telescope#filtering)
- [Telescope dashboard authorization](https://laravel.com/docs/13.x/telescope#dashboard-authorization)
