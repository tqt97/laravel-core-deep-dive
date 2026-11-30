# Upgrade và compatibility checklist

## Trước khi update

Pin PHP/framework/package versions, đọc upgrade guide/release notes, kiểm tra config skeleton, removed/deprecated symbols, middleware/provider lifecycle và driver compatibility. Ghi current behavior bằng contract tests trước khi sửa.

## Trong rollout

Giữ migration expand/backward-compatible, old/new worker payload đọc được, queue retry/visibility đúng và static assets/config artifact đồng bộ. Chạy `config:cache`, `route:cache`, `view:cache`, smoke route, auth, queue, scheduler và critical integration.

## Sau rollout

Theo dõi exception class/status, query/queue latency, failed jobs, deprecation và provider errors. Chỉ cleanup compatibility code/schema sau khi old request/worker đã drain; rollback plan phải đọc được schema/config của release hiện tại.

Changelog hoặc passing Composer không thay thế browser, database, queue, cache và provider evidence.
