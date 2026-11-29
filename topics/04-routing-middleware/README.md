# Định tuyến, middleware, exception và response

> Ưu tiên Laravel 13.44.1 (PHP 8.3+); tham chiếu Laravel 12.x (PHP 8.2+) · Source/docs đối chiếu 29-11-2026; chưa chạy ứng dụng mẫu
> **Phạm vi bài học:** theo request qua router, pipeline và exception boundary; tra chữ ký API, route metadata và response helpers trong [API Catalog · HTTP/Security](../../api-catalog/02-http-security/authorization-and-routing.md). Quy ước ở [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Từ request đến response

Router không chỉ ánh xạ URL. Nó match method/path, gắn route parameters, áp middleware pipeline, thực thi destination rồi chuẩn hóa kết quả thành HTTP response. Middleware có thể kết thúc request sớm hoặc thay đổi cả request đi vào lẫn response đi ra.

```mermaid
sequenceDiagram
    participant K as HTTP Kernel / entrypoint
    participant R as Router
    participant M1 as Middleware A
    participant M2 as Middleware B
    participant C as Controller
    K->>R: dispatch(request)
    R->>R: match method + URI
    R->>M1: handle(request, next)
    M1->>M2: next(request)
    M2->>C: next(request)
    C-->>M2: response
    M2-->>M1: response
    M1-->>K: response
```

## Khớp route, binding và pipeline

1. Laravel nạp route từ các file đã cấu hình; route cache thay đổi đường nạp, không thay ngữ nghĩa route.
2. Router tìm route khớp HTTP method và URI. Không khớp sẽ trả not-found exception/response.
3. Route parameters được trích xuất; middleware aliases/groups và middleware theo route được resolve, sắp thứ tự theo cấu hình app/framework.
4. `SubstituteBindings` có thể resolve implicit model parameters. Không tìm thấy model thường phát sinh not-found; custom binding có thể thay đổi hành vi.
5. Pipeline bọc destination. Phần trước `$next` chạy theo chiều vào; phần sau `$next` unwind theo chiều ngược lại.
6. Giá trị controller trả về được chuyển thành response. Exception đi tới exception handling để tạo HTTP response.

Không suy ra thứ tự middleware cuối cùng từ thứ tự khai báo route. Laravel 11+ cấu hình middleware trong `bootstrap/app.php`; skeleton cũ thường dùng `app/Http/Kernel.php`. Middleware priority, exclusions và terminable middleware có thể làm flow khác; hãy xem version đang cài.

Laravel 13 bổ sung cách khai báo middleware/authorization bằng attributes. Dù khai báo nằm ở controller hay route, vẫn phải xác minh middleware order và policy được thực thi trên resource đúng. Chữ ký, parameter mapping và hỗ trợ theo version nằm trong [Authorization/Routing API catalog](../../api-catalog/02-http-security/authorization-and-routing.md).

## Hợp đồng middleware và vị trí áp dụng

```php
public function handle(Request $request, Closure $next): Response
{
    // Chạy trước middleware/controller phía sau.
    $response = $next($request);
    // Chạy sau khi nhận response; có thể đổi header/status/body.
    return $response;
}
```

Dùng global middleware cho các concern HTTP xuyên suốt, group cho nhóm route dùng chung và route middleware cho chính sách theo route. Authentication không thay authorization: user đã đăng nhập vẫn cần được kiểm tra quyền trên resource. Middleware không nên lặp lại validation/business rules hoặc che khuất transaction. Nếu trả response mà không gọi `$next`, các bước phía sau sẽ không chạy.

## Binding và chuyển đổi response

Implicit binding ánh xạ tham số route có kiểu sang model theo key; custom key và scoped/nested binding thay đổi phạm vi tìm kiếm. Chuỗi, array/JSON-serializable value, view, redirect hoặc `Response` tường minh có thể đi qua các nhánh response factory khác nhau. Chọn response contract của endpoint và đặt status/header có chủ đích.

Laravel 13 bổ sung các HTTP method/representation metadata nhưng mỗi method vẫn phải được xem qua contract của proxy, CSRF, caching và output security. Route metadata là dữ liệu mô tả, không phải cơ chế authorization. Chi tiết `QUERY`, Markdown negotiation, metadata merge và route-cache compatibility thuộc [Authorization/Routing API catalog](../../api-catalog/02-http-security/authorization-and-routing.md) và [HTTP/Response catalog](../../api-catalog/02-http-security/http-client-and-responses.md).

## Luồng xử lý exception

Exception có thể phát sinh trong binding, middleware, controller, render view hoặc chuẩn bị response. Exception handler áp dụng chính sách ghi nhận và render lỗi, gồm cả content negotiation. Các ánh xạ thường gặp: validation thành redirect/session errors hoặc JSON 422; authentication thành redirect/401; authorization thành 403; model không tồn tại thành 404; lỗi chưa xử lý thành 500. Cấu hình, loại request, chế độ debug và version có thể làm chi tiết khác nhau.

Không để lộ stack trace hoặc secret trong production. Đừng bắt `Throwable` chỉ để trả 200: giữ đúng semantics status, ghi log có ngữ cảnh và chỉ ánh xạ lỗi tại boundary nơi ứng dụng bổ sung được ý nghĩa. Catch bên trong transaction có thể vô tình biến thất bại thành thành công nếu không ném lại exception hoặc rollback tường minh.

## Bản đồ mã nguồn

| Mối quan tâm | Điểm bắt đầu mã nguồn | Cần xác minh |
| --- | --- | --- |
| Dispatch | `Illuminate\Routing\Router::dispatch` / `dispatchToRoute` | Gắn route vào request và khởi chạy dispatch |
| Match | `Illuminate\Routing\RouteCollection::match` | Khớp method/URI và xử lý 404/405 |
| Pipeline | `Illuminate\Routing\Router::runRouteWithinStack`; `Illuminate\Pipeline\Pipeline` | Thứ tự middleware và truyền exception |
| Parameters | `Illuminate\Routing\RouteParameterBinder` | Tham số route thô và đã chuyển đổi |
| Implicit binding | `Illuminate\Routing\Middleware\SubstituteBindings` và `ImplicitRouteBinding` | Tìm model, binding có scope, not-found |
| Gọi controller | `Illuminate\Routing\ControllerDispatcher` | Phân giải dependency/argument qua container |
| Exception response | `Illuminate\Foundation\Exceptions\Handler` (tùy version) | Ghi nhận/render lỗi và content negotiation |
| Chuyển đổi response | `Illuminate\Routing\Router::prepareResponse` | Chuyển kết quả controller thành response Symfony/Laravel |

Class và ranh giới method có thể thay đổi. Dùng `vendor/laravel/framework` hoặc mã nguồn đã pin của [routing 12.x](https://github.com/laravel/framework/tree/12.x/src/Illuminate/Routing) và [foundation exception 12.x](https://github.com/laravel/framework/tree/12.x/src/Illuminate/Foundation/Exceptions).

## Bài thực hành

[Lab middleware, model binding và ánh xạ exception thành response](../../examples/labs/routing-exception/README.md) có request ID để trace, route binding model, tình huống 404/422/403 và ví dụ kiểm thử tích hợp.

## Danh sách gỡ lỗi

- Route không khớp: chạy `php artisan route:list -v`, đối chiếu method, prefix, domain, constraints và route cache.
- Middleware không chạy: kiểm tra danh sách middleware đã resolve, alias/group/exclusion và thứ tự của route.
- Model binding trả 404: kiểm tra tên/kiểu parameter, key, soft-delete, scope và ràng buộc tenant.
- Request JSON lại bị redirect: kiểm tra `Accept: application/json` và nhánh render exception.
- Response bị sửa ngoài dự kiến: ghi log trước/sau `$next`, kiểm tra terminable middleware và bước chuyển exception.

## Tự kiểm tra

Vẽ nhánh no-match, early middleware response, normal response, binding failure và controller exception. Với mỗi nhánh, ghi status, nơi chuyển đổi và test quan sát được. Giải thích vì sao middleware A vào trước nhưng unwind sau middleware B.

## Tham khảo

- [Routing 13.x](https://laravel.com/docs/13.x/routing) · [Middleware 13.x](https://laravel.com/docs/13.x/middleware) · [Errors 13.x](https://laravel.com/docs/13.x/errors)
- [Router source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Routing/Router.php) · [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)
- [Response Markdown và request negotiation](https://laravel.com/docs/13.x/responses#markdown-responses) · [API catalog: các API Laravel 13](../../api-catalog/07-laravel-13-additions/laravel-13-lesser-known-apis.md)
- [Laravel Framework changelog: Route Metadata Support](https://laravel.com/framework/docs/changelog?page=4)
- [Routing 12.x](https://laravel.com/docs/12.x/routing) · [Middleware 12.x](https://laravel.com/docs/12.x/middleware) · [Errors 12.x](https://laravel.com/docs/12.x/errors)
- [Router source 12.x](https://github.com/laravel/framework/blob/12.x/src/Illuminate/Routing/Router.php) · [Pipeline source 12.x](https://github.com/laravel/framework/blob/12.x/src/Illuminate/Pipeline/Pipeline.php)
