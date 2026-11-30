# Example: Redis cache, lock và rate limiting

## Mục tiêu

Đo một endpoint report dưới cold miss, 20 request đồng thời, limiter hit và Redis unavailable. So sánh `remember`, atomic lock và rate-limit contract.

## Quy trình

1. Dùng Redis namespace riêng, seed counter để đo số lần rebuild.
2. Chạy baseline `remember()` với nhiều worker; ghi build count, latency và error.
3. Thêm `Cache::lock()` với timeout ngắn; kiểm tra chỉ một rebuild và behavior khi lock timeout.
4. Thêm `RateLimiter::attempt()` theo actor/tenant; kiểm tra `429`, `Retry-After` và reset window.
5. Tắt Redis hoặc làm timeout; xác định endpoint fail closed, fail open hay serve stale theo policy đã chọn.

## Không được suy luận

Một process `artisan serve`, Array store hoặc `Cache::fake()` không chứng minh concurrency/TTL/atomicity của Redis. Ghi Redis version, client, worker count và kết quả thực tế.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by redis rate limiting. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với redis rate limiting, cố ý tạo orphan lock, hot key or store outage. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của redis rate limiting là command trace, owner token and fallback. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
