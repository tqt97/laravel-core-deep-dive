# Example: config cache và secret rotation khi deploy

## Mục tiêu

Diễn tập thêm secret mới, rebuild config cache, restart worker/Octane và rollback code mà không log secret hoặc để old/new process đọc config incompatible.

## Quy trình

1. Kiểm tra environment/config source và deploy artifact hiện tại.
2. Thêm secret version mới với overlap current/previous.
3. Build/cache config, boot web/worker mới và kiểm tra chỉ presence/version đã redact.
4. Drain/restart worker, xác minh job payload cũ và request đang chạy.
5. Rollback code rồi revoke secret cũ sau khi old process đã drain.

Không dùng production credential trong bài. Static/runbook chỉ chứng minh protocol; secret manager, process supervisor và cloud runtime cần kiểm tra riêng.
