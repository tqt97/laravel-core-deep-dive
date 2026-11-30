# Queue orchestration: chains, batches và workflows

## Job đơn lẻ không phải workflow

Retry/timeout của một job xử lý một đơn vị công việc. Chain, batch và workflow nhiều bước thêm ordering, fan-out, progress, cancellation, failure callback và partial completion; chúng cần state model riêng.

## Chọn primitive

| Nhu cầu | Primitive | Câu hỏi bắt buộc |
| --- | --- | --- |
| Bước A rồi B | chain | B fail thì bước sau có chạy không? |
| N fan-out + khi hoàn tất | batch | Partial failure/cancel/progress được tính thế nào? |
| Workflow nghiệp vụ dài | state machine/outbox | Resume, compensation và operator replay ở đâu? |

Batch/chain metadata không thay idempotent handler. Job có thể timeout, retry hoặc chạy lại; progress không đồng nghĩa business state đã commit toàn bộ.

## Bài tập

Tạo batch import có progress, allow failures, cancellation và finalization job. Kill worker giữa batch, retry một job và kiểm tra duplicate side effect trong [queue orchestration example](../../examples/queue-batch-orchestration/README.md).
