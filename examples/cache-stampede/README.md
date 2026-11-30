# Lab: cache stampede, atomic lock và stale-while-revalidate

> Laravel 13.44.1 · PHP 8.3+ · Redis dùng chung giữa ít nhất hai worker/process. SQLite/file cache một node không chứng minh distributed lock. Chưa chạy runtime trong checkout này.

## Vấn đề cần quan sát

`Cache::remember()` tiện cho cache miss, nhưng nhiều request đồng thời sau cold start/expiry có thể cùng chạy callback nặng. Lab này đếm số lần tính report, so sánh baseline, `Cache::lock()` và stale-while-revalidate `Cache::flexible()`.

## 1. Chuẩn bị Redis và dữ liệu

```shell
composer create-project laravel/laravel:^13.0 cache-lab
cd cache-lab
```

Cấu hình `CACHE_STORE=redis`; dùng PhpRedis hoặc cài Predis theo hướng dẫn Laravel. Dùng cùng Redis endpoint/prefix cho mọi app worker. Tạo bảng `orders` tối thiểu (`status`, `total_minor`, timestamps), seed dữ liệu ổn định. Không dùng cache `array` khi chạy nhiều process vì mỗi process có cache riêng.

Tạo service mô phỏng report chậm:

```php
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

private function buildReport(): array
{
    Cache::store('redis')->increment('lab:report:build-count');
    usleep(1_500_000); // Mô phỏng truy vấn/aggregate chậm.

    return [
        'completed_orders' => DB::table('orders')->where('status', 'completed')->count(),
        'built_at' => now()->toIso8601String(),
    ];
}
```

Expose local-only endpoint `/lab/report`; không để endpoint diagnostic này public production.

## 2. Baseline `remember()` và tái hiện stampede

```php
Route::get('/lab/report', function (ReportService $reports) {
    return response()->json($reports->remembered());
});

// Trong ReportService:
public function remembered(): array
{
    return Cache::store('redis')->remember(
        'lab:report:v1',
        now()->addSeconds(30),
        fn () => $this->buildReport(),
    );
}
```

Xóa hai key qua Tinker để Laravel tự áp dụng cache prefix:

```php
Cache::store('redis')->forget('lab:report:v1');
Cache::store('redis')->forget('lab:report:build-count');
```

Sau đó gửi burst đồng thời. Ví dụ Bash trong Linux/WSL:

```shell
for i in $(seq 1 20); do curl -s http://127.0.0.1:8000/lab/report >/dev/null & done
wait
```

Đọc counter bằng `Cache::store('redis')->get('lab:report:build-count')` trong Tinker. Không flush cache shared. `php artisan serve` một worker có thể tuần tự hóa request nên che mất stampede. Chạy nhiều worker qua Sail/FPM/Octane hoặc runtime nhiều worker đã cấu hình, rồi xác nhận concurrency thực tế.

Khi mọi request nhìn thấy miss trước khi request đầu ghi cache, callback chạy nhiều lần. Kết quả cuối có thể đúng nhưng DB/provider bị tải dồn. Chạy burst trên cache warm để thấy callback count gần như không tăng.

## 3. Gộp cold-miss bằng lock

```php
use Illuminate\Support\Facades\Cache;

public function locked(): array
{
    $cache = Cache::store('redis');

    return $cache->lock('lab:report:rebuild:v1', 20)->block(5, function () use ($cache): array {
        // Double-check sau khi lấy lock: request trước có thể đã làm nóng cache.
        return $cache->remember(
            'lab:report:v1',
            now()->addSeconds(30),
            fn () => $this->buildReport(),
        );
    });
}
```

`block()` tự nhả lock khi closure kết thúc; timeout chờ ném `LockTimeoutException`. Map timeout thành response 503/Retry-After hoặc dùng stale value đã có; đừng fallback mù sang chạy cùng callback vì sẽ tạo stampede trở lại. Cache driver cần hỗ trợ atomic locks và các node phải dùng chung store.

Ví dụ mapping timeout ở route; stale fallback chỉ dùng nếu policy dữ liệu cho phép:

```php
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

try {
    return response()->json($reports->locked());
} catch (LockTimeoutException) {
    $stale = Cache::store('redis')->get('lab:report:v1');

    return $stale !== null
        ? response()->json($stale, 200, ['Warning' => '110 - Response is stale'])
        : response()->json(['message' => 'Report đang bận; thử lại sau.'], 503, ['Retry-After' => '2']);
}
```

Thay endpoint gọi `locked()`, xóa cache rồi chạy burst lại. Kỳ vọng `build-count` gần 1 cho một lần miss. Gửi burst kéo dài hơn lock TTL 20 giây để thấy lease hết hạn có thể cho phép callback thứ hai chạy; lock TTL phải lớn hơn thời gian tính p99 + margin, và callback phải an toàn khi chạy lặp.

## 4. Phục vụ stale khi refresh

Nếu report cho phép dữ liệu cũ tối đa một phút, Laravel 13 có thể phục vụ stale trong cửa sổ rồi defer refresh:

```php
public function flexible(): array
{
    return Cache::store('redis')->flexible(
        'lab:report:flexible:v1',
        [10, 60], // 10 giây fresh; stale tới giây 60
        fn () => $this->buildReport(),
        ['seconds' => 30], // lock refresh; phải lớn hơn thời gian tính report dự kiến
    );
}
```

Gọi lần đầu để warm. Sau 10 giây nhưng trước 60 giây, request nhận dữ liệu cũ nhanh và refresh được defer sau response; sau 60 giây cache hết hạn và request đầu có thể chờ compute. Deferred callback cần runtime lifecycle chạy defer sau response; không coi nó là durable queue. Nếu process chết trước khi callback chạy, lần request sau vẫn cần refresh. Với công việc phải chạy chắc chắn, dispatch job/outbox.

Trong Framework 13.44.1, `flexible` dùng cache lock cho deferred refresh và so marker để bỏ refresh trùng; truyền `seconds` tường minh để lock tự hết hạn nếu process chết. Callback lâu hơn TTL vẫn có thể chạy trùng, nên chọn lease theo p99 và để callback an toàn khi lặp. Xem [source `Repository::flexible` đã pin](https://github.com/laravel/framework/blob/v13.44.1/src/Illuminate/Cache/Repository.php). Stale window vẫn là quyết định consistency của sản phẩm; không phục vụ stale qua tenant/user boundary hoặc cho permission/balance cần read-after-write nghiêm ngặt.

## 5. Key design, invalidation và vận hành

- Key phải chứa mọi dimension ảnh hưởng kết quả: version, tenant, locale, filter, permission role khi cần. Dùng stable serialization + hash cho filter dài.
- Dùng value không-null trong lab để phân biệt cache miss theo semantics store.
- Invalidate sau write theo transaction/outbox/event; tránh xóa cache trước commit rồi worker tính từ dữ liệu cũ.
- TTL có jitter phân tán expiry giữa nhiều keys nhưng không thay lock cho một hot key.
- Theo dõi hit/miss, rebuild count, callback duration, lock wait/timeout, stale serves và tuổi dữ liệu. Không log payload nhạy cảm.
- Redis lock chỉ điều phối callback; nó không thay DB constraint/transaction và không đảm bảo lock còn hiệu lực nếu TTL quá ngắn hoặc topology failover.

### Ma trận thí nghiệm

| Kịch bản | `remember` | Lock + double-check | `flexible` |
| --- | --- | --- | --- |
| Cold miss, 20 request đồng thời | Nhiều compute có thể xảy ra | Một compute trong lease bình thường | Lần đầu compute đồng bộ |
| Fresh hit | Cache hit | Cache hit sau khi lấy lock | Trả cache ngay |
| Stale value | Recompute đồng bộ sau expiry | Chặn chờ/timeout | Trả stale và defer refresh |
| Process chết giữa refresh | Request lỗi; lần sau thử lại | Lock hết hạn theo TTL; request sau thử lại | Deferred refresh có thể mất theo lifecycle |

### Tài liệu liên quan

- [Cache consistency](../../topics/06-application-systems/README.md) · [Queue/retry](../../api-catalog/03-queues-events/queues-and-cache.md) · [Reliable workflows](../../topics/10-reliable-workflows/README.md).
- [Laravel Cache: stale-while-revalidate](https://laravel.com/docs/13.x/cache#stale-while-revalidate) · [Atomic locks](https://laravel.com/docs/13.x/cache#atomic-locks).

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by cache stampede. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với cache stampede, cố ý tạo stampede, stale value or invalidation race. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của cache stampede là parallel miss timeline, TTL and origin load. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
