# First-party auth và frontend adapters

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Authentication xác định principal; authorization quyết định principal được làm gì. Frontend adapter chỉ vận chuyển state, không được xem là security boundary.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Tách authentication và authorization](#tach-authentication-va-authorization)
- [Auth APIs](#auth-apis)
- [Frontend adapter boundaries](#frontend-adapter-boundaries)
- [Chọn stack theo client](#chon-stack-theo-client)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/contract | Vai trò | Không thay thế cho |
| --- | --- | --- |
| `Auth::user()` | Resolve principal từ default guard | Policy/Gate và tenant scope |
| `Auth::guard()` | Chọn authentication mechanism cụ thể | Chuyển đổi quyền giữa các guard |
| `auth` middleware | Chặn request chưa authenticated | Authorization trên resource |
| `Inertia::render()` | Gửi page component và props | Input validation hoặc server policy |
| Livewire action | Nhận round-trip interaction | Hidden field/disabled UI security |
| `wire:model` | Đồng bộ field với component state | Validation và authorization ở server |
| Sanctum SPA cookie | First-party browser session | OAuth delegated consent |
| Sanctum token | Personal/mobile API token | OAuth client registry |
| Passport | OAuth2 authorization server | Login đơn giản cho cùng một first-party app |

## Tách authentication và authorization

```text
request credential/session -> guard -> authenticated principal
                            -> policy/ability/tenant scope -> domain action
                            -> Resource/Inertia/Livewire representation
# Output: auth resolve identity; policy authorize action; adapter chỉ vận chuyển representation/state.
```

`Auth::user()` chỉ trả lời “request đang đại diện cho ai?”. Nó không trả lời “user đó có được sửa order này không?”. Props gửi xuống Inertia, component state của Livewire và hidden input của browser đều có thể bị sửa; server phải resolve lại resource, validate input và authorize trong action.

> [!WARNING]
> Nếu controller chỉ kiểm tra `Auth::check()` rồi serialize model hoặc gọi mutation, authentication đã bị dùng nhầm như authorization.

## Auth APIs

#### `Auth::user()`

```php
$user = Auth::user();

abort_unless($user, 401);

return OrderResource::collection(
    $user->orders()->latest('id')->paginate(20)
);
// Output: principal được resolve; danh sách vẫn phải scope theo user/tenant trước khi serialize.
```

**Bản chất.** `Auth::user()` resolve user từ default guard của request. Kết quả có thể là `null`; object user chỉ là identity input cho lớp authorization tiếp theo.

**Khi dùng.** Dùng ở application boundary để lấy actor, nhưng nên truyền actor vào Policy/service thay vì gọi global auth sâu trong domain. Đừng serialize toàn bộ user object; Resource phải allowlist field.

> [!WARNING]
> Khi kiểm tra, cùng request nhưng đổi default guard phải đổi principal hoặc trả `null` theo cấu hình; `Auth::user()` không được được dùng làm bằng chứng ownership nếu chưa chạy Policy.

#### `Auth::guard()`

```php
$user = Auth::guard('web')->user();
$apiUser = Auth::guard('api')->user();

// Output: mỗi guard có thể resolve principal/lifecycle khác nhau; không được trộn hai identity trong một request.
```

**Bản chất.** `guard()` chọn cơ chế xác thực cụ thể: session, token hoặc custom guard. Guard quyết định credential đọc từ đâu và user provider resolve thế nào.

**Khi dùng.** Chọn guard tường minh ở boundary khi route có nhiều cơ chế auth. Nếu một endpoint chấp nhận nhiều guard, định nghĩa precedence và conflict behavior; không lấy user từ guard này rồi kiểm tra ability của guard khác.

> [!IMPORTANT]
> Test đồng thời cookie và bearer credential. Nếu hai guard resolve hai user khác nhau, endpoint phải có conflict policy rõ ràng thay vì âm thầm chọn identity đầu tiên.

#### `auth` middleware

```php
Route::middleware('auth:web')->group(function (): void {
    Route::get('/orders/{order}', ShowOrderController::class);
});
// Output: request chưa authenticated bị chặn trước controller; resource authorization vẫn phải chạy trong controller/policy.
```

**Bản chất.** Middleware xác nhận request có principal theo guard và chuyển flow sang unauthenticated response nếu không có. Nó không biết ownership, tenant, role hay action-specific permission.

**Khi dùng.** Đặt middleware ở route group để bảo vệ boundary đồng nhất. Với API, xác định rõ response 401/redirect và không để browser middleware behavior bị áp nhầm cho machine client.

> [!NOTE]
> Khi kiểm tra, anonymous request phải bị chặn trước controller; authenticated user không có quyền trên resource vẫn phải nhận 403/404 theo contract riêng. Hai case không được gộp thành một assertion.

#### `Sanctum SPA cookie`

```php
Route::middleware('auth:sanctum')->get('/api/me', function (Request $request) {
    return ['id' => $request->user()->getKey()];
});
// Output: browser first-party dùng session cookie đã được Sanctum stateful guard resolve; token không nằm trong JavaScript.
```

**Bản chất.** Sanctum SPA authentication dùng cookie/session cho first-party browser và áp dụng CSRF/stateful-domain rules phù hợp. Nó không phải OAuth delegated consent flow.

**Khi dùng.** Dùng khi SPA và API thuộc cùng trust boundary. Cấu hình stateful domains, session cookie, CORS và CSRF đồng bộ; không gọi đây là bearer-token architecture chỉ vì route dùng `auth:sanctum`.

> [!WARNING]
> Khi kiểm tra, request thiếu CSRF hoặc từ origin ngoài stateful allowlist phải bị từ chối; logout/session rotation phải làm credential cookie cũ không còn authenticate được.

#### `Sanctum token`

```php
$token = $user->createToken('mobile', ['orders:read'])
    ->plainTextToken;

// Output: plain-text token chỉ xuất hiện một lần ở thời điểm cấp; ability là coarse-grained capability.
```

**Bản chất.** Sanctum personal access token là credential cho client không dùng được session cookie. Token ability giới hạn capability nhưng không thay Policy, tenant scope hay ownership.

**Khi dùng.** Cấp token tối thiểu, có tên/audit/revoke/expiry policy và lưu an toàn ở client. Không nhúng token vào URL, log hoặc frontend bundle.

> [!IMPORTANT]
> Khi kiểm tra, token bị revoke phải fail ở middleware trước controller; token có `orders:read` nhưng truy cập order khác tenant vẫn phải bị Policy từ chối.

#### `Passport/OAuth2`

```php
Route::middleware(['auth:api', 'scopes:orders-read'])
    ->get('/api/orders', ListOrdersController::class);
// Output: resource server yêu cầu access token và scope; client, grant, expiry và key lifecycle thuộc OAuth contract.
```

**Bản chất.** Passport triển khai OAuth2 cho delegated access: client và resource owner có lifecycle riêng, token được cấp theo grant/scope và resource server verify credential.

**Khi dùng.** Chọn khi có third-party client, consent, refresh/revoke hoặc delegated scope. Nếu chỉ cần browser first-party hoặc personal token, OAuth thường tạo surface vận hành lớn hơn cần thiết.

> [!NOTE]
> Đừng kiểm chứng Passport chỉ bằng controller feature test. Cần integration test grant, scope, expiry, revoke, redirect/state/PKCE và key rotation theo client type.

## Frontend adapter boundaries

#### `Inertia::render()`

```php
return Inertia::render('Orders/Index', [
    'orders' => OrderResource::collection(
        $request->user()->orders()->latest('id')->paginate(20)
    ),
    'canCreate' => $request->user()->can('create', Order::class),
]);
// Output: server chọn page component và props; props là public representation của browser.
```

**Bản chất.** `Inertia::render()` tạo page response chứa component name và props cho client adapter. Props không phải server memory; chúng được serialize, cache/history và có thể bị inspect ở browser.

**Khi dùng.** Allowlist field, scope query trước khi render và truyền capability đã được policy tính. Partial reload/lazy prop cần contract riêng để client không giả định prop luôn tồn tại.

> [!IMPORTANT]
> Không truyền model raw, secret, internal permission detail hoặc dữ liệu tenant chưa scope vào Inertia props.

> [!WARNING]
> Khi kiểm tra, inspect response/history payload phải không chứa token, password hash hoặc record ngoài tenant; partial reload không được làm mất capability decision bắt buộc của page.

#### `Livewire action`

```php
public function archive(Order $order): void
{
    $this->authorize('delete', $order);

    $this->validate();
    $order->archive();
    $this->dispatch('order-archived', id: $order->getKey());
}
// Output: mỗi round-trip validate/authorize/mutate lại ở server; event chỉ thông báo UI state.
```

**Bản chất.** Livewire action là server method được gọi qua round-trip. Component properties và DOM state có thể stale hoặc bị client sửa; chúng không phải trusted input.

**Khi dùng.** Resolve model từ route binding hoặc ID trong request, kiểm tra tenant/Policy, validate payload và transaction domain mutation. Event UI không thay thế persisted state hoặc audit log.

> [!WARNING]
> Double-submit và request replay phải cho cùng một state transition hợp lệ, không tạo hai charge/email/fulfillment. `disabled` trên button chỉ là UX, không phải idempotency.

#### `wire:model`

```blade
<input wire:model.live="form.email" type="email">
// Output: giá trị input được đồng bộ theo lifecycle Livewire; client có thể gửi giá trị tùy ý.
```

**Bản chất.** `wire:model` bind UI field với component state; modifier như `.live`, `.blur` hoặc `.defer` thay đổi thời điểm round-trip, không thay đổi trust boundary.

**Khi dùng.** Chọn modifier theo UX và request budget. Server vẫn phải validate kiểu/format/authorization ở action; không dùng disabled input để ngăn user gửi giá trị khác.

> [!IMPORTANT]
> Public component property là input untrusted. Test gửi trực tiếp giá trị ngoài UI, đổi tenant/resource ID và bỏ qua disabled field; server phải vẫn reject hoặc scope đúng.

## Chọn stack theo client

| Nhu cầu | Nên chọn | Lý do và giới hạn |
| --- | --- | --- |
| Browser cùng application | Session + Fortify/UI adapter | CSRF, session rotation và browser lifecycle rõ |
| SPA first-party | Sanctum stateful cookie | Không cần OAuth consent; phải cấu hình stateful domain/CORS/CSRF |
| Mobile/personal token | Sanctum token | Ability/expiry/revoke đơn giản hơn OAuth |
| Third-party delegated access | Passport/OAuth2 | Client registry, consent, scope, refresh/revoke |
| Server-rendered interactive component | Livewire | Server action nhưng cần chống stale/mutated state |
| SPA page navigation | Inertia | Server routing/props; client vẫn nhận public representation |

## Ví dụ trọng tâm

```php
public function show(Request $request, Order $order): Response
{
    $this->authorize('view', $order);

    return Inertia::render('Orders/Show', [
        'order' => OrderResource::make($order->load('items')),
        'canCancel' => $request->user()->can('cancel', $order),
    ]);
}
// Output: guard xác định actor; Policy xác định quyền; Resource/Inertia chỉ trả representation đã được chuẩn bị.
```

## So sánh API gần nghĩa

| API/contract | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| `Auth::user()` | Lấy actor từ default guard | Không authorize resource |
| `Auth::guard()` | Chọn auth mechanism | Không merge identity tùy ý |
| `auth` middleware | Chặn anonymous request | Không kiểm tra ownership |
| Inertia props | Server-to-client page data | Public representation, có history/cache |
| Livewire action | Interactive server mutation | Input/state có thể bị sửa/stale |
| Sanctum | First-party/mobile auth | Không phải OAuth authorization server |
| Passport | Delegated OAuth2 | Nặng hơn session/PAT và cần key/client lifecycle |

## Lưu ý khi sử dụng

> [!WARNING]
> Authentication, authorization, serialization và UI state là bốn boundary khác nhau. Không gộp chúng vào một middleware hoặc một boolean `is_admin` từ client.

> [!NOTE]
> Feature test chứng minh server contract; browser/E2E mới chứng minh hydration, navigation, CSRF và adapter behavior.

- Test unauthenticated, authenticated-but-forbidden, cross-tenant và stale-state cases riêng.
- Không truyền credential/token vào props, component public property hoặc browser log.
- Với session, test rotation/fixation/logout; với token, test expiry/revoke/ability; với OAuth, test redirect/state/PKCE/scope.
- Resource và adapter nên nhận data đã scope; không để serializer tự quyết định query graph.

## Tham khảo

- [Tài liệu Laravel 13 — Authentication](https://laravel.com/docs/13.x/authentication)
- [Tài liệu Laravel 13 — Sanctum](https://laravel.com/docs/13.x/sanctum)
- [Tài liệu Laravel 13 — Authorization](https://laravel.com/docs/13.x/authorization)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
