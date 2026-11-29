# Pattern và kiến trúc trong Laravel 13

> Laravel 13.44.1 · PHP 8.3+ · Source/docs rolling 13.x được đối chiếu ngày 29-11-2026; kiểm tra lại patch trong `composer.lock`.

## Đọc pattern từ vấn đề

Pattern không phải nhãn để gắn vào mọi class. Bắt đầu từ điểm thay đổi: cần đổi driver? tách lời gọi khỏi handler? thêm bước vào flow? giới hạn quyền sửa? Sau đó truy source để xác nhận trách nhiệm và trade-off.

```mermaid
flowchart TD
    A[Điều gì thay đổi theo use case?] --> B{Hành vi có nhiều biến thể?}
    B -->|Có| C[Strategy + resolver/factory]
    B -->|Không| D{Cần thêm bước có thứ tự?}
    D -->|Có| E[Pipeline / middleware]
    D -->|Không| F{Cần che API qua object facade?}
    F -->|Có| G[Facade / adapter]
    F -->|Không| H[Giữ thiết kế đơn giản]
    C --> I[Đo coupling, testability, runtime behavior]
    E --> I
    G --> I
    H --> I
```

## Pattern và cấu trúc thực tế trong framework

| Khái niệm | Trách nhiệm trong Laravel | Điểm cần tránh khi diễn giải |
| --- | --- | --- |
| Dependency Injection / IoC container | Chọn binding, resolve object graph và cấp dependency | Container là cơ chế composition/runtime, không phải business service locator nên gọi `app()` khắp nơi |
| Service Provider | Composition/bootstrapping: đăng ký binding, listener và cấu hình subsystem | `register()` và `boot()` có mục đích/lifecycle khác nhau |
| Facade | Static proxy tới object được resolve từ container; `__callStatic` forward method | Không phải static implementation thuần; facade quá nhiều trong một class che scope creep |
| Manager + drivers | Giữ cấu hình và tạo/chọn adapter/store/transport | Một `Manager` có thể phối hợp factory/strategy; không gán nhãn Factory cho mọi method `make` |
| Strategy | Thay thuật toán/driver theo config hoặc context, ví dụ hash/cache/filesystem/mail | Driver có thể khác semantics/capability; interface chung không đảm bảo behavior giống nhau |
| Adapter | Bọc API bên ngoài sau framework contract như filesystem/queue | Adapter translation có thể làm mất feature riêng của provider |
| Pipeline / middleware | Đưa request/value qua chuỗi bước; mỗi pipe gọi `$next` để tiếp tục | Pipe có thể short-circuit, đổi passable hoặc ném exception; thứ tự có nghĩa |
| Observer / event-listener | Phát sự kiện và đăng ký nhiều phản ứng | Observer sync có thể làm save/request fail; queued listener có retry/duplicate semantics |
| Decorator / wrapper | Bổ sung behavior trước/sau delegate, ví dụ HTTP middleware/queue middleware | Nhiều wrapper làm call stack khó lần nếu thiếu observability |
| Command bus / handler | Dispatch command/job tới handler hoặc queue | Laravel Bus không bắt buộc mọi application service thành command class |
| Repository | Có thể gom access pattern hoặc tạo persistence boundary | Laravel Eloquent đã là expressive query API; repository tổng quát thường lặp Builder và che query semantics |

Framework source thường phối hợp nhiều pattern trong một subsystem. Ví dụ `CacheManager` giữ stores/drivers; `Facade` truy cập manager qua binding; store cụ thể làm adapter; container resolve object. Không cần gán một nhãn độc quyền cho class.

## Facade: cú pháp static, phân giải động

Lệnh `Cache::get($key)` không gọi static method `get` trên lớp facade. Laravel dùng `Facade::__callStatic`, lấy accessor như `cache`, resolve facade root từ application container (và cache instance theo facade implementation), rồi forward lời gọi.

```mermaid
sequenceDiagram
    participant App as Application code
    participant F as Cache facade
    participant B as Facade base
    participant C as Container
    participant M as CacheManager
    participant S as Cache store
    App->>F: Cache::get(key)
    F->>B: __callStatic(get, args)
    B->>C: resolveFacadeInstance('cache')
    C-->>B: CacheManager
    B->>M: get(key)
    M->>S: select/call configured store
    S-->>App: cached value
```

Facade tiện và có fake/mock API. Constructor injection làm dependency hiển thị tường minh và thuận tiện swap contract implementation ở application services. Hai cách có thể cùng tồn tại; chọn theo test seams và độ phức tạp, không theo quy tắc cứng.

## Driver, Strategy và Manager

Một manager thường dùng config để khởi tạo/select driver. Driver triển khai contract chung nhưng có khả năng, lỗi, chi phí và semantics riêng. Ví dụ rate limiting, cache lock và queue uniqueness phụ thuộc atomic-lock capability của store; không giả định mọi driver tương đương.

Khi tạo Strategy của ứng dụng:

1. Định nghĩa đúng một hành vi thay đổi (ví dụ tính phí vận chuyển), không bọc toàn bộ use case vào interface lớn.
2. Đặt context/input bất biến hoặc validate trước.
3. Resolver chọn chiến lược theo business rule rõ ràng; unsupported option phải fail có nghĩa.
4. Test từng chiến lược và test lựa chọn/resolver riêng.
5. Chỉ thêm container binding/tagging nếu số biến thể/extension point thực sự cần; một `match` có thể đủ cho hai nhánh ổn định.

## Pipeline và middleware

`Illuminate\Pipeline\Pipeline` gửi một passable qua pipes; pipe nhận input và `$next`. `then()` gọi destination cuối; `thenReturn()` trả passable sau khi pipe cuối gọi tiếp. HTTP middleware cùng dạng onion nhưng routing pipeline còn chuyển exception thành HTTP response qua `Illuminate\Routing\Pipeline`.

```php
$quote = Pipeline::send($draft)
    ->through([ValidateQuote::class, SelectShippingRate::class, AddTax::class])
    ->thenReturn();
```

Pipeline hữu ích khi các bước độc lập, có thứ tự và dễ thêm/bỏ. Nếu flow có vài bước cố định hoặc điều kiện phức tạp, một application service tường minh có thể dễ đọc hơn. Viết thứ tự và short-circuit/error semantics thành tests.

## Events và Observer

Model observer gom hooks theo model; event/listener biểu đạt sự kiện và reactions. Event không tự làm write/side effect nguyên tử với transaction DB. Listener synchronous có thể làm save fail; queued listener tạo eventual consistency và retry. Nếu event phải tồn tại cùng DB write, cân nhắc outbox. Nếu event chỉ là internal hook kỹ thuật, observer có thể che mất side effect khi đọc application flow.

## Nên tránh và nên dùng: repository cho một truy vấn đơn giản

```php
// Quá nhiều lớp nếu chỉ forward một Eloquent query và không tạo boundary hữu ích.
interface UserRepository { public function find(int $id): ?User; }

// Tường minh semantics gần use case hơn; policy/query scope vẫn đặt đúng boundary.
$user = User::query()->whereKey($id)->first();
```

Repository đáng cân nhắc khi cần domain persistence port thực sự độc lập với storage, phối hợp nhiều nguồn dữ liệu, hoặc API query phức tạp cần ổn định qua nhiều consumer. Nó không tự làm code dễ test: fake repository có thể bỏ qua behavior database/constraints.

## Modular monolith và ranh giới module

Trước khi tách microservice, có thể tổ chức thành module theo capability nghiệp vụ: module sở hữu use case, persistence boundary, event contract và authorization rules. Ranh giới có giá trị khi thay đổi một capability ít buộc module khác sửa theo; thư mục riêng nhưng mọi nơi đọc/ghi bảng của nhau chỉ là phân nhóm file.

```text
Orders module -- OrderPlaced.v1 --> Fulfillment module
  owns orders                       owns reservations
```

Trong một process, gọi application service của module khác thường đơn giản hơn queue/event. Dùng integration event khi cần tách lifecycle, retry hoặc tiêu thụ bất đồng bộ; event nội bộ không tự tạo isolation. Xác định owner dữ liệu, hướng phụ thuộc, consistency cần thiết và cách migrate contract trước khi chọn sync call hay event.

### Command/query separation vừa đủ

CQRS tách model ghi và model đọc khi chúng có yêu cầu khác nhau rõ rệt. Không cần dựng hai database mặc định: bắt đầu bằng command handler có authorization + transaction và query object có projection/eager load riêng. Chỉ thêm projection bất đồng bộ khi chấp nhận read lag và có cách rebuild/reconcile.

Query Eloquent được tối ưu không phải “vi phạm CQRS”. Đo query count, latency và coupling trước khi nhận thêm chi phí hai model, event projection, eventual consistency và vận hành rebuild.

## Bản đồ mã nguồn Laravel 13.44.1

| Pattern | Điểm bắt đầu trong mã nguồn |
| --- | --- |
| Facade proxy | `Illuminate\Support\Facades\Facade::__callStatic`, `resolveFacadeInstance`; `Cache::getFacadeAccessor` |
| Container/IoC | `Illuminate\Container\Container::make`, `resolve`, `build` |
| Provider/composition | `Illuminate\Foundation\Application::register`; `Illuminate\Support\ServiceProvider` |
| Pipeline | `Illuminate\Pipeline\Pipeline::send`, `through`, `then`, `carry` |
| HTTP middleware | `Illuminate\Routing\Router::runRouteWithinStack`; `Illuminate\Routing\Pipeline` |
| Bus/command dispatch | `Illuminate\Bus\Dispatcher::dispatch`, `dispatchNow` |
| Drivers/managers | `Illuminate\Cache\CacheManager`, `Illuminate\Filesystem\FilesystemManager`, `Illuminate\Queue\QueueManager` |
| Events/listeners | `Illuminate\Events\Dispatcher::dispatch`, `listen`, `invokeListeners` |

Lần theo code và tests trong `vendor/laravel/framework` của patch ứng dụng. Tên class/method nội bộ có thể thay đổi; đây là điểm tìm kiếm chứ không phải API contract vĩnh viễn.

## Lab

[Strategy + container + Pipeline](../../examples/labs/architecture-patterns/README.md) xây resolver phí vận chuyển có hai implementation, compose bằng container tags, chạy validation và shipping calculation qua pipeline, kèm tests.

## Tự kiểm tra

1. Một lời gọi facade được forward qua những bước nào? Facade accessor trả về gì?
2. Manager và Strategy khác nhau ở trách nhiệm nào trong ví dụ Cache?
3. Khi nào Pipeline dễ mở rộng hơn service tường minh, và khi nào không?
4. Listener nào có thể chạy hai lần hoặc chạy trước commit? Cách bảo vệ?
5. Lớp abstraction nào trong code của bạn chỉ forward call mà không tạo boundary/test seam?

## Tài liệu Laravel 13

- [Facades](https://laravel.com/docs/13.x/facades) · [Contracts](https://laravel.com/docs/13.x/contracts) · [Service Container](https://laravel.com/docs/13.x/container) · [Providers](https://laravel.com/docs/13.x/providers)
- [Pipeline helper](https://laravel.com/docs/13.x/helpers#pipeline) · [Events](https://laravel.com/docs/13.x/events) · [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)
- [Facade source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Support/Facades/Facade.php) · [Router source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Routing/Router.php)
