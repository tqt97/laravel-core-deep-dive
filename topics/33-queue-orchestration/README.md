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

## Câu hỏi trung tâm

Topic này giải thích durable workflow state and delivery semantics. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó a child job retries after the workflow has already recorded progress. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 33 queue orchestration, evidence cần tạo là the state transition and correlation evidence for 33 queue orchestration. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
