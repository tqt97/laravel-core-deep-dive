<?php
declare(strict_types=1);

use App\Models\Draft;
use App\Models\Order;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Minh họa cách chọn semantics truy vấn/ghi; không phải ứng dụng độc lập.
 * Cần các model, migration, quan hệ và database connection tương ứng.
 * $lines phải được validate/allowlist trước khi truyền vào mass assignment.
 */
function demonstrateEloquentSemantics(
    int|string $postId,
    int|string $ownerId,
    int|string $customerId,
    array $lines,
): array {
    // 1) Thiếu là lỗi: HTTP boundary có thể ánh xạ ModelNotFoundException thành 404.
    $post = Post::query()->findOrFail($postId);

    // 2) Thiếu là hợp lệ: caller quyết định tạo mặc định hoặc trả empty state.
    $draft = Draft::query()->where('owner_id', $ownerId)->first();

    // 3) Cần đúng một kết quả: 0 hoặc nhiều hơn 1 đều là lỗi.
    $setting = Setting::query()->where('key', 'invoice_prefix')->sole();

    // 4) Nhiều thao tác DB phải cùng commit/rollback.
    $order = DB::transaction(function () use ($customerId, $lines): Order {
        $order = Order::query()->create(['customer_id' => $customerId]);

        foreach ($lines as $line) {
            $order->items()->create($line);
        }

        return $order;
    });

    return compact('post', 'draft', 'setting', 'order');
}
