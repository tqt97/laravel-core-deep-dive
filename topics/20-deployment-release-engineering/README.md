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
