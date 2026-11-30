# Events, observers và domain side effects

## Event không phải transaction

Event dispatch thông báo một điều đã xảy ra hoặc yêu cầu listener xử lý. Model observer là hook quanh lifecycle Eloquent; cả hai có thể tạo side effect ẩn nếu không ghi rõ thứ tự, transaction boundary và failure behavior.

## Quy tắc thiết kế

- Domain invariant quan trọng nên nằm trong use case/database constraint, không chỉ observer.
- Side effect ngoài DB cần after-commit/outbox/idempotency.
- Event payload phải versioned và nhỏ; listener không nên query toàn graph tùy ý.
- Suppress/quiet events phải có lý do vì có thể bỏ audit/cache/index side effects.

## Bài tập

So sánh model `created/updated/deleted`, observer, explicit domain event và queued listener; kiểm tra rollback, nested save, mass update và duplicate delivery trong [event observer example](../../examples/event-observer-contract/README.md).

## Câu hỏi trung tâm

Topic này giải thích event timing and side-effect ownership. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó a model is changed through a path that bypasses the expected observer/event. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 34 events observers, evidence cần tạo là the state transition and correlation evidence for 34 events observers. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
