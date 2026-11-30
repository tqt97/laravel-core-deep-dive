# Redis, cache và rate limiting

## Cache không phải database

Cache là một bản sao có thể mất, cũ hoặc bị invalidate sai. Thiết kế phải nói rõ key ownership, TTL, stale policy, serialization, stampede behavior và cách phục hồi khi store unavailable.

## Redis primitives

Redis thường đứng sau cache, atomic lock, queue, limiter và pub/sub. Cùng là Redis nhưng mỗi use case có durability, key namespace, timeout và failure expectation khác nhau. Không dùng một connection/prefix chung mà không có ownership rõ.

## Rate limit

Rate limiting bảo vệ capacity hoặc abuse boundary; nó không thay authentication/authorization. Cần định nghĩa key theo actor/IP/route/tenant, window, burst, response `Retry-After`, proxy trust và behavior khi limiter store lỗi.

## Những invariant quan trọng

- Check-and-increment phải atomic; tránh `tooManyAttempts()` rồi `increment()` rời rạc nếu race làm sai quota.
- Lock có owner/token/TTL và phải xử lý crash; lock không thay unique constraint.
- Cache invalidation phải gắn với thay đổi canonical state, không dựa vào “nhớ gọi forget” ở mọi caller.
- Fallback stale phải có giới hạn tuổi và metric để không che outage vô hạn.

## Bài tập

Đo cùng một endpoint dưới cold cache, concurrent miss, limiter hit và Redis unavailable. So sánh `remember`, lock, stale-while-revalidate và limiter; xem [Redis/cache API](../../api-catalog/12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md) và [Redis example](../../examples/redis-rate-limiting/README.md).

## Câu hỏi trung tâm

Topic này giải thích atomic coordination and freshness budget. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó the lock owner dies while another request evaluates the same key. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 18 redis cache rate limiting, evidence cần tạo là the state transition and correlation evidence for 18 redis cache rate limiting. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
