# Console, Scheduling và Process

## Command contract

Command nên có input rõ, `--dry-run` khi có mutation, output có thể đọc bởi người và exit code ổn định cho scheduler/CI. `chunkById` hoặc cursor giúp job lớn resume tốt hơn việc load toàn bộ collection.

## Scheduler nhiều node

`withoutOverlapping()` và `onOneServer()` là coordination primitives phụ thuộc cache driver và lock TTL. Chúng giảm execution trùng nhưng không thay idempotent command; process chết sau side effect trước khi release lock vẫn cần recovery.

## Process và timeout

Process external cần timeout, output giới hạn, signal handling và phân loại exit code. Không đưa secret vào command arguments vì có thể xuất hiện trong process list hoặc log.

Xem thêm [console/scheduling topic](../../topics/16-console-scheduling-observability/README.md) và example tương ứng trước khi dùng trong production.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by console scheduling process. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the failure boundary of console scheduling process. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của console scheduling process là the state transition and correlation evidence for console scheduling process. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
