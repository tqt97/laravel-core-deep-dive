# 05 · Runtime và vận hành

Nhóm API vận hành ứng dụng: lệnh Artisan, kiểm thử, cấu hình/logging, context/process/scheduler và worker dài hạn. Dùng để quan sát và điều phối runtime; không thay metric/SLO, runbook hoặc đánh giá topology production.

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Artisan, testing và concurrency](artisan-testing-and-concurrency.md) | Tạo command và kiểm tra orchestration | command APIs, HTTP/DB assertions, time travel, scoped fakes, `Concurrency`, deferred work |
| [Configuration, Logging và diagnostics](configuration-logging-and-diagnostics.md) | Quản lý cấu hình và điều tra vấn đề | config cache, runtime detection, structured context/redaction, query diagnostics, health probes |
| [Context, Process và Scheduling](context-processes-scheduling.md) | Truyền context, chạy process hoặc lên lịch | context propagation, process timeout, scheduler locks, sub-minute task, deploy interrupt |
| [Octane và Horizon](octane-and-horizon.md) | Vận hành server/worker sống lâu và queue | state leakage, scoped bindings, autoscaling, metrics snapshot và dashboard Gate |

## Cách tra cứu

1. Dùng [Configuration/Logging](configuration-logging-and-diagnostics.md) để thiết lập quan sát và health checks.
2. Dùng [Context/Process/Scheduling](context-processes-scheduling.md) cho tác vụ theo lịch hoặc subprocess có timeout.
3. Trước khi bật [Octane/Horizon](octane-and-horizon.md), kiểm tra state dùng chung giữa request/job và xác định nguồn metric để scale.
4. Dùng [Artisan/testing/concurrency](artisan-testing-and-concurrency.md) để tự động hóa thao tác và xác minh contract.

> Health endpoint chỉ trả lời một phần readiness/liveness. Không đưa secrets/PII vào log/context; worker sống lâu cần được kiểm tra memory, stale state và quy trình restart khi deploy.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
