# Console, Scheduling và Process

## Command contract

Command nên có input rõ, `--dry-run` khi có mutation, output có thể đọc bởi người và exit code ổn định cho scheduler/CI. `chunkById` hoặc cursor giúp job lớn resume tốt hơn việc load toàn bộ collection.

## Scheduler nhiều node

`withoutOverlapping()` và `onOneServer()` là coordination primitives phụ thuộc cache driver và lock TTL. Chúng giảm execution trùng nhưng không thay idempotent command; process chết sau side effect trước khi release lock vẫn cần recovery.

## Process và timeout

Process external cần timeout, output giới hạn, signal handling và phân loại exit code. Không đưa secret vào command arguments vì có thể xuất hiện trong process list hoặc log.

Xem thêm [console/scheduling topic](../../topics/16-console-scheduling-observability/README.md) và example tương ứng trước khi dùng trong production.
