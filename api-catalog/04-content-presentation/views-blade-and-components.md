# Views, Blade và component APIs

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample mô tả contract ở mức tài liệu, chưa chạy trong ứng dụng của repo. Hãy kiểm tra view cache, Blade compiler, auth policy, CSP và browser context trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Tạo và chọn view](#tao-va-chon-view)
- [`View::share`, composer và creator](#view-share-composer-va-creator)
- [Blade escaping: `{{ }}` và `{!! !!}`](#blade-escaping-va)
- [Components, props, slots và attribute bag](#components-props-slots-va-attribute-bag)
- [Layouts, sections và stacks](#layouts-sections-va-stacks)
- [Blade directives và logic](#blade-directives-va-logic)
- [Cache và kiểm thử view](#cache-va-kiem-thu-view)
- [Chọn nhanh](#chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `view()` / `View::make()` | Tạo view response từ template và data | Data được truyền vào view; không tự giải quyết authorization/query budget |
| `View::share()` | Chia sẻ giá trị cho nhiều view | Global presentation state; dễ tạo coupling |
| `Blade::if()` | Đăng ký conditional directive | Predicate chỉ nên đọc state và trả boolean |
| `Blade::directive()` | Mở rộng Blade compiler | Sinh PHP code; cần test và escaping rõ |
| `Blade::render()` | Render Blade string runtime | Chỉ dùng template tin cậy; không nhận source từ user |
| `fragmentIf()` / `fragments()` | Trả một hoặc nhiều vùng HTML | Output shaping, không phải permission/cache isolation |
| `fragment(...)` | Trả một fragment cố định của view | Cần authorization/cache variation giống full response |
| `Js::from()` | Serialize data PHP vào JavaScript | Chỉ truyền allowlist field, không nhúng secret/model graph |
| `assertViewHas()` | Kiểm tra view data trong test | Không thay assert HTML/escaping/browser behavior |

## Tạo và chọn view

```php
return view('orders.show', [
    'order' => $order,
    'canRefund' => $request->user()->can('refund', $order),
]);
// Output: controller trả view với presentation data đã authorize; template không tự query/mutate.
```

#### `view($name, $data)` / `View::make(...)`

```php
$view = View::make('orders.show', ['order' => $order]);
return $view->with('canRefund', $request->user()->can('refund', $order));
// Output: View instance giữ template/data; response rendering xảy ra khi framework trả view.
```

**Bản chất.** `view()` là helper tạo view response/instance, còn `View::make()` là factory facade-level cho cùng boundary. Cả hai chỉ transport data vào template; chúng không tự query, authorize hay cache response.

**Khi dùng.** Dùng `view()` ở controller cho response thông thường; dùng `View::make()` khi cần thao tác view instance trước khi return hoặc trong abstraction presentation. Truyền DTO/allowlist thay vì cả aggregate graph.

> [!NOTE]
> Oracle là policy/query đã chạy trước khi view được tạo và template nhận đúng data shape; view test không được coi là bằng chứng authorization hoặc browser rendering.

#### `View::with($key, $value)`

```php
$view = View::make('orders.show', ['order' => $order])
    ->with('canRefund', $request->user()->can('refund', $order));
return $view;
// Output: key `canRefund` được thêm vào data của view instance hiện tại; không trở thành global view state.
```

**Bản chất.** `with()` thêm hoặc thay một key trên view instance đang được tạo; nó khác `View::share()` ở phạm vi request/view, không tự validate allowlist hay authorize giá trị.

**Khi dùng.** Dùng cho presentation data nhỏ thuộc đúng view response. Nếu nhiều controller/partial cùng cần data, chọn explicit view model hoặc composer có query budget rõ thay vì chain `with()` rải rác.

> [!NOTE]
> Oracle là cùng view khác request không nhìn thấy key đã `with()` ở request trước; key collision phải được test vì giá trị thêm sau có thể ghi đè data cùng tên. `with()` không phải dependency injection hoặc policy boundary.

| API | Kết quả | Dùng khi / lưu ý |
| --- | --- | --- |
| `view($name, $data)` / `View::make(...)` | View object | Render response Blade; truyền DTO/allowlist data cần thiết |
| `View::exists($name)` | `bool` | Kiểm tra view override/plugin có tồn tại |
| `View::first([$custom, $default], $data)` | View object đầu tiên tồn tại | Package/theme fallback; danh sách fallback phải đáng tin cậy |
| `View::renderWhen($condition, $name, $data)` | Rendered string hoặc rỗng theo API | Chỉ dùng khi caller thật sự cần HTML string, không thay response view |
| `view(...)->with($key, $value)` | View object | Chaining data; `with` không phải nơi kiểm soát allowlist |

#### `View::exists(...)`

```php
if (View::exists('themes.'.$theme.'.orders.show')) {
    return view('themes.'.$theme.'.orders.show', $data);
}
// Output: boolean chỉ cho biết view name có thể được resolve; không render view.
```

**Bản chất.** `View::exists()` kiểm tra khả năng resolve view name trong các view paths hiện tại. Nó không kiểm tra authorization, data contract hay việc render có throw do template lỗi.

**Khi dùng.** Dùng cho theme/package fallback với danh sách view server-controlled. Không nhận view name tùy ý từ request để tránh path/view probing hoặc chọn template ngoài policy.

> [!NOTE]
> Oracle là fallback chỉ chọn view trong allowlist và view tồn tại nhưng render lỗi vẫn đi qua error path riêng. `true` không phải bằng chứng template tương thích với `$data`.

#### `View::first(...)`

```php
return View::first(
    ['themes.'.$theme.'.orders.show', 'orders.show'],
    $data,
);
// Output: view đầu tiên resolve được được chọn; candidate được đánh giá theo thứ tự.
```

**Bản chất.** `View::first()` kết hợp view resolution và fallback ordering. Nó không merge hai template, không validate theme name và không biến fallback thành feature flag an toàn.

**Khi dùng.** Dùng cho override theo package/theme với candidate names do server kiểm soát. Giữ fallback deterministic để deploy không thay đổi UI âm thầm.

> [!WARNING]
> Oracle là custom view tồn tại thì default không render; khi custom thiếu, default phải tương thích cùng data contract. Không để user tự đưa candidate view name.

#### `View::renderWhen(...)`

```php
$html = View::renderWhen(
    $request->boolean('include_summary'),
    'orders._summary',
    ['order' => $order],
);
// Output: rendered string chỉ được tạo khi condition đúng; condition false trả output rỗng theo contract API.
```

**Bản chất.** `renderWhen()` tạo HTML string có điều kiện, khác `view()` ở chỗ caller nhận rendered content thay vì view response. Nó không tự escape ngoài behavior của template và không thay authorization.

**Khi dùng.** Dùng cho email/fragment/composed markup khi caller thật sự cần string. Với HTTP page response, trả view trực tiếp để giữ response/header/cache contract rõ.

> [!NOTE]
> Oracle là condition false không query/mutate trong template và condition true render đúng data shape. Không dùng rendered string làm nơi chứa business side effect.

Controller nên resolve resource/authorize, sau đó truyền presentation data rõ ràng. Template không nên tự gọi query builder hoặc service mutation; điều đó làm query count, failure behavior và policy khó nhìn thấy ở route boundary.

## `View::share`, composer và creator

#### `View::share`

```php
// ServiceProvider::boot(): dữ liệu scalar/nhẹ dùng trên mọi view.
View::share('brandName', config('app.name'));

View::composer('layouts.navigation', NavigationComposer::class);
// Output: view bất kỳ đọc được brandName; navigation composer chỉ chạy khi layout navigation được render.
```

**Bản chất.** `View::share()` ghi global presentation data, còn `View::composer()` đăng ký callback/class chạy khi view matching được render. Hai API khác lifecycle và phạm vi; composer không phải dependency injection cho domain service.

**Khi dùng.** Share scalar/config ổn định; dùng composer cho data dùng chung theo nhóm view và truyền trực tiếp data theo trang khi có ownership rõ.

> [!NOTE]
> Oracle là view thường nhận `brandName`, còn composer không chạy khi `layouts.navigation` không xuất hiện. Dữ liệu theo user/tenant phải được scope theo request và không được rò sang long-lived worker.

#### `View::composer(...)`

```php
View::composer('layouts.navigation', NavigationComposer::class);
// Output: NavigationComposer được gọi khi matching view được tạo/render theo view lifecycle.
```

**Bản chất.** View composer là hook presentation chạy cho view đã đăng ký, thường để chuẩn bị data dùng lặp lại. Nó có thể chạy nhiều lần trong một response nếu partial được render nhiều lần.

**Khi dùng.** Dùng cho aggregate nhẹ, query đã batch và data ownership rõ của một nhóm view. Với page-specific data, truyền từ controller/service để query budget nhìn thấy ở call site.

> [!WARNING]
> Oracle là render nested/loop không làm query count tăng theo số item; composer throw phải đi qua error policy của response. Không đặt mutation/dispatch trong composer vì render có thể lặp.

#### `View::creator(...)`

```php
View::creator('orders.show', function ($view): void {
    $view->with('renderVersion', config('app.version'));
});
// Output: callback chạy khi view instance được tạo, trước khi template render.
```

**Bản chất.** View creator chạy sớm hơn composer, tại thời điểm view object được tạo. Nó phù hợp metadata/presentation setup, không phải nơi hydrate domain state hoặc thay constructor dependency injection.

**Khi dùng.** Dùng `creator()` cho metadata/presentation default phải có ngay khi view instance được tạo, chẳng hạn feature flag hiển thị hoặc label tĩnh. Nếu data phụ thuộc query/render context, chuyển sang composer hoặc truyền explicit để lifecycle và query budget nhìn thấy được.

> [!NOTE]
> Oracle là creator chạy cả khi view chưa render xong hoặc render bị bỏ; side effect của callback vì vậy không được coi là “view đã hiển thị cho user”.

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
{{-- Output: title được HTML-escape; chỉ HTML đã sanitize mới đi qua raw output. --}}
```

#### `{{ $value }}`

```blade
<p>{{ $comment }}</p>
{{-- Output: ký tự HTML trong comment được escape thành text. --}}
```

**Bản chất.** `{{ }}` là escaped output cho HTML text context. Nó giảm XSS ở đúng HTML text sink nhưng không tự xử lý URL, CSS, JavaScript hay authorization.

**Khi dùng.** Dùng cho text mặc định trong Blade. Với JavaScript/JSON, dùng `Js::from()`; với URL, dùng URL builder/attribute policy thay vì nối chuỗi raw.

> [!WARNING]
> Oracle là input chứa `<script>` chỉ xuất hiện như text trong HTML; test riêng các sink khác vì escaping HTML text không bảo vệ mọi context.

#### `{!! $html !!}`

```blade
<article>{!! $sanitizedHtml !!}</article>
{{-- Output: HTML được render raw; mọi safety guarantee phụ thuộc sanitizer/allowlist trước đó. --}}
```

**Bản chất.** `{!! !!}` cố ý bỏ escaping. Nó phù hợp với HTML đã được sanitize và có ownership/policy rõ; framework không thể biết string đã trusted hay chưa.

**Khi dùng.** Chỉ dùng cho output từ sanitizer/renderer server-controlled. Không dùng trực tiếp với user input, translation chưa kiểm soát hoặc Markdown chưa qua policy.

> [!WARNING]
> Oracle là payload chứa event handler, unsafe URL và raw tag bị sanitizer loại bỏ trước khi tới Blade. Nếu không có sanitizer evidence, dùng `{{ }}`.

`{{ }}` escape output theo HTML context, giúp giảm XSS khi hiển thị text. `{!! !!}` chủ động bỏ escaping; chỉ dùng với HTML đã sanitize bằng allowlist phù hợp. Trusted HTML storage vẫn có thể trở thành nguy hiểm khi sanitizer/policy đổi; cân nhắc sanitize lúc render theo policy hiện hành.

Escaping HTML text không tự bảo vệ mọi context: JavaScript, CSS, URL, event-handler attribute và JSON cần encoding phù hợp. Dùng `Js::from()` khi truyền data PHP an toàn vào JavaScript; không tự nối giá trị user vào `<script>`.

```blade
<script>
    const chartData = {{ Illuminate\Support\Js::from($chartData) }};
</script>
{{-- Output: chartData được serialize cho JavaScript mà không nối chuỗi thủ công. --}}
```

## Components, props, slots và attribute bag

Component class/anonymous component giúp tái sử dụng markup với contract props/slots:

```blade
<x-alert type="warning" class="mb-4" :message="$message">
    <x-slot:actions>
        <a href="{{ route('settings') }}">Mở cài đặt</a>
    </x-slot:actions>
</x-alert>
{{-- Output: component nhận props, slot và attributes; attribute bag được merge tại component boundary. --}}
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
{{-- Output: message được escape, slot giữ markup con và class được merge theo policy component. --}}
```

- `@props` phân định component data với HTML attributes còn lại; component class khai báo props qua constructor/public data.
- `@aware([...])` cho child component đọc prop được truyền tường minh vào parent; giá trị default trong `@props` của parent không tự truyền xuống child. Nếu child cần prop đó, truyền tường minh ở call site hoặc thiết kế contract component rõ.
- `$attributes->merge([...])` hợp nhất default HTML attributes; `class([...])`/`class()` hỗ trợ điều kiện class. Không interpolate raw user text vào attribute.
- `$slot` là nội dung chính; named slots giúp contract dễ đọc. Slot có attribute bag riêng khi cần.
- Component attribute bag là presentation API, không phải validator cho URL/class/style input. Whitelist kiểu/giá trị nếu attribute đến từ user.
- `::class` escape cú pháp Alpine/Vue colon binding để Blade không hiểu nhầm đó là PHP expression.

#### `@props([...])`

```blade
@props(['type' => 'info', 'message'])

<div class="alert alert-{{ $type }}">
    {{ $message }}
</div>
{{-- Output: type/message là component data; attributes còn lại nằm trong $attributes. --}}
```

**Bản chất.** `@props` khai báo input contract cho anonymous component và tách prop khỏi HTML attribute bag. Default chỉ áp dụng trong component đó, không tự truyền prop cho child component.

**Khi dùng.** Dùng cho component nhỏ có props rõ ràng. Validate/normalize giá trị ở component class hoặc caller; không coi `@props` là request validation.

> [!NOTE]
> Oracle là prop thiếu bắt buộc hoặc sai type có outcome rõ, caller attributes không bị nuốt vào message và text prop được escape khi render.

#### `@aware([...])`

```blade
{{-- Parent component --}}
<x-menu color="indigo">
    <x-menu.item>Invoices</x-menu.item>
</x-menu>

{{-- Child component --}}
@aware(['color'])
<a class="text-{{ $color }}-600">{{ $slot }}</a>
{{-- Output: child đọc được color khi parent truyền tường minh qua component context. --}}
```

**Bản chất.** `@aware` cho child component đọc prop từ parent component context; nó không đọc arbitrary variable của view và default của parent không tự trở thành giá trị aware nếu chưa truyền đúng contract.

**Khi dùng.** Dùng cho component tree như menu/item cần shared visual context. Nếu child phụ thuộc authorization/business state, truyền data rõ hoặc dùng policy ở ngoài component tree.

> [!WARNING]
> Oracle là child render độc lập phải có fallback khi không nằm trong parent aware context; không dùng `@aware` làm hidden dependency cho dữ liệu bảo mật.

#### `$attributes->merge(...)`

```blade
<button {{ $attributes->merge(['type' => 'button'])->class(['btn', 'btn-primary' => $primary]) }}>
    {{ $slot }}
</button>
{{-- Output: default attribute/class được merge; caller override phải tuân component contract. --}}
```

**Bản chất.** Attribute bag gom các HTML attributes chưa được nhận như component prop; `merge()` đặt default còn `class()` hợp nhất class theo rule của component. Đây không phải validator cho arbitrary attribute.

**Khi dùng.** Dùng để tạo component có API HTML nhất quán. Whitelist/normalize `href`, `target`, `data-*` và style nếu caller có thể chịu ảnh hưởng từ user input.

> [!NOTE]
> Oracle là caller override không thể đổi `type`/class theo cách phá contract hoặc chèn unsafe attribute; test cả default, override và slot escaping.

## Layouts, sections và stacks

| Blade API | Quan hệ | Hợp khi |
| --- | --- | --- |
| `@extends` + `@section` / `@yield` | Child cung cấp vùng cho parent layout | Page có một layout chính và các vùng cố định |
| Components + slots | Parent truyền cấu trúc/nội dung vào component | UI block có contract props/slots, tái sử dụng độc lập |
| `@push` + `@stack` | Nhiều partial thêm scripts/styles vào điểm render chung | Assets tùy theo page/component |
| `@include` | Render partial với data | Fragment đơn giản; không tạo component API đầy đủ |
| `@each` | Render view cho từng item, có empty view | Danh sách đơn giản; component/loop phù hợp hơn khi cần logic |

#### `@extends` và `@section`

```blade
{{-- resources/views/orders/show.blade.php --}}
@extends('layouts.app')

@section('content')
    <h1>{{ $order->number }}</h1>
@endsection
{{-- Output: child view cung cấp content section cho layout parent. --}}
```

**Bản chất.** `@extends` chọn parent layout và `@section` ghi vùng nội dung mà `@yield` của parent đọc. Đây là compile-time view composition, không phải component props contract.

**Khi dùng.** Dùng cho page-level layout có vùng cố định. Với block UI tái sử dụng độc lập, component/slot thường làm ownership và input contract rõ hơn.

> [!NOTE]
> Oracle là section name khớp `@yield` và layout không mất default content khi section optional. Đổi tên section là breaking change đối với layout/view pair.

#### `@push` và `@stack`

```blade
{{-- child component/page --}}
@push('scripts')
    <script src="{{ Vite::asset('resources/js/order-chart.js') }}"></script>
@endpush

{{-- layout --}}
@stack('scripts')
{{-- Output: script được chèn tại vị trí stack; thứ tự render phụ thuộc view tree. --}}
```

**Bản chất.** `@push` ghi markup vào named stack, còn `@stack` quyết định vị trí output. Stack không phải dependency graph và không tự deduplicate nội dung khi component render lặp.

**Khi dùng.** Dùng cho asset/inline script phụ thuộc page/component. Đặt `@stack` ở vị trí layout ổn định và dùng `@once`/`@pushOnce` khi script không được lặp.

> [!WARNING]
> Oracle là script xuất hiện đúng vị trí/thứ tự và không bị nhân bản khi component lặp. Không đặt secret hoặc authorization logic trong pushed client script.

#### `@once` và `@pushOnce`

```blade
@pushOnce('scripts')
    <script src="{{ Vite::asset('resources/js/order-chart.js') }}"></script>
@endPushOnce
{{-- Output: block chỉ được push một lần trong render context; vị trí cuối vẫn do @stack quyết định. --}}
```

**Bản chất.** `@once` ngăn một block Blade chạy lặp trong cùng render context; `@pushOnce` kết hợp guard đó với việc ghi vào named stack. Chúng không deduplicate giữa request, tab browser, bundle hoặc process khác nhau.

**Khi dùng.** Dùng cho script/style hoặc markup cần đăng ký một lần khi component xuất hiện nhiều lần. Với asset dependency có thứ tự phức tạp, dùng Vite entry/bundle rõ ràng thay vì dựa vào thứ tự incidental của stack.

> [!NOTE]
> Oracle là render một component một lần và nhiều lần đều tạo đúng số script mong muốn, nhưng layout vẫn phải có `@stack` tương ứng. Guard này không thay CSP nonce, cache invalidation hoặc đảm bảo script đã load thành công trong browser.

`@pushOnce`/`@once` tránh đăng ký asset/markup lặp trong lần render tree phù hợp; dùng identifier ổn định khi nhiều component push cùng nội dung. Không dựa stack như dependency loader có thứ tự bất kỳ: vị trí `@stack` quyết định HTML output order.

## Blade directives và logic

#### `Blade::if()`

```php
Blade::if('subscribed', fn (User $user) => $user->subscribed('pro'));

// resources/views/components/badge.blade.php
@subscribed
    <x-badge>Pro</x-badge>
@else
    <x-badge>Free</x-badge>
@endsubscribed

// Output: directive gọi predicate lúc render; không tự authorize action.
```

**Bản chất.** `Blade::if()` đăng ký conditional directive dựa trên callback/predicate. Predicate chạy ở thời điểm render và chỉ nên trả boolean; nó không tạo middleware hoặc policy.

**Khi dùng.** Dùng cho điều kiện lặp lại trong presentation. Quyền thật vẫn phải kiểm tra ở route/controller/Policy; tránh query DB hoặc mutate state trong predicate.

> [!NOTE]
> Oracle là predicate được gọi ở thời điểm render và chỉ nhánh đúng được sinh HTML; người dùng không có quyền vẫn phải bị chặn ở route/policy dù markup bị ẩn.

#### `Blade::directive()`

```php
Blade::directive('money', function (string $expression): string {
    return "<?php echo e(app(PriceFormatter::class)->format($expression)); ?>";
});

// Blade: @money($order->total)
// Output: compiler sinh PHP; cần clear/recompile view khi thay directive.
```

**Bản chất.** `Blade::directive()` mở rộng compiler bằng cách biến expression thành PHP code. Đây là compile-time DSL, không phải function runtime bình thường; output phải được escape đúng.

**Khi dùng.** Dùng cho syntax nhỏ, ổn định và có test compile/render. Nếu logic lớn, tạo component/view model/directive class thay vì nhúng PHP string khó refactor.

> [!NOTE]
> Oracle là directive compile thành PHP hợp lệ và giá trị output được escape; đổi implementation phải clear/recompile view cache trước khi kiểm tra production artifact.

#### `Blade::render($template, $data)`

```php
$html = Blade::render(
    '<h1>{{ $title }}</h1>',
    ['title' => $title],
    deleteCachedView: true,
);

// Output: HTML đã render; data được escape bởi {{ }}.
```

**Bản chất.** `Blade::render()` compile/render một Blade string tại runtime. Template string có thể chứa directive/PHP executable nên đây là execution boundary, không phải formatter an toàn cho template không tin cậy.

**Khi dùng.** Dùng cho template nội bộ đã được kiểm soát. Không nhận template từ user/CMS; truyền nội dung động qua data và tránh `{!! !!}` nếu chưa sanitize.

> [!NOTE]
> Oracle là `{{ $title }}` escape text trong output còn directive/PHP trong template vẫn được thực thi. Template phải là source server-controlled; data user chỉ đi qua `$data`.

#### `fragmentIf()`

```php
$response = view('dashboard', ['users' => $users])
    ->fragmentIf($request->hasHeader('HX-Request'), 'user-list');

// Output: request htmx nhận fragment user-list, request thường nhận full view.
```

**Bản chất.** `fragmentIf()` chọn trả fragment khi điều kiện đúng, còn `fragment()` luôn giới hạn response vào fragment. Đây là output shaping, không phải authorization boundary.

**Khi dùng.** Dùng cho Turbo/htmx partial refresh. Giữ cùng data authorization và cache variation như full page; không cache fragment user-specific bằng URL chung.

> [!NOTE]
> Oracle là header điều kiện trả đúng fragment `user-list`, còn request thường trả full view; authorization và cache variation của hai response phải tương đương.

#### `fragments()`

```php
$response = view('dashboard', $data)->fragments(['user-list', 'notifications']);

// Output: response chứa nhiều fragment được chọn; thứ tự/tên là public contract với client.
```

**Bản chất.** `fragments()` trả nhiều vùng fragment từ cùng view theo danh sách tên. Mỗi fragment vẫn chạy trong cùng view/data context và không tự tạo isolation cho tenant/user.

**Khi dùng.** Dùng khi client cần cập nhật nhiều vùng trong một request. Đặt tên fragment ổn định và test response khi fragment thiếu hoặc request không hỗ trợ.

> [!NOTE]
> Oracle là response chỉ chứa các fragment được yêu cầu theo tên ổn định; fragment thiếu phải có behavior được định nghĩa thay vì silently trả dữ liệu tenant khác.

#### `fragment(...)`

```php
return view('dashboard', ['users' => $users])
    ->fragment('user-list');
// Output: response luôn chỉ chứa fragment user-list, không phụ thuộc request header.
```

**Bản chất.** `fragment()` cố định output vào một vùng `@fragment` của view, khác `fragmentIf()` ở chỗ không có nhánh full-view. Nó thay đổi response shape, không thay đổi data authorization hoặc cache key.

**Khi dùng.** Dùng cho endpoint/branch đã biết chắc client chỉ cần một fragment. Giữ fragment name ổn định và áp cùng tenant/user variation như full page.

> [!WARNING]
> Oracle là fragment không thể trả nhầm full page khi caller gửi header khác; authorization vẫn chạy trước render và reverse proxy không được cache chung các fragment user-specific.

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
{{-- Output: fragment user-list có thể được trả riêng khi response yêu cầu. --}}
```

```php
return view('dashboard', ['users' => $users])
    ->fragmentIf($request->hasHeader('HX-Request'), 'user-list');
// Output: HX request nhận fragment; request thường nhận full view.
```

Nếu response user-specific, giữ authorization/cache headers tương tự full page; không để reverse proxy cache fragment theo URL chung mà bỏ qua cookie/tenant variation.

## Cache và kiểm thử view

#### `assertViewHas(...)`

```php
$this->view('orders.index', ['orders' => $orders])
    ->assertViewHas('orders', fn ($value) => $value->count() === 3);

// Output: test fail nếu view data thiếu hoặc không đúng predicate.
```

**Bản chất.** `assertViewHas()` kiểm tra data được truyền vào view test, không kiểm tra HTML đã render, escaping hoặc browser layout.

**Khi dùng.** Dùng để kiểm tra view model contract; kết hợp `assertSee()`/`assertSeeInOrder()` cho output và test component khi cần kiểm tra markup.

> [!NOTE]
> Oracle là test fail khi key view thiếu hoặc predicate trả false; assertion này không kiểm tra HTML escaping, HTTP cache header hay layout browser.

- `php artisan view:cache` compile view cho deploy; chạy sau khi artifact/config/dependencies đúng. `view:clear` xóa compiled view cache khi cần khôi phục.
- View cache chỉ là compiled templates, không phải response/data cache; không làm query/composer tự nhanh hơn.
- Dùng `$this->view('orders.show', $data)->assertSee(...)`/`assertViewHas(...)` để kiểm tra output contract; với XSS-sensitive data hãy assert giá trị đã escape.
- Component test kiểm tra props, slots, class merge và conditional output. Snapshot HTML rộng thường dễ nhiễu khi markup đổi.
- Ghi nhận query count khi render layouts/composers để bắt N+1; component lặp trong list là hotspot phổ biến.

## Chọn nhanh

#### `Js::from`

```php
<script>
    window.order = {{ Js::from($order) }};
</script>

// Output: dữ liệu được serialize/escape phù hợp ngữ cảnh JavaScript.
```

**Bản chất.** `Js::from()` chuẩn bị JSON-safe JavaScript expression để nhúng data PHP vào script, xử lý escaping tốt hơn nối chuỗi thủ công. Nó không biến dữ liệu thành authorization hoặc chống XSS ở mọi sink khác.

**Khi dùng.** Dùng khi Blade cần truyền data có cấu trúc vào inline script. Chỉ truyền field cần thiết, tránh serialize model graph/secret và ưu tiên external JSON endpoint cho payload lớn.

> [!NOTE]
> Oracle là giá trị chứa quote, newline và `</script>` vẫn không phá script context; chỉ serialize field allowlist, không truyền cả model graph hoặc secret.

- Page layout tổng thể: `@extends`/sections; reusable UI block có input contract: component/slots.
- Data áp dụng cho mọi view: `View::share` với giá trị nhẹ; data theo một nhóm view: composer, có query budget.
- Hiển thị text: `{{ }}`; raw HTML chỉ sau sanitization đáng tin cậy.
- Data PHP trong JS: `Js::from`; không tự nối chuỗi vào script.
- Thêm script theo component: `@push`/`@stack`, cân nhắc `@pushOnce` khi render lặp.

## Ví dụ trọng tâm

Luồng này minh họa boundary giữa controller data, Blade escaping và component composition.

```php
return view('orders.show', ['order' => $order]);
// Output: view nhận presentation data đã authorize; interpolation {{ }} escape text mặc định.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `view()` / Blade component | Server-rendered HTML hoặc reusable UI block | Request trả HTML; authorization/query phải hoàn tất trước template |
| `fragment()` / `fragmentIf()` | Partial refresh cho Turbo/htmx | Đổi response shape, không đổi permission/cache boundary |
| Inertia | Server route trả page props cho client app | Props/versioning và client router trở thành contract |
| Livewire | Component round-trip có hydration/action | Action request vẫn phải authorize; state hydration cần kiểm soát |
| `Blade::render()` | Render template string nội bộ | Execution boundary; không nhận template từ user/CMS |

## Lưu ý khi sử dụng

> [!WARNING]
> Chọn abstraction theo response contract: Blade/view cho HTML server-rendered, fragment cho partial refresh, Inertia/Livewire cho client interaction có state. Dù chọn cách nào, authorization, query budget và mutation phải nằm ngoài template; template chỉ render data đã được chuẩn bị.

## Tham khảo

- [Views](https://laravel.com/docs/13.x/views)
- [Blade Templates](https://laravel.com/docs/13.x/blade)
- [Blade Components](https://laravel.com/docs/13.x/blade#components)
- [Blade fragments và inline render](https://laravel.com/docs/13.x/blade#rendering-blade-fragments)
- [Testing Views](https://laravel.com/docs/13.x/http-tests#testing-views)

- [Tài liệu Laravel 13 — blade](https://laravel.com/docs/13.x/blade)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
