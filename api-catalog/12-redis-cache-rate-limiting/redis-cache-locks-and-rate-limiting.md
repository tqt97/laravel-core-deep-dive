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
