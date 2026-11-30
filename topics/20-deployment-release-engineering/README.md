# Deployment và release engineering

## Deploy là bài toán tương thích

Trong rolling deploy, request cũ, request mới, worker cũ, worker mới và schema có thể cùng tồn tại. Migration “chạy được” chưa chứng minh code hai release đọc/ghi được cùng schema.

## Release protocol

```text
observe baseline -> expand schema/config
                -> deploy compatible readers/workers
                -> backfill/reconcile
                -> switch traffic/worker
                -> contract sau khi old version drain
```

Config cache, route/view cache, queue restart, long-lived worker và OPcache đều có lifecycle riêng. `queue:restart` là signal; cần supervisor/container orchestration thực sự quan sát worker đã thoát và lên lại.

## Checklist không được bỏ qua

- rollback code có còn đọc schema mới không?
- job payload cũ có deserialize được không?
- secret/config cache có bị bake vào image sai môi trường không?
- migration lock/replication/backup restore đã có budget chưa?
- health/readiness có phân biệt process sống với dependency sẵn sàng không?

Đọc [zero-downtime migration](../../examples/zero-downtime-migration/README.md) và [rolling deploy example](../../examples/rolling-deploy/README.md) để diễn tập failure thay vì chỉ đọc checklist.

## Câu hỏi trung tâm

Topic này giải thích compatibility window across code, schema and payload. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó rollback starts while old and new schema readers overlap. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 20 deployment release engineering, evidence cần tạo là the state transition and correlation evidence for 20 deployment release engineering. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
