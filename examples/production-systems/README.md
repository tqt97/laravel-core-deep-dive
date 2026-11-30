# Lab: dispatch job sau commit và xử lý lặp an toàn

Lab viết cho Laravel 13.44.1 (PHP 8.3+), sử dụng database queue để khởi động nhanh. Với Laravel 12, đối chiếu thuộc tính queue với tài liệu 12.x. Mục tiêu: dữ liệu committed mới được job đọc; unique key giảm dispatch trùng; handler có thể chạy lặp mà không tạo thêm summary row. Lab không gửi mail hay gọi dịch vụ ngoài.

## 1. Bật database queue

Trong `.env`:

```dotenv
QUEUE_CONNECTION=database
CACHE_STORE=database
```

Kiểm tra các migration queue/cache/failed jobs có sẵn trước. Nếu thiếu, chạy `php artisan make:queue-table`, `php artisan make:cache-table` và `php artisan make:queue-failed-table`, rồi `php artisan migrate`. Chạy một worker riêng bằng `php artisan queue:work database --tries=3 --backoff=5`.

Trong production nhiều node, chọn cache store có atomic locks dùng chung giữa các node (ví dụ Redis). `array` cache hoặc file cache riêng từng container không cung cấp unique lock chung toàn cụm.

## 2. Tạo summary table

```bash
php artisan make:migration create_order_summaries_table
```

Trong migration:

```php
Schema::create('order_summaries', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
    $table->unsignedInteger('item_count');
    $table->unsignedBigInteger('total_minor');
    $table->timestamps();
});
```

Unique constraint trên `order_id` là invariant ở DB; unique job lock chỉ là điều phối queue và có thể hết hạn.

## 3. Job xử lý lặp an toàn

Tạo `app/Jobs/BuildOrderSummary.php`:

```php
<?php
namespace App\Jobs;

use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Tries(3)]
#[Backoff(5)]
#[UniqueFor(3600)]
final class BuildOrderSummary implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, Queueable;

    public function __construct(public readonly int $orderId) {}

    public function uniqueId(): string
    {
        return (string) $this->orderId;
    }

    public function handle(): void
    {
        $order = Order::query()->with('items')->findOrFail($this->orderId);
        $itemCount = $order->items->sum('quantity');

        // Upsert cùng unique key trong DB giúp handler chỉ ghi dữ liệu này an toàn khi chạy lại.
        DB::table('order_summaries')->upsert([[
            'order_id' => $order->id,
            'item_count' => $itemCount,
            'total_minor' => $order->total_minor,
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['order_id'], ['item_count', 'total_minor', 'updated_at']);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('order_summary.failed', [
            'order_id' => $this->orderId,
            'exception_class' => $exception ? $exception::class : null,
        ]);
    }
}
```

Kiểm tra attribute namespaces và precedence `Tries`/`RetryFor`/`retryUntil` trên patch Laravel 13 trong `composer.lock`. Không log payload, thông tin thanh toán, token hoặc dữ liệu cá nhân. Nếu order có thể bị xóa trước khi job chạy, quyết định rõ: xóa job, lưu tombstone, hay vẫn tạo summary theo snapshot.

## 4. Dispatch trong cùng luồng nghiệp vụ

Sau khi action tạo order thành công, dispatch như sau:

Giả sử `$productId` đã là ID fixture hợp lệ. Để thấy rõ `afterCommit`, ví dụ này tạo order, item và dispatch khi transaction còn mở:

```php
DB::transaction(function () use ($productId): void {
    $order = Order::create(['status' => 'pending', 'total_minor' => 2500]);
    $order->items()->create([
        'product_id' => $productId,
        'quantity' => 1,
        'unit_price_minor' => 2500,
    ]);

    BuildOrderSummary::dispatch($order->id)->afterCommit();
});
```

Nếu gọi action `PlaceOrder::execute()` từ lab database vốn tự mở transaction rồi trả về, dispatch sau khi method trả về; khi đó transaction action đã commit. Không bọc action này trong transaction ngoài nếu chưa hiểu semantics nested/retry. Nếu cả cập nhật dữ liệu nghiệp vụ lẫn ý định enqueue cần nguyên tử, ghi outbox record trong transaction rồi publisher chuyển record sang queue.

## 5. Kiểm tra chạy

1. Tạo order bằng lab database hoặc Tinker.
2. Dispatch `BuildOrderSummary` hai lần liên tiếp với cùng order ID.
3. Chạy worker, xem output và `order_summaries`: chỉ có một row do DB unique key/upsert.
4. Sửa job tạm để throw exception, quan sát attempts/backoff; sau khi hết attempts xem `php artisan queue:failed` và thử `queue:retry`.
5. Đặt breakpoint/log để xác nhận job query thấy order sau commit.

Unique job lock có thể làm lần dispatch thứ hai bị bỏ qua trong thời hạn lock; handler upsert bảo vệ khi job vẫn chạy lặp do timeout/redelivery hoặc lock hết hạn. Hai lớp xử lý hai failure mode khác nhau.

## 6. Gợi ý kiểm thử tích hợp

Trong `tests/Feature/BuildOrderSummaryTest.php`, dùng `RefreshDatabase` (hoặc setup database tương đương) và import `Order`, `Product`, `BuildOrderSummary`:

```php
it('upserts a stable summary when the handler is retried', function () {
    $product = Product::create(['name' => 'Book', 'stock' => 2, 'price_minor' => 2500]);
    $order = Order::create(['status' => 'pending', 'total_minor' => 5000]);
    $order->items()->create([
        'product_id' => $product->id,
        'quantity' => 2,
        'unit_price_minor' => 2500,
    ]);

    $job = new BuildOrderSummary($order->id);
    $job->handle();
    $job->handle();

    $this->assertDatabaseCount('order_summaries', 1);
    $this->assertDatabaseHas('order_summaries', [
        'order_id' => $order->id,
        'item_count' => 2,
        'total_minor' => 5000,
    ]);
});
```

Thêm test dispatch chỉ sau commit bằng queue fake và transaction test phù hợp; `RefreshDatabase` có thể giữ transaction bọc ngoài nên callback after-commit không chạy ở thời điểm bạn mong đợi. Kiểm tra trait/test setup của version hiện hành và đừng kết luận từ test dispatch đơn giản rằng atomic delivery đã được bảo đảm.

## Phần mở rộng

- Viết outbox publisher có lease/claim, retry có backoff và dead-letter/alert policy.
- Dùng policy trước khi user đọc/tạo order; test owner, tenant và unauthenticated request riêng.
- Thêm correlation ID vào job/log context và dashboard theo queue wait time, runtime, attempts, failure rate.
- So sánh unique job lock trên database cache và Redis dùng chung; kiểm tra lock expiry trong lúc job chạy lâu.

## Giới hạn

Database queue phù hợp lab nhỏ, không đại diện throughput/visibility của Redis/SQS. Không có mail/filesystem/scheduler live trong lab. Exactly-once giữa DB và broker chưa được hứa; nếu cần không mất intent, triển khai transactional outbox và consumer idempotency.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by production systems. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với production systems, cố ý tạo dependency outage, backlog or deploy overlap. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của production systems là health signal, alert threshold and rollback transcript. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
