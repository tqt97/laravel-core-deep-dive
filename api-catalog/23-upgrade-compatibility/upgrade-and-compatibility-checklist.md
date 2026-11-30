# Upgrade và compatibility checklist

## Trước khi update

Pin PHP/framework/package versions, đọc upgrade guide/release notes, kiểm tra config skeleton, removed/deprecated symbols, middleware/provider lifecycle và driver compatibility. Ghi current behavior bằng contract tests trước khi sửa.

## Trong rollout

Giữ migration expand/backward-compatible, old/new worker payload đọc được, queue retry/visibility đúng và static assets/config artifact đồng bộ. Chạy `config:cache`, `route:cache`, `view:cache`, smoke route, auth, queue, scheduler và critical integration.

## Sau rollout

Theo dõi exception class/status, query/queue latency, failed jobs, deprecation và provider errors. Chỉ cleanup compatibility code/schema sau khi old request/worker đã drain; rollback plan phải đọc được schema/config của release hiện tại.

Changelog hoặc passing Composer không thay thế browser, database, queue, cache và provider evidence.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by upgrade and compatibility checklist. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến an old worker consumes a new payload during rolling deployment. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của upgrade and compatibility checklist là the state transition and correlation evidence for upgrade and compatibility checklist. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
