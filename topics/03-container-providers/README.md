# Container và Service Providers

> Ưu tiên Laravel 13.44.1 (PHP 8.3+); tham chiếu Laravel 12.x (PHP 8.2+) · Source/docs đối chiếu 29-11-2026; chưa chạy ứng dụng mẫu

> **Phạm vi bài học:** hiểu resolution flow, lifetime và composition root; tra binding attributes/contextual API cụ thể trong [API Catalog · Container](../../api-catalog/08-core-runtime-apis/container-providers-and-resolution.md). Quy ước ở [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Câu hỏi

Khi controller khai báo một interface trong constructor, ai chọn implementation, lúc nào object được tạo, và vì sao một số object được tái sử dụng?

## Mô hình

Service container là registry và object factory. Nó ánh xạ abstraction sang concrete type, phân tích constructor để dựng dependency graph, rồi trả object cho caller. Service provider là điểm cấu hình container và tích hợp dịch vụ khi ứng dụng bootstrap. Provider không phải container và `register()` không phải nơi thực hiện công việc cần dependency của provider khác.

```mermaid
sequenceDiagram
    participant Boot as Bootstrap
    participant P as ServiceProvider
    participant C as Container
    participant R as Router/controller resolver
    participant S as Application service
    Boot->>P: register()
    P->>C: bind(interface, implementation)
    Boot->>P: boot()
    R->>C: make(controller)
    C->>C: reflect constructor và resolve graph
    C->>S: tạo implementation
    C-->>R: controller đã inject dependency
```

## Binding và vòng đời

| API | Khi resolve | Dùng khi | Cần chú ý |
| --- | --- | --- | --- |
| `bind(A, B)` | Có thể dựng B mỗi lần | Dependency stateless hoặc cần instance riêng | Không đảm bảo một instance cho nhiều resolve |
| `singleton(A, B)` | Giữ một instance trong container | Client/config immutable dùng chung | Trạng thái mutable có thể rò giữa request trong worker dài hạn |
| `scoped(A, B)` | Một instance trong scope lifecycle hiện hành | Dữ liệu/request-scoped trong worker | Xác minh semantics theo version và runtime |
| `instance(A, $obj)` | Luôn trả object đã cho | Test hoặc tích hợp object dựng sẵn | Container không sở hữu quá trình dựng |

`make()` resolve object; `bound()` kiểm tra key; contextual binding chọn implementation theo consumer. Primitive constructor arguments cần binding tường minh hoặc cấu hình phù hợp. Circular dependency không thể được giải bằng cách đổi `bind` sang `singleton`; hãy phá vòng phụ thuộc ở thiết kế.

### Contextual binding và factory cho lựa chọn theo use case

Contextual binding hợp lý khi hai consumer cần implementation khác nhau nhưng cùng contract. Với lựa chọn thay đổi theo từng request/tenant, không biến container thành resolver dựa trên global mutable state; inject factory/resolver tường minh để quyết định kiểm thử được:

```php
$this->app->when(AdminExportController::class)
    ->needs(ReportFormatter::class)
    ->give(CsvReportFormatter::class);

$this->app->when(PublicReportController::class)
    ->needs(ReportFormatter::class)
    ->give(JsonReportFormatter::class);
```

Đây là cấu hình theo consumer, không phải theo user hiện tại. Nếu implementation được chọn theo locale, tenant hoặc feature flag runtime, truyền context vào factory/use case; singleton không nên capture request/user lúc resolve đầu tiên.

### Lifetime trong worker dài hạn

`singleton` là một instance trong vòng đời container; với Octane/queue worker, vòng đời đó có thể kéo dài qua nhiều request/job. `scoped` được flush theo lifecycle scope framework quản lý, phù hợp request/job context hơn nhưng không thay quy tắc tránh giữ dữ liệu nhạy cảm. Không inject scoped dependency vào singleton rồi lưu lại: singleton có thể giữ object scope cũ. Dùng dependency stateless, truyền scope vào method, hoặc để consumer có lifecycle phù hợp. Kiểm thử nhiều request/job nối tiếp trên cùng worker.

## Vòng đời service provider

1. Laravel bootstrap và đăng ký provider theo cấu hình ứng dụng/framework.
2. `register()` khai báo bindings/macros/configuration thuần, tránh gọi service chưa sẵn sàng.
3. Sau khi đăng ký, `boot()` chạy cho công việc cần dịch vụ đã được đăng ký như đăng ký observer, view composer hoặc route-related integration.
4. Khi router/controller cần một class, container dựng constructor graph và inject dependency.

Thứ tự provider có ý nghĩa khi provider có phụ thuộc thứ tự; ưu tiên dependency injection và deferred integration thay cho giả định thứ tự ngẫu nhiên. Laravel có package discovery và provider framework riêng; source map phía dưới là điểm bắt đầu, không phải call graph đầy đủ.

## Bản đồ mã nguồn để tự xác minh

| Bước | Class/method | Trách nhiệm | Nơi kiểm tra |
| --- | --- | --- | --- |
| Khởi tạo application | `Illuminate\Foundation\Application` | Application đồng thời cung cấp container | `src/Illuminate/Foundation/Application.php` |
| Đăng ký provider | `Illuminate\Foundation\Application::register` | Khởi tạo/đăng ký provider | Cùng file; lần theo bootstrapper của phiên bản |
| Resolve | `Illuminate\Container\Container::make` / `resolve` | Chọn concrete, dựng dependency | `src/Illuminate/Container/Container.php` |
| Binding | `bind`, `singleton`, `scoped` | Lưu factory và lifetime | `Container.php` |
| Constructor injection | `resolveDependencies` | Resolve class/primitive parameters | `Container.php` |
| App provider | `App\Providers\AppServiceProvider` | Binding của ứng dụng | `app/Providers/AppServiceProvider.php` |

Source path là tên lớp/path dự kiến; so sánh với `vendor/laravel/framework` đúng version. Không suy ra thứ tự chính xác từ bảng này.

## Lab: thay adapter bằng fake

Xem [lab container/provider](../../examples/labs/container-provider/README.md). Lab đăng ký interface, inject vào controller và thay adapter trong test; không cần gọi mạng.

## Lỗi thường gặp và cách gỡ lỗi

- `Target [...] is not instantiable`: interface/abstract chưa bind hoặc binding sai namespace. Đặt breakpoint ở consumer và `Container::resolve`.
- `Unresolvable dependency resolving [...]`: constructor có scalar không cấu hình được; inject config object/factory.
- Dependency nhận config cũ: singleton đã được resolve trước khi cấu hình hoàn tất.
- Test pass riêng, fail cả suite: singleton giữ trạng thái; reset/fake container đúng lifecycle.
- Worker dài hạn rò dữ liệu người dùng: xem lại singleton mutable và scoped services; chạy hai request khác nhau cùng worker.

## Đánh đổi và câu hỏi tự kiểm tra

DI tường minh giúp thay thế/test dễ hơn nhưng tăng số abstraction và wiring. Facade tiện cho API framework nhưng làm dependency ít hiển thị. Giải thích được consumer nào chọn implementation; dự đoán số instance của từng binding; xác định trách nhiệm nào thuộc `register()` và `boot()`.

## Tham khảo

- [Service Container 13.x](https://laravel.com/docs/13.x/container) · [Service Providers 13.x](https://laravel.com/docs/13.x/providers) · [Laravel PHP support matrix](https://laravel.com/docs/13.x/releases#support-policy)
- [Container source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Container/Container.php) · [Application source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Application.php)
- [Service Container 12.x](https://laravel.com/docs/12.x/container) · [Service Providers 12.x](https://laravel.com/docs/12.x/providers)
- [Container source 12.x](https://github.com/laravel/framework/blob/12.x/src/Illuminate/Container/Container.php) · [Application source 12.x](https://github.com/laravel/framework/blob/12.x/src/Illuminate/Foundation/Application.php)
