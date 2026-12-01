# Redis, cache locks và rate limiting

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; Redis topology, store atomicity và failover cần kiểm chứng runtime.

> [!IMPORTANT]
> Cache freshness, distributed lock và rate-limit admission là ba contract khác nhau. Không dùng một API để suy luận durability, uniqueness hoặc business completion của API khác.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Cache store và read-through](#cache-store-va-read-through)
- [Distributed lock](#distributed-lock)
- [Rate limiting](#rate-limiting)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `Cache::store()` | Chọn cache backend/connection | Store selection không làm cache thành source of truth |
| `remember()` | Cache hit hoặc tính/ghi khi miss | Stampede, invalidation, stale/fallback value |
| `Cache::lock()` | Tạo lock có owner token và TTL | Crash, TTL expiry, fencing và idempotency |
| `block()` | Chờ lock trong wait budget rồi chạy callback | HTTP latency và lock timeout |
| `RateLimiter::attempt()` | Atomic-ish admission + callback theo quota | Callback retry/side effect và key dimension |
| `tooManyAttempts()` | Đọc quota state | Check riêng tạo race nếu tự increment/action |
| `availableIn()` | Thời gian còn lại trước retry | Precision/store window khác nhau |
| `increment()` | Tăng hit count thủ công | Double-count và race do caller tự phối hợp |
| `clear()` | Reset hit count của một key | Không hủy job hoặc work đã chạy |

## Cache store và read-through

#### `Cache::store()`

```php
$cache = Cache::store('redis');
$value = $cache->get('catalog:v2:tenant:'.$tenantId);
// Output: thao tác get chạy trên Redis store đã chọn; miss trả null/default theo API.
```

**Bản chất.** `Cache::store($name)` chọn backend/connection cho các thao tác tiếp theo. Nó không health-check Redis, không biến value thành durable source of truth và không đảm bảo mọi store có atomicity/TTL precision giống nhau.

**Khi dùng.** Chọn store tường minh khi app có nhiều topology hoặc cần tách cache theo workload. Key nên có domain/tenant/version và freshness budget rõ.

> [!WARNING]
> `Cache::store('redis')` thành công ở config không chứng minh Redis đang available. Define miss/outage behavior và không cache dữ liệu private dưới key thiếu tenant/authorization scope.

#### `remember()`

```php
$value = Cache::store('redis')->remember(
    'catalog:v2:tenant:'.$tenantId,
    now()->addMinutes(5),
    fn () => $repository->loadForTenant($tenantId),
);
// Output: hit trả value đã lưu; miss gọi callback rồi ghi value theo TTL.
```

**Bản chất.** `remember()` là read-through convenience flow: lookup, callback khi miss và put value. Nó không tự giải quyết cache stampede, stale-while-revalidate, invalidation hoặc exception policy.

**Khi dùng.** Dùng cho dữ liệu read-only/read-through có freshness budget và key scope rõ. Callback nên thuần/idempotent, không gửi email hay mutate business state.

> [!IMPORTANT]
> Nhiều worker cùng miss có thể cùng chạy callback. Với computation đắt, dùng lock/coalescing riêng; không cache fallback/error như dữ liệu authoritative nếu caller không phân biệt được.

## Distributed lock

#### `Cache::lock()`

```php
$lock = Cache::lock('orders:'.$orderId, 10);

if ($lock->get()) {
    try {
        $this->rebuildOrder($orderId);
    } finally {
        $lock->release();
    }
} else {
    // Output nhánh contention: không chạy critical section; caller chọn 409/enqueue/retry.
}
// Output: khi acquire, owner token hợp lệ; lock tự hết hạn sau TTL nếu process chết.
```

**Bản chất.** `Cache::lock($name, $seconds)` tạo distributed lock có owner token và TTL. `get()` không chờ; chỉ owner hiện tại mới được release đúng lock.

**Khi dùng.** Dùng để coalesce work hoặc bảo vệ critical section ngắn. TTL phải phản ánh worst-case ownership; work lâu cần fencing/lease strategy hoặc checkpoint.

> [!WARNING]
> Lock không thay unique index, transaction hoặc idempotency. Nếu process chết sau side effect và trước release, lần chạy sau vẫn cần detect/reconcile; TTL hết hạn có thể cho overlap.

#### `block()`

```php
Cache::lock('reports:'.$reportId, 30)->block(5, function () use ($reportId): void {
    $this->generateReport($reportId);
});
// Output: callback chỉ chạy sau khi giành lock; không giành được trong 5 giây thì timeout exception.
```

**Bản chất.** `block($waitSeconds, $callback)` chờ lock trong wait budget rồi chạy callback, khác `get()` trả ngay khi contention.

**Khi dùng.** Dùng khi caller chấp nhận wait ngắn và critical section có thể hoàn tất trong TTL.

> [!NOTE]
> Không đặt wait dài trong HTTP request nếu contention kéo p95/p99. Với work nền, enqueue/retry thường rõ hơn; test timeout exception và callback không chạy khi không acquire.

## Rate limiting

#### `RateLimiter::attempt()`

```php
$key = 'export:tenant:'.$tenantId.':user:'.$userId;
$accepted = RateLimiter::attempt(
    $key,
    2,
    fn () => ExportOrder::dispatch($tenantId, $userId),
);

// Output: true khi admission còn quota và callback được gọi; false khi vượt quota.
```

**Bản chất.** `attempt()` kết hợp quota check với callback admission. Return cho biết callback được phép/chạy theo limiter contract, không phải job đã hoàn tất hoặc export đã thành công.

**Khi dùng.** Key theo actor + action + tenant/IP theo threat model; trả 429 với `Retry-After`/`availableIn()` khi false.

> [!IMPORTANT]
> Client retry hoặc worker retry có thể lặp callback/dispatch. Rate limit không phải deduplication; side effect phải idempotent và queue job phải có duplicate policy.

#### `tooManyAttempts()`

```php
if (RateLimiter::tooManyAttempts($key, 2)) {
    return response()->json(['message' => 'Try later'], 429);
}
// Output: true khi limiter state cho biết quota đã vượt; API này không tự increment.
```

**Bản chất.** `tooManyAttempts()` chỉ đọc trạng thái quota. Dùng check riêng rồi tự action/increment có race window giữa các request cạnh tranh.

**Khi dùng.** Dùng cho custom response/observability khi flow không cần `attempt()` hoặc khi increment thuộc policy riêng.

> [!WARNING]
> Không coi `tooManyAttempts() === false` là reservation slot. Nếu admission phải atomic với callback, ưu tiên `attempt()` và test concurrent requests trên store production.

#### `availableIn()`

```php
$retryAfter = RateLimiter::availableIn($key);
return response()->json(['message' => 'Try later'], 429)
    ->header('Retry-After', (string) $retryAfter);
// Output: số giây limiter ước tính còn chờ trước khi retry được phép.
```

**Bản chất.** `availableIn()` đọc thời gian còn lại của limiter window/key. Đây là retry hint, không phải cam kết chính xác tuyệt đối nếu clock/store/window thay đổi.

**Khi dùng.** Dùng để tạo `Retry-After` và thông tin client; vẫn phải xử lý key đã clear/missing hoặc value âm theo adapter contract.

> [!NOTE]
> Test boundary 0, key missing và nhiều request đồng thời. Không dùng số giây này làm business deadline hoặc lịch đảm bảo.

#### `increment()`

```php
RateLimiter::increment('login:'.$email, decaySeconds: 60);
// Output: hit count của key tăng theo store; caller chịu trách nhiệm quyết định quota/action.
```

**Bản chất.** `increment()` tách ghi hit khỏi admission callback. Nó hữu ích khi chỉ một số nhánh được tính hit, nhưng caller phải tự phối hợp ordering và decay.

**Khi dùng.** Dùng khi policy cần count sau một điều kiện riêng và đã có concurrency model rõ. Nếu cần admission + callback, chọn `attempt()`.

> [!WARNING]
> Không gọi `attempt()` rồi `increment()` cùng key nếu không muốn double-count. Check → action → increment thủ công có race và có thể cho vượt quota.

#### `clear()`

```php
RateLimiter::clear('login:'.$email);
// Output: hit count của đúng key được reset; job/login request đang chạy không bị hủy.
```

**Bản chất.** `clear()` xóa limiter state cho key. Nó không revoke token, cancel queue job, release distributed lock hoặc reset key khác cùng actor.

**Khi dùng.** Dùng sau state transition được authorize, ví dụ login thành công, với namespace key chính xác.

> [!NOTE]
> Audit ai được phép clear và test cross-tenant key collision. Clear nhầm key có thể mở quota cho actor khác nếu namespace không đủ dimension.

## Flow tham khảo

```php
$key = 'orders:export:tenant:'.$tenantId.':user:'.$userId;

if (! RateLimiter::attempt($key, 3, fn () => ExportOrder::dispatch($tenantId, $userId))) {
    return response()->json(['message' => 'Export quota exceeded'], 429)
        ->header('Retry-After', (string) RateLimiter::availableIn($key));
}

return response()->accepted();
// Output: limiter bảo vệ admission; queue job vẫn cần idempotency và failure/reconciliation policy.
```

Flow này không dùng rate limiter như lock. Nếu nhiều job cùng rebuild artifact, thêm lock với ownership/TTL riêng hoặc dùng unique job/business key.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Chọn backend cụ thể | `Cache::store()` | Không phải health check/source of truth |
| Read-through cache | `remember()` | Không tự chống stampede/invalidation |
| Critical section ngắn | `Cache::lock()->get()` | Caller phải xử lý contention ngay |
| Chấp nhận chờ ngắn | `block()` | Wait dài làm tăng request latency |
| Atomic admission + callback | `RateLimiter::attempt()` | Tốt hơn check/increment thủ công |
| Custom quota response | `tooManyAttempts()` + `availableIn()` | Không tự reserve slot |
| Count hit riêng | `increment()` | Dễ race/double-count nếu phối hợp sai |
| Reset quota key | `clear()` | Không hủy work hoặc revoke credential |
| Database uniqueness | Unique index/transaction | Bền vững hơn cache lock cho DB invariant |

## Giới hạn bằng chứng

- **Static evidence:** cache, lock, limiter contract, failure mode và comparison được đối chiếu với rule và Laravel cache docs.
- **Chưa có runtime evidence:** chưa chạy Redis concurrency, TTL precision, failover, lock crash recovery, limiter atomicity hoặc outage fallback.
- **Khi tích hợp:** test nhiều worker/process, clock skew, stale lock, key collision, Redis outage, retry duplicate, unique DB constraint và p95 lock wait.

## Tham khảo

- [Cache Laravel 13](https://laravel.com/docs/13.x/cache)
- [Rate Limiting Laravel 13](https://laravel.com/docs/13.x/rate-limiting)
- [Redis Laravel 13](https://laravel.com/docs/13.x/redis)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
