# Queues, events và realtime: side effect không phải transaction

## Mô hình mental

Một transaction database chỉ bảo vệ dữ liệu trong database. Queue broker, email provider, websocket client và search index là các hệ thống khác. `dispatch()` hay `event()` không tự biến toàn bộ flow thành atomic.

## Ba loại event cần phân biệt

- Domain event: sự kiện nghiệp vụ đã xảy ra, thường cần durable intent.
- Integration message: payload gửi tới hệ thống ngoài, cần version, retry và dedupe.
- UI broadcast: tín hiệu để client refresh/patch state; client phải chịu reconnect và duplicate.

## Delivery semantics

Laravel queue thường đưa người học tới at-least-once reality: timeout, worker crash hoặc visibility timeout có thể làm handler chạy lại. Vì vậy handler cần idempotency key, unique constraint hoặc conditional update. `ShouldBeUnique` là coordination aid, không thay invariant trong database.

## Failure protocol

```text
commit business state + outbox intent
        -> claim bằng lease
        -> publish/retry
        -> consumer dedupe + apply
        -> mark/observe success hoặc dead-letter
```

Realtime không thay persistence. Client có thể mất websocket, nhận event sai thứ tự hoặc reconnect sau khi bỏ lỡ event. Hãy coi broadcast là hint và có cơ chế re-fetch/version check.

## Bài tập

Viết consumer chạy hai lần với cùng message và chứng minh database chỉ có một side effect. Sau đó mô phỏng publish thành công nhưng process crash trước khi mark sent; so sánh queue trực tiếp với [outbox example](../../examples/outbox-relay/README.md).

## Câu hỏi trung tâm

Topic này giải thích durable workflow state and delivery semantics. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó a child job retries after the workflow has already recorded progress. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 14 queues events realtime, evidence cần tạo là the state transition and correlation evidence for 14 queues events realtime. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
