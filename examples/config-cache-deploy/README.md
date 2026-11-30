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

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by config cache deploy. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với config cache deploy, cố ý tạo stampede, stale value or invalidation race. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của config cache deploy là parallel miss timeline, TTL and origin load. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
