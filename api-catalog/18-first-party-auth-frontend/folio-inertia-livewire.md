# Folio, Inertia và Livewire lifecycle

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Folio quyết định route discovery, Inertia quyết định page/props transport, Livewire quyết định server round-trip state. Không framework nào tự thay authorization hoặc query scoping.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Execution model](#execution-model)
- [Folio route lifecycle](#folio-route-lifecycle)
- [Inertia page lifecycle](#inertia-page-lifecycle)
- [Livewire round-trip lifecycle](#livewire-round-trip-lifecycle)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| Folio page discovery | Map file page thành route | Middleware, model binding và policy không tự sinh từ file path |
| Folio `middleware()` | Gắn middleware cho page | Authentication không thay authorization |
| `Inertia::render()` | Trả page component và props | Props là public serialized representation |
| Inertia partial reload | Tải lại một phần props | Server phải giữ semantics khi prop bị omit |
| Livewire `mount()` | Khởi tạo component state | Input ban đầu vẫn cần authorize/validate |
| Livewire action | Xử lý interaction trên server | Mỗi round-trip cần re-validate/re-authorize |
| `wire:model` | Đồng bộ field UI/state | Client state có thể bị sửa hoặc stale |
| Livewire `dispatch()` | Gửi UI/domain event | Event không thay persisted state/audit |

## Execution model

```text
Folio file -> route/middleware -> controller/page logic -> Inertia props -> browser navigation
                                               \-> Livewire component -> hydrate/action/dehydrate round-trip
# Output: Folio khám phá route; Inertia vận chuyển props; Livewire hydrate/action/dehydrate theo từng round-trip.
```

Folio là route discovery. Inertia là page transport. Livewire là stateful server interaction. Chúng có thể cùng xuất hiện trong một ứng dụng nhưng không nên dùng lẫn semantics: một prop Inertia không phải Livewire property, một file Folio không phải policy, và một Livewire event không phải database commit.

> [!WARNING]
> Browser có thể gửi lại hoặc sửa mọi giá trị nằm trong HTML, props và component state. Server luôn phải resolve canonical model và authorization ở action boundary.

## Folio route lifecycle

#### `Folio page discovery`

```php
// resources/views/pages/orders/[Order].blade.php

<?php

use function Laravel\Folio\{middleware};

middleware('auth:web');
?>

<h1>{{ $order->id }}</h1>
// Output: file được map thành route có model binding; request vẫn cần policy kiểm tra order.
```

**Bản chất.** Folio biến cấu trúc file trong pages directory thành route và có thể hydrate route parameter/model binding. Tên file là convention routing, không phải quyền truy cập.

**Khi dùng.** Dùng cho page route có mapping rõ, giữ route inventory và middleware explicit. Với tenant/resource nhạy cảm, gọi Policy trong page/controller trước khi render.

> [!WARNING]
> Khi kiểm tra, truy cập trực tiếp URL với model ID của tenant khác phải bị chặn bởi policy; việc file nằm dưới `pages/orders` không được xem là ownership proof.

#### `Folio middleware()`

```php
use function Laravel\Folio\{middleware};

middleware(['auth:web', 'verified']);
// Output: page yêu cầu session authenticated và email verified trước khi render.
```

**Bản chất.** `middleware()` gắn middleware vào Folio page route. Nó bảo vệ request-level precondition nhưng không biết user có quyền xem model cụ thể hay không.

**Khi dùng.** Dùng cho auth, verified, rate limit hoặc middleware chung. Policy/resource authorization vẫn đặt cạnh code đọc/mutate model để tránh route path bị coi là ownership proof.

> [!NOTE]
> Middleware test chỉ chứng minh request precondition. Cần test riêng authenticated-but-forbidden để chứng minh policy trên resource vẫn chạy sau middleware.

## Inertia page lifecycle

#### `Inertia::render()`

```php
return Inertia::render('Orders/Show', [
    'order' => OrderResource::make($order->load('items')),
    'canCancel' => request()->user()->can('cancel', $order),
]);
// Output: client nhận page component + props; props phải là allowlist đã authorize.
```

**Bản chất.** `Inertia::render()` giữ server-side route/controller nhưng gửi component name và serialized props cho frontend adapter. Props có thể nằm trong history/cache và không được coi là secret.

**Khi dùng.** Eager load relation ở query layer, dùng Resource/DTO, tính capability từ Policy và giữ prop shape ổn định. Không truyền raw model hoặc query builder vào props.

> [!WARNING]
> Kiểm tra response đầu tiên, partial reload và browser history; secret hoặc record ngoài scope không được xuất hiện ở bất kỳ serialized props nào.

#### `Inertia partial reload`

```js
router.reload({ only: ['orders', 'filters'] });
// Output: client yêu cầu server trả lại một phần props; các prop khác có thể không xuất hiện trong response này.
```

**Bản chất.** Partial reload tối ưu navigation bằng cách chỉ refresh props được yêu cầu. Controller/server vẫn là nguồn quyết định; client không được giả định prop omitted là `null` hoặc đã bị xóa.

**Khi dùng.** Dùng với prop có ownership rõ và semantics merge được. Test full visit, partial reload, browser back/forward và stale filter; không dùng partial reload để né authorization hoặc giảm query mà không đo.

> [!IMPORTANT]
> Partial reload là optimization của transport, không phải cache authorization. Mỗi request vẫn phải chạy server policy.

> [!NOTE]
> Khi kiểm tra, prop bị omit phải giữ semantics “không yêu cầu refresh”, không bị coi là `null`/empty. Test reload sau khi quyền hoặc filter thay đổi để phát hiện stale UI.

## Livewire round-trip lifecycle

#### `mount()`

```php
public function mount(Order $order): void
{
    $this->authorize('view', $order);
    $this->orderId = $order->getKey();
}
// Output: component khởi tạo state tối thiểu sau khi kiểm tra quyền; không giữ raw model lớn trong public state.
```

**Bản chất.** `mount()` chạy khi component được khởi tạo và nhận route/initial parameters. Public properties sau đó được serialize/hydrate qua request, nên không phải trusted server memory.

**Khi dùng.** Lưu scalar ID/filter đã validate thay vì serialize toàn bộ model. Mỗi action phải load lại model canonical và kiểm tra Policy vì quyền hoặc trạng thái có thể đổi sau lần mount.

> [!IMPORTANT]
> Nếu hydrate lại component sau khi quyền bị revoke, action tiếp theo vẫn phải fail. `mount()` thành công không cấp một authorization lease vĩnh viễn.

#### `Livewire action`

```php
public function archive(): void
{
    $data = $this->validate([
        'reason' => ['required', 'string', 'max:500'],
    ]);

    $order = Order::query()->findOrFail($this->orderId);
    $this->authorize('delete', $order);
    $order->archive($data['reason']);
}
// Output: state được validate, model canonical được resolve lại và mutation chịu Policy.
```

**Bản chất.** Action là endpoint server ẩn sau UI event. Nó có request lifecycle, serialization và concurrency giống endpoint khác; hidden button không phải access control.

**Khi dùng.** Validate input, resolve tenant/resource, authorize, transaction mutation và audit trong action/service. Với double-click hoặc nhiều tab, thêm idempotency/state transition để tránh lặp side effect.

> [!WARNING]
> Khi kiểm tra, gọi action hai lần trên cùng state phải trả kết quả idempotent hoặc lỗi domain rõ; không được tạo hai side effect chỉ vì hai round-trip hợp lệ.

#### `wire:model`

```blade
<input wire:model.blur="form.email" type="email">
// Output: component nhận giá trị khi field blur; user vẫn có thể gửi format/giá trị tùy ý.
```

**Bản chất.** `wire:model` đồng bộ field với component property theo modifier. `.blur`, `.live`, `.defer` ảnh hưởng số lần round-trip và UX, không biến input thành trusted data.

**Khi dùng.** Chọn modifier theo latency/validation UX và cap payload. Không đặt secret vào public property; dùng server-side session/temporary storage khi dữ liệu nhạy cảm.

> [!WARNING]
> Modifier chỉ thay đổi thời điểm gửi request, không thay đổi trust boundary. Test input được sửa trực tiếp trong payload phải vẫn đi qua validation/authorization.

#### `dispatch()`

```php
$this->dispatch('order-archived', orderId: $order->getKey());
// Output: browser/component listener nhận event để cập nhật UI; database state phải được commit trước đó.
```

**Bản chất.** `dispatch()` gửi event qua Livewire lifecycle để component/browser phản ứng. Nó không phải durable domain event và không thay thế transaction/outbox/audit.

**Khi dùng.** Phát event sau khi mutation thành công, truyền dữ liệu tối thiểu và không gửi secret. Nếu event kích hoạt business side effect, dùng domain event/queue với persistence và retry semantics riêng.

> [!IMPORTANT]
> Listener UI có thể không nhận event hoặc nhận lại event sau reconnect. State chính phải đọc được từ database; event chỉ là notification/invalidation hint.

## Ví dụ trọng tâm

```php
// Folio page/controller
public function show(Request $request, Order $order): Response
{
    $this->authorize('view', $order);

    return Inertia::render('Orders/Show', [
        'order' => OrderResource::make($order->load('items')),
        'canCancel' => $request->user()->can('cancel', $order),
    ]);
}

// Livewire action
public function cancel(): void
{
    $order = Order::query()->findOrFail($this->orderId);
    $this->authorize('cancel', $order);
    $order->cancel();
    $this->dispatch('order-cancelled', orderId: $order->getKey());
}
// Output: Folio route discovery, Inertia representation và Livewire mutation giữ boundary riêng.
```

## So sánh API gần nghĩa

| API/contract | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| Folio discovery | File-to-route convention | Không tự authorize model |
| Folio `middleware()` | Request precondition | Không thay Policy |
| `Inertia::render()` | Page navigation/props | Props là public serialized state |
| Partial reload | Refresh một phần page data | Không bỏ qua server auth |
| `mount()` | Initial component state | Không đủ cho action authorization |
| Livewire action | Server mutation từ UI | Cần chống stale/double-submit |
| `wire:model` | UI-state synchronization | Input vẫn untrusted |
| `dispatch()` | UI notification | Không phải durable domain event |

## Lưu ý khi sử dụng

> [!WARNING]
> Folio, Inertia và Livewire đều có thể làm UI “trông như đã được bảo vệ” trong khi request server vẫn thiếu Policy hoặc tenant scope.

> [!NOTE]
> Browser/E2E test chứng minh navigation/hydration/round-trip. Feature test mới nên là bằng chứng chính cho authorization, validation và mutation contract.

- Test direct URL vào Folio page, partial reload, browser back/forward và stale component state.
- Không serialize raw model, token, secret hoặc internal permission detail vào props/public properties.
- Bật lazy-loading prevention trong test để phát hiện query ngầm từ Resource/component.
- Với Livewire mutation, kiểm tra double-click, nhiều tab, retry request và worker/event side effect.

## Tham khảo

- [Tài liệu Laravel 13 — Folio](https://laravel.com/docs/13.x/folio)
- [Tài liệu Laravel 13 — Inertia starter kits](https://laravel.com/docs/13.x/starter-kits)
- [Tài liệu Livewire](https://livewire.laravel.com/docs)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
