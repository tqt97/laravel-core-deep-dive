# Lab: đặt hàng, transaction và giữ tồn kho

Lab dùng một đơn vị hàng hóa cho mỗi order-item payload, MySQL/InnoDB để quan sát pessimistic row lock. Laravel 12 cần PHP 8.2+, Laravel 13 cần PHP 8.3+. Mục tiêu là học transaction boundary và invariant; chưa có authentication, pricing catalog, payment provider hay production authorization.

## 1. Khởi tạo

```bash
curl -s "https://laravel.build/stock-lab?with=mysql" | bash
cd stock-lab
./vendor/bin/sail up -d
```

Thiết lập `.env` nếu cần, sau đó tạo model/migration:

```bash
./vendor/bin/sail artisan make:model Product -m
./vendor/bin/sail artisan make:model Order -m
./vendor/bin/sail artisan make:model OrderItem -m
```

Trong môi trường Windows, chạy các lệnh Sail qua WSL2/Docker Desktop. Có thể dùng ứng dụng PHP cục bộ nếu MySQL đang chạy; SQLite chỉ giúp chạy CRUD/test rollback, không xác minh row lock như InnoDB.

## 2. Schema

Products migration:

```php
Schema::create('products', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->unsignedInteger('stock');
    $table->unsignedInteger('price_minor');
    $table->timestamps();
});
```

Orders migration:

```php
Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->string('status', 24)->default('pending');
    $table->unsignedInteger('total_minor');
    $table->timestamps();
});
```

Order items migration:

```php
Schema::create('order_items', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->cascadeOnDelete();
    $table->foreignId('product_id')->constrained()->restrictOnDelete();
    $table->unsignedInteger('quantity');
    $table->unsignedInteger('unit_price_minor');
    $table->timestamps();
    $table->unique(['order_id', 'product_id']);
});
```

Thêm `$fillable` đúng cột vào từng model. `Order` có `items(): HasMany`; `OrderItem` có `order(): BelongsTo` và `product(): BelongsTo`. Nạp một `Product` thử bằng seeder/Tinker với stock 10, giá 2500 minor units; chạy migration trước.

Ví dụ model tối thiểu:

```php
<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// app/Models/Product.php
class Product extends Model
{
    protected $fillable = ['name', 'stock', 'price_minor'];
}

// app/Models/Order.php
class Order extends Model
{
    protected $fillable = ['status', 'total_minor'];
    public function items(): HasMany { return $this->hasMany(OrderItem::class); }
}

// app/Models/OrderItem.php
class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'quantity', 'unit_price_minor'];
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
```

Tách từng class vào file có tên tương ứng. Tạo fixture nhanh bằng `Product::create(['name' => 'Book', 'stock' => 10, 'price_minor' => 2500]);` trong Tinker.

## 3. Lỗi nghiệp vụ

Tạo `app/Exceptions/InsufficientStock.php`:

```php
<?php
namespace App\Exceptions;

use RuntimeException;

final class InsufficientStock extends RuntimeException {}
```

Tạo `app/Exceptions/ProductNotFound.php` theo cùng cấu trúc, đổi tên class kế thừa `RuntimeException` thành `ProductNotFound`.

## 4. Action giao dịch

Tạo `app/Actions/PlaceOrder.php`:

```php
<?php
namespace App\Actions;

use App\Exceptions\InsufficientStock;
use App\Exceptions\ProductNotFound;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class PlaceOrder
{
    /** @param array<int, int> $quantities product ID => quantity */
    public function execute(array $quantities): Order
    {
        if ($quantities === []) {
            throw new InvalidArgumentException('At least one product is required.');
        }

        foreach ($quantities as $productId => $quantity) {
            if (! is_numeric($productId) || (int) $productId < 1 || ! is_int($quantity) || $quantity < 1) {
                throw new InvalidArgumentException('Product IDs and quantities must be positive integers.');
            }
        }

        // Thứ tự lấy lock ổn định giúp giảm nhưng không loại bỏ nguy cơ deadlock.
        ksort($quantities, SORT_NUMERIC);

        return DB::transaction(function () use ($quantities): Order {
            $lockedProducts = [];

            foreach ($quantities as $productId => $quantity) {
                $product = Product::query()->whereKey($productId)->lockForUpdate()->first();

                if (! $product) {
                    throw new ProductNotFound("Product {$productId} does not exist.");
                }

                if ($product->stock < $quantity) {
                    throw new InsufficientStock("Insufficient stock for product {$productId}.");
                }

                $lockedProducts[$productId] = $product;
            }

            $total = 0;
            foreach ($quantities as $productId => $quantity) {
                $total += $lockedProducts[$productId]->price_minor * $quantity;
            }

            $order = Order::create(['status' => 'pending', 'total_minor' => $total]);

            foreach ($quantities as $productId => $quantity) {
                $product = $lockedProducts[$productId];
                $product->decrement('stock', $quantity);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price_minor' => $product->price_minor,
                ]);
            }

            return $order->load('items');
        }, attempts: 3);
    }
}
```

Khi gặp lỗi cạnh tranh được nhận diện, transaction retry sẽ chạy lại closure. Closure này chỉ thay đổi database; không gửi email, gọi cổng thanh toán hoặc phát event listener không idempotent bên trong. Production cần validate input ở HTTP boundary và ánh xạ exception không tìm thấy/thiếu hàng thành response có chủ đích. Hãy xét tràn số/giới hạn lượng mua và lấy lại giá từ catalog phía server có thẩm quyền.

## 5. Route và validation request

```php
use App\Actions\PlaceOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/orders', function (Request $request, PlaceOrder $placeOrder) {
    $data = $request->validate([
        'items' => ['required', 'array', 'min:1'],
        'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
        'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
    ]);

    $quantities = collect($data['items'])->mapWithKeys(
        fn (array $item) => [$item['product_id'] => $item['quantity']]
    )->all();

    $order = $placeOrder->execute($quantities);

    return response()->json(['id' => $order->id, 'total_minor' => $order->total_minor], 201);
});
```

Trong `bootstrap/app.php`, cấu hình JSON exception mapping theo skeleton Laravel 11+:

```php
->withExceptions(function (Illuminate\Foundation\Configuration\Exceptions $exceptions): void {
    $exceptions->render(function (App\Exceptions\ProductNotFound $e, Illuminate\Http\Request $request) {
        return response()->json(['message' => $e->getMessage()], 404);
    });

    $exceptions->render(function (App\Exceptions\InsufficientStock $e, Illuminate\Http\Request $request) {
        return response()->json(['message' => $e->getMessage()], 409);
    });
})
```

Với skeleton cũ, đăng ký render callback trong exception handler theo version. Validation qua `postJson` trả lỗi JSON 422. Không nhận giá hoặc tổng tiền từ client.

## 6. Kiểm thử tích hợp

Dùng `RefreshDatabase`, factory hoặc fixture tạo bằng `Product::create()`. Khi có thể, chạy test trên cùng loại database engine với môi trường đích.

```php
it('creates the order and decrements stock atomically', function () {
    $product = Product::create(['name' => 'Book', 'stock' => 4, 'price_minor' => 2500]);

    $order = app(PlaceOrder::class)->execute([$product->id => 2]);

    expect($order->total_minor)->toBe(5000)
        ->and($product->fresh()->stock)->toBe(2);
    $this->assertDatabaseHas('order_items', [
        'order_id' => $order->id,
        'product_id' => $product->id,
        'quantity' => 2,
    ]);
});

it('rolls back all writes when stock is insufficient', function () {
    $product = Product::create(['name' => 'Last item', 'stock' => 1, 'price_minor' => 100]);

    expect(fn () => app(PlaceOrder::class)->execute([$product->id => 2]))
        ->toThrow(InsufficientStock::class);

    expect($product->fresh()->stock)->toBe(1);
    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);
});
```

Kiểm thử thêm sản phẩm không tồn tại, quantity không hợp lệ, tổng của nhiều sản phẩm, route validation và ánh xạ response. Đảm bảo assertion nhắm cùng connection đã cấu hình với action.

Route-level smoke checks: request một product thiếu → JSON 404; mua vượt tồn → JSON 409; body thiếu `items` với `Accept: application/json` → 422; hợp lệ → 201. Xác thực response bằng `php artisan test` thay vì chỉ gọi action trực tiếp.

## 7. Kiểm chứng cạnh tranh trên MySQL

Trước tiên chạy một request/test trên MySQL để quan sát trạng thái cơ sở. Sau đó chạy hai process/connection độc lập cùng yêu cầu quantity 1 khi stock bằng 1. Chỉ một transaction được commit; transaction còn lại phải thấy thiếu hàng sau khi lấy lock. Kết quả cần xác nhận: stock cuối bằng 0, có một order và một request thất bại. Feature test tuần tự không chứng minh locking cạnh tranh; không dùng chung một SQLite connection trong memory cho bài này.

Kiểm tra SQL thực thi, engine và isolation của MySQL. Thử bỏ lock để quan sát race rồi khôi phục lock. Kiểm thử deadlock/retry riêng bằng hai code path lấy nhiều hàng theo thứ tự ngược nhau; thứ tự ổn định trong action giúp các luồng lấy lock nhất quán. Hành vi production vẫn phụ thuộc index, phiên bản MySQL, transaction isolation, topology connection và workload.

## 8. Mở rộng: after-commit và outbox

Nếu event/job của order không được chạy trước commit, dùng after-commit dispatch mà queue/event API đã chọn hỗ trợ. Cách này ngăn lỗi “job đọc hàng chưa commit” nhưng không commit MySQL và broker theo cách atomic. Muốn bảo đảm giao nhận mạnh hơn, ghi outbox row trong cùng transaction rồi publish bất đồng bộ với consumer idempotent.

## Lần theo mã nguồn

`PlaceOrder` → `DB::transaction` → `Connection::transaction` / `ManagesTransactions` → `Product` Eloquent Builder → Query Builder lock clause → MySQL grammar/connection → `Order::create` and `Product::decrement` → commit/rollback. Pin the exact framework version under `vendor` before recording line numbers.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by database concurrency. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với database concurrency, cố ý tạo lost update, deadlock or duplicate insert. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của database concurrency là two connections, isolation and final rows. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
