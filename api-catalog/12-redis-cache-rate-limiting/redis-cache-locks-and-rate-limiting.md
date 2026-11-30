# Redis, cache locks và rate limiting

## Cache và store

Chọn store rõ ràng bằng `Cache::store()` khi behavior phụ thuộc Redis/database/file. Key cần namespace theo domain/tenant/version; TTL cần thể hiện freshness budget, không chỉ là con số tùy ý.

```php
$cache = Cache::store('redis');
$value = $cache->remember('catalog:v2:tenant:'.$tenantId, 300, fn () => $repository->load());
```

## Lock

`Cache::lock($name, $seconds)` tạo lock có TTL; `block` chờ trong giới hạn. Lock chống một số duplicate work, không thay unique index, transaction hoặc fencing khi critical ownership kéo dài.

## RateLimiter

`RateLimiter::attempt`, `tooManyAttempts`, `increment`, `availableIn` và `clear` cần được dùng với key ổn định. Key thường kết hợp route/action + actor hoặc IP + tenant. Trả `429` kèm `Retry-After`; không lộ policy nội bộ qua key/exception.

```php
$key = 'export:'.$request->user()->getAuthIdentifier();
$ok = RateLimiter::attempt($key, 2, fn () => $exporter->queue($request->validated()));

abort_unless($ok, 429, 'Too many export requests.');
```

## Driver caveat

Atomicity, TTL precision, failover và prefix phụ thuộc store. `Array`/fake giúp test flow nhưng không chứng minh Redis concurrency. Test cần phân biệt limiter store unavailable, lock timeout, cache miss và stale value.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by redis cache locks and rate limiting. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the lock owner dies while another request evaluates the same key. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của redis cache locks and rate limiting là the state transition and correlation evidence for redis cache locks and rate limiting. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
