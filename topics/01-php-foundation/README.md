# Nền tảng PHP để đọc Laravel 13

> Mục tiêu: PHP 8.3+ / Laravel 13.44.1 theo lần đối chiếu ngày 29-11-2026. Cú pháp PHP nền có thể dùng ở bản Laravel cũ hơn; kiểm tra `composer.json` của ứng dụng.

## Cách học

Không cần viết lại PHP runtime hoặc container. Cần đọc được cú pháp và nhận ra nơi framework dùng nó để biến một lời gọi thành hành vi. Mỗi chủ đề dưới đây nối một năng lực PHP với một câu hỏi cụ thể khi đọc Laravel.

## Namespace và nạp lớp tự động bằng Composer

PSR-4 ánh xạ prefix namespace tới thư mục. Composer đọc `autoload.psr-4`, tạo class loader khi `vendor/autoload.php` được require; Laravel application không tự tìm file bằng cách quét mọi thư mục.

```json
{
  "autoload": {
    "psr-4": { "App\\": "app/" }
  }
}
```

Sau khi đổi autoload map thủ công, chạy `composer dump-autoload`. Chẩn đoán class không tìm thấy theo thứ tự: namespace khai báo → tên file/class chính xác → prefix/path → autoload dump → cache/classmap trong deployment.

## Interface, tiêm phụ thuộc qua constructor và composition

Interface mô tả hợp đồng; class cụ thể cung cấp hành vi. Dependency injection truyền dependency vào object thay vì tự tạo concrete implementation bên trong.

```php
interface Clock
{
    public function now(): DateTimeImmutable;
}

final class DeadlineService
{
    public function __construct(private Clock $clock) {}

    public function isExpired(DateTimeImmutable $deadline): bool
    {
        return $this->clock->now() >= $deadline;
    }
}
```

Trong Laravel, container thường dựng `DeadlineService` khi controller/listener/job yêu cầu nó. Nếu interface không có binding, container không thể tự chọn concrete implementation. Constructor khai báo đồng thời là bản đồ coupling của class; nhiều dependency có thể báo class đang ôm quá nhiều trách nhiệm.

## Closure, callable và phạm vi biến

Closure là object callable có thể mang state từ scope ngoài qua `use`. Capture mặc định không tự theo dõi mọi biến; `use (&$x)` bắt theo tham chiếu và làm thay đổi state ngoài closure.

```php
$taxRate = 0.1;
$withTax = static fn (int $minor): int => (int) round($minor * (1 + $taxRate));

$result = array_map($withTax, [1000, 2000]);
```

Trong Laravel closure xuất hiện ở routes, transaction callbacks, events, collection transformations, container factories và validation. Transaction callback có thể chạy lại khi retry; đừng capture rồi thay đổi state ngoài DB hoặc gửi email trong callback đó.

## Reflection và phân giải dependency của container

Reflection cho phép đọc constructor parameters/types/attributes lúc chạy. Container dùng thông tin này để resolve class dependency đệ quy; reflection không tự quyết định binding business nào là đúng.

```php
$constructor = new ReflectionClass(DeadlineService::class)->getConstructor();

foreach ($constructor?->getParameters() ?? [] as $parameter) {
    $type = $parameter->getType();
    echo $parameter->getName().' => '.($type?->__toString() ?? 'untyped').PHP_EOL;
}
```

Reflection thường dùng trong framework wiring, validation/serialization metadata, attributes và test helpers. Không dùng reflection để bỏ qua type contract khi một constructor factory tường minh dễ hiểu hơn.

## PHP attributes

PHP attributes là metadata có cú pháp gắn trên class/method/property/parameter. Chúng không tự tạo hành vi; code framework phải đọc attribute qua Reflection.

```php
#[Attribute(Attribute::TARGET_CLASS)]
final class ServiceTag
{
    public function __construct(public readonly string $name) {}
}

#[ServiceTag('shipping')]
final class ShippingService {}

$reflection = new ReflectionClass(ShippingService::class);
$tag = $reflection->getAttributes(ServiceTag::class)[0]->newInstance();
```

Laravel 13 mở rộng attributes ở controller/authorization, queue, Eloquent và các subsystem khác. Attribute có hiệu lực khi framework cụ thể đọc nó; kiểm tra reader, precedence với config cũ và version support trước khi suy luận.

## Exception và ranh giới xử lý lỗi

Exception truyền lỗi lên call stack cho đến khi boundary xử lý được. Domain/service có thể ném exception có ý nghĩa; HTTP handler ánh xạ thành status/body; queue worker quyết định release/retry/fail. Catch rồi nuốt exception thường làm hệ thống báo thành công giả.

```php
try {
    return $service->execute($input);
} catch (InsufficientStock $e) {
    // Boundary chuyển lỗi nghiệp vụ thành HTTP 409.
    return response()->json(['message' => $e->getMessage()], 409);
}
```

Không bắt `Throwable` rộng trừ khi boundary thật sự xử lý cả Error và Exception; nếu ghi log, tránh secret/PII. Đọc tiếp [exception và response flow](../04-routing-middleware/README.md).

## Hệ thống kiểu, late static binding và trait

- Union/intersection types, nullable types và return types làm hợp đồng API rõ hơn; `mixed`/untyped mở rộng khả năng nhưng tăng nhánh cần kiểm tra.
- Covariance/contravariance ảnh hưởng override method/interface implementations.
- `self` trỏ lớp khai báo; `static` dùng late static binding theo concrete class runtime; `static` hữu ích cho fluent/static constructors nhưng không phải alias tổng quát cho `self`.
- Trait tái sử dụng implementation bằng composition ngôn ngữ; trait có thể tạo xung đột method và che coupling. Đừng gọi trait là interface.
- Readonly property/object không làm các object lồng bên trong immutable trừ khi chúng cũng immutable.

### Strict types, nullability và hợp đồng ở ranh giới

`declare(strict_types=1)` áp dụng theo file gọi function, không phải chế độ strict toàn ứng dụng; nó cũng không thay validation cho dữ liệu HTTP/DB. Scalar coercion, nullable type và union type giúp xác định hình dạng dữ liệu giữa các class, còn dữ liệu ngoài hệ thống vẫn phải parse/validate tại boundary. Tránh dùng `false|null|array|string` như hợp đồng mơ hồ nếu result object hoặc exception diễn đạt các trạng thái rõ hơn.

```php
declare(strict_types=1);

function parseLimit(string $input): int
{
    $value = filter_var($input, FILTER_VALIDATE_INT);
    if ($value === false || $value < 1 || $value > 500) {
        throw new InvalidArgumentException('Limit ngoài phạm vi cho phép.');
    }
    return $value;
}
```

`readonly` ngăn gán lại property sau khởi tạo nhưng không làm object lồng bên trong bất biến; collection mutable vẫn có thể bị sửa. Covariance/contravariance cho phép thay kiểu return/parameter theo quy tắc Liskov, nhưng override không được thu hẹp input mà caller hợp lệ có thể truyền.

## Generator và LazyCollection

Generator tạm dừng/resume bằng `yield`, giúp xử lý item lần lượt mà không giữ cả kết quả trong memory. Nó không khiến mọi operation lazy: gọi `all()`, `collect()` hoặc giữ toàn bộ output vẫn nạp dữ liệu.

```php
function ids(): Generator
{
    for ($id = 1; $id <= 3; $id++) {
        yield $id;
    }
}

foreach (ids() as $id) {
    // Xử lý một ID mỗi lần.
}
```

Trong Laravel, phân biệt `Collection` (đã materialize) với `LazyCollection`/`lazyById()` (stream/chunk). Lazy không bảo đảm snapshot consistency; xem [database large iteration](../05-database-eloquent/README.md).

## Luồng PHP liên quan đến request

```mermaid
flowchart LR
    A[Composer autoloader] --> B[Bootstrap/provider config]
    B --> C[Container reflection + bindings]
    C --> D[Controller/middleware dependencies]
    D --> E[Closure/callable invocation]
    E --> F{Normal result or exception}
    F -->|Result| G[Response conversion]
    F -->|Exception| H[HTTP exception boundary]
```

## Bản đồ mã nguồn trong Laravel 13

| PHP feature | Điểm trace |
| --- | --- |
| Autoload | `vendor/composer/autoload_psr4.php` và `vendor/composer/ClassLoader.php` trong app cài đặt |
| Reflection-based resolution | `Illuminate\Container\Container::resolveDependencies`, `resolveClass` |
| Attributes | Các resolver cụ thể; tìm `getAttributes()` trong `vendor/laravel/framework/src` |
| Callable invocation | `Illuminate\Container\BoundMethod::call` / `Container::call` |
| Generator/lazy | `Illuminate\Support\LazyCollection` và `Illuminate\Database\Concerns\BuildsQueries` |
| Exceptions | HTTP exception handler và `Illuminate\Queue\Worker` theo boundary |

Đường dẫn mã nguồn thay đổi theo patch/package của framework. Hãy tìm implementation và test trong version đã pin, không dựa riêng vào tên API.

## Bài tập

1. Viết một PSR-4 class, chạy `composer dump-autoload`, tìm file map sinh ra.
2. Thay concrete clock trong test bằng fake clock qua container binding.
3. Reflection constructor của một controller rồi trace container resolve từng parameter.
4. Tạo một custom attribute và chỉ ra component đọc nó; bỏ reader thì quan sát attribute không còn tác động.
5. So sánh `Collection::all()` với `LazyCollection` trên dữ liệu lớn; ghi memory/query count.

## Tự kiểm tra

Giải thích vì sao interface không tự chọn implementation; closure capture-by-value khác capture-by-reference thế nào; exception nào xử lý ở domain, HTTP và queue boundary; tại sao generator không biến cả pipeline thành lazy nếu bước sau materialize kết quả.

## Tham khảo

- [Composer autoload](https://getcomposer.org/doc/01-basic-usage.md#autoloading) · [PHP Reflection](https://www.php.net/manual/en/book.reflection.php) · [PHP Attributes](https://www.php.net/manual/en/language.attributes.php) · [PHP Generators](https://www.php.net/manual/en/language.generators.overview.php)
- [PHP strict typing](https://www.php.net/manual/en/language.types.declarations.php#language.types.declarations.strict) · [PHP variance](https://www.php.net/manual/en/language.oop5.variance.php) · [PHP readonly properties](https://www.php.net/manual/en/language.oop5.properties.php#language.oop5.properties.readonly-properties)
- [Laravel 13 container](https://laravel.com/docs/13.x/container) · [Laravel 13 collections](https://laravel.com/docs/13.x/collections) · [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)
