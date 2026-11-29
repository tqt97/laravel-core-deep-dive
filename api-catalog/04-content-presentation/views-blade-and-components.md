# Views, Blade và component APIs

> Laravel 13.x · Đối chiếu docs chính thức ngày 29-11-2026. View là presentation boundary: không đặt authorization, truy vấn nặng hoặc business mutation trong template/composer.

## Tạo và chọn view

```php
return view('orders.show', [
    'order' => $order,
    'canRefund' => $request->user()->can('refund', $order),
]);
```

| API | Kết quả | Dùng khi / lưu ý |
| --- | --- | --- |
| `view($name, $data)` / `View::make(...)` | View object | Render response Blade; truyền DTO/allowlist data cần thiết |
| `View::exists($name)` | `bool` | Kiểm tra view override/plugin có tồn tại |
| `View::first([$custom, $default], $data)` | View object đầu tiên tồn tại | Package/theme fallback; danh sách fallback phải đáng tin cậy |
| `View::renderWhen($condition, $name, $data)` | Rendered string hoặc rỗng theo API | Chỉ dùng khi caller thật sự cần HTML string, không thay response view |
| `view(...)->with($key, $value)` | View object | Chaining data; `with` không phải nơi kiểm soát allowlist |

Controller nên resolve resource/authorize, sau đó truyền presentation data rõ ràng. Template không nên tự gọi query builder hoặc service mutation; điều đó làm query count, failure behavior và policy khó nhìn thấy ở route boundary.

## `View::share`, composer và creator

```php
// ServiceProvider::boot(): dữ liệu scalar/nhẹ dùng trên mọi view.
View::share('brandName', config('app.name'));

View::composer('layouts.navigation', NavigationComposer::class);
```

- `View::share` đặt data cho nhiều view; chỉ chia sẻ giá trị nhỏ, ổn định. Đừng share toàn bộ authenticated model/request state trong app long-lived.
- `View::composer` chạy khi view sắp được render; hợp để gom presentation data dùng lặp lại trên một nhóm view. Composer có thể render nhiều lần và tạo N+1 nếu query không được batch/cache.
- `View::creator` chạy khi view object được tạo, sớm hơn composer; chọn theo lifecycle cần thiết, không dùng thay dependency injection cho business service.
- Wildcard composer `'*'` ảnh hưởng mọi view, kể cả partials/nested renders; query bên trong sẽ khuếch đại chi phí.

Nếu navigation cần số unread, hãy tải aggregate có giới hạn hoặc truyền từ request data layer; không để composer query từng item trong loop. Test số query và các view render lồng nhau.

## Blade escaping: `{{ }}` và `{!! !!}`

```blade
<h1>{{ $post->title }}</h1>

{{-- Chỉ render raw HTML đã được sanitize bởi sanitizer đáng tin cậy --}}
<article>{!! $sanitizedHtml !!}</article>
```

`{{ }}` escape output theo HTML context, giúp giảm XSS khi hiển thị text. `{!! !!}` chủ động bỏ escaping; chỉ dùng với HTML đã sanitize bằng allowlist phù hợp. Trusted HTML storage vẫn có thể trở thành nguy hiểm khi sanitizer/policy đổi; cân nhắc sanitize lúc render theo policy hiện hành.

Escaping HTML text không tự bảo vệ mọi context: JavaScript, CSS, URL, event-handler attribute và JSON cần encoding phù hợp. Dùng `Js::from()` khi truyền data PHP an toàn vào JavaScript; không tự nối giá trị user vào `<script>`.

```blade
<script>
    const chartData = {{ Illuminate\Support\Js::from($chartData) }};
</script>
```

## Components, props, slots và attribute bag

Component class/anonymous component giúp tái sử dụng markup với contract props/slots:

```blade
<x-alert type="warning" class="mb-4" :message="$message">
    <x-slot:actions>
        <a href="{{ route('settings') }}">Mở cài đặt</a>
    </x-slot:actions>
</x-alert>
```

```blade
{{-- resources/views/components/alert.blade.php --}}
@props(['type' => 'info', 'message'])

<section {{ $attributes->class(['alert', "alert-{$type}"]) }}>
    <p>{{ $message }}</p>
    {{ $slot }}
    @isset($actions)
        <footer>{{ $actions }}</footer>
    @endisset
</section>
```

- `@props` phân định component data với HTML attributes còn lại; component class khai báo props qua constructor/public data.
- `@aware([...])` cho child component đọc prop được truyền tường minh vào parent; giá trị default trong `@props` của parent không tự truyền xuống child. Nếu child cần prop đó, truyền tường minh ở call site hoặc thiết kế contract component rõ.
- `$attributes->merge([...])` hợp nhất default HTML attributes; `class([...])`/`class()` hỗ trợ điều kiện class. Không interpolate raw user text vào attribute.
- `$slot` là nội dung chính; named slots giúp contract dễ đọc. Slot có attribute bag riêng khi cần.
- Component attribute bag là presentation API, không phải validator cho URL/class/style input. Whitelist kiểu/giá trị nếu attribute đến từ user.
- `::class` escape cú pháp Alpine/Vue colon binding để Blade không hiểu nhầm đó là PHP expression.

## Layouts, sections và stacks

| Blade API | Quan hệ | Hợp khi |
| --- | --- | --- |
| `@extends` + `@section` / `@yield` | Child cung cấp vùng cho parent layout | Page có một layout chính và các vùng cố định |
| Components + slots | Parent truyền cấu trúc/nội dung vào component | UI block có contract props/slots, tái sử dụng độc lập |
| `@push` + `@stack` | Nhiều partial thêm scripts/styles vào điểm render chung | Assets tùy theo page/component |
| `@include` | Render partial với data | Fragment đơn giản; không tạo component API đầy đủ |
| `@each` | Render view cho từng item, có empty view | Danh sách đơn giản; component/loop phù hợp hơn khi cần logic |

`@pushOnce`/`@once` tránh đăng ký asset/markup lặp trong lần render tree phù hợp; dùng identifier ổn định khi nhiều component push cùng nội dung. Không dựa stack như dependency loader có thứ tự bất kỳ: vị trí `@stack` quyết định HTML output order.

## Blade directives và logic

- `@can`, `@cannot`, `@auth`, `@guest` điều khiển hiển thị; đây là presentation, không thay authorization ở controller/route/action.
- `@error`, `@checked`, `@selected`, `@disabled` giảm boilerplate HTML form; vẫn validate ở request boundary.
- `@forelse` xử lý list rỗng ngay tại view; tránh gọi method gây query trong mỗi iteration.
- Custom `Blade::if()`/`Blade::directive()` tạo DSL toàn app; cần naming rõ, test compile/render và tránh directive thực thi I/O.
- `@php` cho phép PHP tùy ý trong template; giữ block ngắn, không biến view thành nơi chứa use case.

Trong Blade, tránh hidden side effects như mutate model, dispatch job hoặc gửi notification. Render có thể lặp trong test, nested view, error page hoặc fragment; side effect sẽ lặp ngoài dự kiến.

`Blade::render($template, $data)` compile Blade string tại runtime; vì template có directive/PHP executable, tuyệt đối không lấy template từ user/CMS không tin cậy. Truyền nội dung động qua `$data` rồi render bằng `{{ }}`; `deleteCachedView: true` chỉ quản lý file template tạm, không làm template an toàn hơn.

### Blade fragments cho Turbo/htmx

`@fragment` đặt ranh giới HTML có thể trả riêng; `fragmentIf()` chọn fragment theo request header, còn `fragments()` ghép nhiều vùng. Dùng cùng view/data authorization của response đầy đủ; fragment là cách cắt output, không phải endpoint permission hoặc cache isolation:

```blade
@fragment('user-list')
    <ul>
        @foreach ($users as $user)
            <li>{{ $user->name }}</li>
        @endforeach
    </ul>
@endfragment
```

```php
return view('dashboard', ['users' => $users])
    ->fragmentIf($request->hasHeader('HX-Request'), 'user-list');
```

Nếu response user-specific, giữ authorization/cache headers tương tự full page; không để reverse proxy cache fragment theo URL chung mà bỏ qua cookie/tenant variation.

## Cache và kiểm thử view

- `php artisan view:cache` compile view cho deploy; chạy sau khi artifact/config/dependencies đúng. `view:clear` xóa compiled view cache khi cần khôi phục.
- View cache chỉ là compiled templates, không phải response/data cache; không làm query/composer tự nhanh hơn.
- Dùng `$this->view('orders.show', $data)->assertSee(...)`/`assertViewHas(...)` để kiểm tra output contract; với XSS-sensitive data hãy assert giá trị đã escape.
- Component test kiểm tra props, slots, class merge và conditional output. Snapshot HTML rộng thường dễ nhiễu khi markup đổi.
- Ghi nhận query count khi render layouts/composers để bắt N+1; component lặp trong list là hotspot phổ biến.

## Chọn nhanh

- Page layout tổng thể: `@extends`/sections; reusable UI block có input contract: component/slots.
- Data áp dụng cho mọi view: `View::share` với giá trị nhẹ; data theo một nhóm view: composer, có query budget.
- Hiển thị text: `{{ }}`; raw HTML chỉ sau sanitization đáng tin cậy.
- Data PHP trong JS: `Js::from`; không tự nối chuỗi vào script.
- Thêm script theo component: `@push`/`@stack`, cân nhắc `@pushOnce` khi render lặp.

## Nguồn chính thức

- [Views](https://laravel.com/docs/13.x/views)
- [Blade Templates](https://laravel.com/docs/13.x/blade)
- [Blade Components](https://laravel.com/docs/13.x/blade#components)
- [Blade fragments và inline render](https://laravel.com/docs/13.x/blade#rendering-blade-fragments)
- [Testing Views](https://laravel.com/docs/13.x/http-tests#testing-views)
