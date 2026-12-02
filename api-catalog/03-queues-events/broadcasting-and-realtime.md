# Broadcasting và cập nhật realtime

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải khóa broadcaster, queue connection, channel authorization và client reconnect policy trước khi coi event đã được delivery.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Luồng và ranh giới](#luong-va-ranh-gioi)
- [`ShouldBroadcast` và `ShouldBroadcastNow`](#shouldbroadcast-va-shouldbroadcastnow)
- [Private, presence và encrypted channel](#private-presence-va-encrypted-channel)
- [Client: xử lý sự kiện như một tín hiệu](#client-xu-ly-su-kien-nhu-mot-tin-hieu)
- [Queue, transaction và delivery choice](#queue-transaction-va-delivery-choice)
- [Mẫu kiểm thử](#mau-kiem-thu)
- [Chọn nhanh](#chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `ShouldBroadcast` | Đưa event broadcast vào queue | Không bảo đảm browser đã nhận; cần worker và reconcile |
| `ShouldBroadcastNow` | Broadcast đồng bộ trong request | Tăng latency và làm lỗi transport ảnh hưởng caller |
| `PrivateChannel` / `PresenceChannel` | Giới hạn subscriber và chia sẻ presence | Channel authorization không thay Policy/domain authorization |
| `broadcastWith()` / `broadcastAs()` | Allowlist payload và đặt event name | Payload là public contract giữa server và client |
| `broadcast(...)->toOthers()` | Loại socket phát mutation khỏi fan-out | Cần socket ID; không phải dedup/delivery guarantee |
| `Event::fake()` / `Broadcast::fake()` | Kiểm thử dispatch và broadcast contract | Không kiểm tra worker, WebSocket driver hoặc browser |

### Gửi event tới các subscriber khác

#### `broadcast(...)->toOthers()`

```php
broadcast(new OrderStatusChanged($order->id, $order->status))
    ->toOthers();

// Output: socket gửi mutation không nhận lại event; subscriber khác vẫn nhận.
```

**Bản chất.** `toOthers()` dùng socket ID hiện tại để loại trừ connection phát request khỏi broadcast. Nó chỉ điều chỉnh fan-out của event, không xác nhận event đã giao, không chống duplicate và không thay authorization.

**Khi dùng.** Dùng khi UI đã optimistic-update sau mutation HTTP. Event phải dùng `InteractsWithSockets`; nếu proxy làm mất `X-Socket-ID`, socket hiện tại sẽ vẫn nhận event.

> [!NOTE]
> Nếu request mất `X-Socket-ID`, chính socket phát mutation vẫn nhận event và UI có thể cập nhật hai lần. Nếu browser reconnect, event cũ không tự replay; cần `event_id`/version và endpoint snapshot để reconcile.

## Luồng và ranh giới

Broadcasting đẩy thông báo từ ứng dụng sang browser qua WebSocket service (Reverb, Pusher, Ably hoặc Mercure). Client subscribe channel; server quyết định ai được phép subscribe. Đây là đường truyền cập nhật UI, không phải database, event store hay cam kết client đã nhận/xử lý sự kiện.

```text
transaction commit → dispatch event → queue → broadcast driver → channel → Echo listener → UI refresh/reconcile
# Output: server-side state và browser UI đi qua nhiều boundary; mỗi boundary có thể trễ, lỗi hoặc mất.
```

Nếu cần lưu mọi thay đổi bất kể client online, ghi dữ liệu/domain event bền vững trước; client reconnect phải đồng bộ lại từ API/database. Broadcast có thể trễ, trùng, đến sai thứ tự hoặc mất khi client offline.

## `ShouldBroadcast` và `ShouldBroadcastNow`

```php
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Queue\SerializesModels;

final class OrderStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public int $orderId,
        public string $status,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("orders.{$this->orderId}")];
    }

    public function broadcastWith(): array
    {
        return ['order_id' => $this->orderId, 'status' => $this->status];
    }

    public function broadcastAs(): string
    {
        return 'order.status-changed';
    }
}
// Output: event có thể broadcast sau commit; queue/driver/client acknowledgement vẫn là các boundary riêng.
```

#### `ShouldBroadcast`

```php
final class OrderStatusChanged implements ShouldBroadcast
{
    public function broadcastOn(): array
    {
        return [new PrivateChannel('orders.'.$this->orderId)];
    }
}
// Output: event được đưa qua queue broadcast; HTTP request không phải chờ transport hoàn tất.
```

**Bản chất.** `ShouldBroadcast` chuyển broadcast thành queued work. Queue retry/serialization và worker health trở thành một phần delivery contract.

**Khi dùng.** Dùng cho realtime best-effort khi client có thể reconnect/reconcile bằng HTTP. Kết hợp after-commit khi event đọc state vừa ghi.

> [!NOTE]
> Khi queue backlog vượt SLO, event có thể đến sau state hiện tại; khi browser offline/reconnect, event có thể bị bỏ qua hoàn toàn. Test bằng cách đo queue age và bắt client re-sync qua HTTP/read model, không chỉ assert job đã chạy.

#### `ShouldBroadcastNow`

```php
final class InventoryChanged implements ShouldBroadcastNow
{
    public function broadcastOn(): array
    {
        return [new PrivateChannel('inventory.'.$this->sku)];
    }
}
// Output: broadcast chạy đồng bộ trong call path hiện tại.
```

**Bản chất.** `ShouldBroadcastNow` bỏ queue cho broadcast và đưa transport latency/exception vào request hoặc command đang gọi.

**Khi dùng.** Dùng khi client cần tín hiệu cập nhật nhanh và có thể fetch lại state từ server sau reconnect. Không dùng broadcast làm nguồn sự thật, command durable hoặc bằng chứng mutation đã commit; provider/queue chậm phải được tách khỏi request path.

> [!WARNING]
> Transport exception sẽ đi thẳng vào caller và có thể làm request fail; transport trả thành công vẫn chưa phải browser acknowledgement. Đặt timeout phù hợp endpoint và đo p95/p99 latency trước khi dùng `ShouldBroadcastNow`.

#### `broadcastWith()`

```php
public function broadcastWith(): array
{
    return ['order_id' => $this->orderId, 'status' => $this->status];
}
// Output: payload chỉ chứa allowlisted fields; relation/model attributes không tự lọt vào broadcast.
```

**Bản chất.** `broadcastWith()` thay payload mặc định bằng allowlist do event kiểm soát. Nó không authorize channel, không mã hóa payload và không tự version schema.

**Khi dùng.** Dùng primitive/versioned fields, tránh serialize raw model/relation và giữ payload nhỏ để giảm fan-out cost. Khi đổi schema, version field hoặc giữ compatibility window.

> [!NOTE]
> Assert payload không chứa hidden/relation/tenant data ngoài scope. Payload allowlist không thay authorization; private channel và policy resource vẫn phải kiểm tra độc lập.

#### `broadcastAs()`

```php
public function broadcastAs(): string
{
    return 'order.status-changed';
}
// Output: client nhận event name public `order.status-changed` thay vì tên class mặc định.
```

**Bản chất.** `broadcastAs()` đặt event name trên wire; Echo thường cần prefix `.` khi lắng nghe tên custom để không thêm namespace mặc định của class.

**Khi dùng.** Dùng khi public event name cần ổn định qua refactor namespace/class. Xem tên này như API contract: đổi tên cần version client hoặc compatibility window.

> [!WARNING]
> Đổi `broadcastAs()` có thể làm client cũ im lặng dù server vẫn broadcast thành công. Test exact event name, Echo listener và rollout client/server lệch phiên bản.

#### `broadcastWhen()`

```php
public function broadcastWhen(): bool
{
    return $this->status !== 'draft';
}
// Output: event draft không tạo broadcast intent; event đủ điều kiện mới đi tiếp vào broadcast flow.
```

**Bản chất.** `broadcastWhen()` lọc broadcast theo predicate tại thời điểm event được xét. Nó không xóa event domain, không ghi durable “skipped event” và không thay channel authorization.

**Khi dùng.** Dùng điều kiện deterministic như status/visibility đã được server quyết định. Nếu bỏ broadcast cần audit, ghi metric/domain event riêng thay vì suy luận từ absence ở client.

> [!NOTE]
> Predicate false nghĩa là không có fan-out; client không thể phân biệt “không đủ điều kiện” với “mất transport” nếu domain không có snapshot/API reconciliation.

#### `broadcastQueue()`

```php
public function broadcastQueue(): string
{
    return 'realtime';
}
// Output: broadcast job được route vào queue `realtime` nếu không có routing override khác.
```

**Bản chất.** `broadcastQueue()` chỉ chọn queue name cho broadcast job. Nó không tạo worker, không đảm bảo queue tồn tại và không kiểm tra backlog/SLO.

**Khi dùng.** Dùng để tách realtime workload khỏi queue nghiệp vụ nặng. Đặt worker/alert cho queue tương ứng; không lấy queue name từ request hoặc tenant input.

> [!WARNING]
> Queue đúng tên nhưng không có worker vẫn khiến dispatch “thành công” và client không nhận event. Theo dõi queue age/throughput riêng cho `realtime`.

#### `ShouldRescue`

```php
final class ProductPriceChanged implements ShouldBroadcast, ShouldRescue
{
    public function broadcastOn(): array
    {
        return [new PrivateChannel('products.'.$this->productId)];
    }
}
// Output: lỗi broadcast phụ trợ được báo cáo theo rescue semantics thay vì làm hỏng mutation chính.
```

**Bản chất.** `ShouldRescue` tách lỗi broadcast khỏi flow chính theo hướng best-effort; nó không biến broadcast thành durable delivery và không được dùng để nuốt lỗi domain mutation.

**Khi dùng.** Dùng khi DB/application command đã thành công dù realtime update thất bại, và UI có cơ chế refresh/reconcile. Luôn giữ metric, alert hoặc retry/outbox cho broadcast nếu stale UI có tác động nghiệp vụ.

> [!WARNING]
> Không gắn `ShouldRescue` vào event mà broadcast là nguồn duy nhất để gửi tiền, audit hoặc webhook bắt buộc. “Không làm request fail” không đồng nghĩa “đã phát event”.

#### `#[Queue(...)]`

```php
#[Queue('realtime')]
final class ProductPriceChanged implements ShouldBroadcast
{
    // broadcastOn(), broadcastWith()...
}
// Output: broadcast job mặc định dùng queue `realtime` nếu routing khác không override.
```

**Bản chất.** `#[Queue]` đặt queue metadata tại class broadcast. Nó không tạo worker, không kiểm tra queue health và không override mọi cấu hình dispatch/caller.

**Khi dùng.** Dùng để cố định routing cho nhóm broadcast có SLO riêng. Đặt queue server-side và theo dõi queue age/worker capacity.

> [!NOTE]
> Khi kiểm tra, nên kiểm tra hai dispatch: dispatch mặc định mang queue `realtime`, còn `onQueue('urgent')` override được queue attribute. Queue `realtime` có thể hết worker trong khi event vẫn enqueue thành công; cần alert queue age.

#### `#[Connection(...)]`

```php
#[Connection('redis')]
final class ProductPriceChanged implements ShouldBroadcast
{
    // broadcastOn(), broadcastWith()...
}
// Output: broadcast job mặc định dùng queue connection `redis` nếu không bị override.
```

**Bản chất.** `#[Connection]` chọn queue backend cho broadcast job; connection có thể khác retry/visibility/encryption semantics. Nó không đảm bảo worker đang dùng cùng connection.

**Khi dùng.** Dùng khi realtime workload cần backend/region riêng. Cấu hình connection server-side và kiểm tra worker, `retry_after`, visibility timeout cùng provider latency.

> [!WARNING]
> Khi kiểm tra, nên kiểm tra connection trong payload/queue inspection và chạy worker đúng connection đó. Sai connection thường không làm dispatch throw ngay nhưng job sẽ nằm ở backend mà worker hiện tại không đọc.

- `ShouldBroadcast`: queued broadcast; phù hợp không chặn HTTP response, nhưng cần worker/queue vận hành. Cấu hình queue `after_commit` hoặc `ShouldDispatchAfterCommit` để client không nhận state chưa commit.
- `ShouldBroadcastNow`: gửi đồng bộ trong request/process. Dễ làm tăng latency và làm lỗi broadcast ảnh hưởng luồng gọi; chỉ chọn khi thật sự cần semantics này.

`ShouldDispatchAfterCommit` xử lý thời điểm dispatch theo transaction; không tạo atomicity giữa DB commit và queue/broadcast. Nếu mất event trong khoảng commit→enqueue là không chấp nhận được, dùng transactional outbox và publisher idempotent.

## Private, presence và encrypted channel

```php
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('orders.{order}', function (User $user, Order $order): bool {
    return $user->id === $order->user_id;
});
// Output: chỉ user sở hữu order được authorize subscribe vào channel tương ứng.
```

#### `PrivateChannel`

```php
return [new PrivateChannel('orders.'.$order->id)];
// Output: client phải qua channel authorization trước khi subscribe.
```

**Bản chất.** `PrivateChannel` yêu cầu server authorize subscriber cho channel name/resource tương ứng; nó không authorize mutation HTTP hay encrypt payload.

**Khi dùng.** Dùng cho owner/tenant-scoped updates. Channel callback phải resolve resource có scope và policy rõ, không chỉ kiểm tra user đã login.

> [!NOTE]
> Ma trận auth phải phân biệt owner, cùng tenant khác owner, khác tenant, guest và resource đã bị xóa. Subscribe thành công chỉ cấp quyền nghe channel; mutation vẫn phải đi qua route/policy riêng.

#### `PresenceChannel`

```php
return new PresenceChannel('rooms.'.$room->id);
// Output: subscriber hợp lệ nhận presence membership payload ngoài event broadcast.
```

**Bản chất.** `PresenceChannel` mở rộng private authorization để chia sẻ danh sách member/ join/leave state; membership payload cũng là dữ liệu cần bảo vệ.

**Khi dùng.** Dùng cho collaboration/chat khi client cần biết ai đang online. Chỉ trả identity/metadata tối thiểu và thiết kế behavior reconnect/leave rõ.

> [!WARNING]
> Test channel auth và payload membership với tenant khác. Presence không phải source of truth cho online state và không thay access control trên action.

Implicit model binding trong callback channel phụ thuộc tên/kiểu tham số và channel route setup; kiểm tra route model binding thật của ứng dụng. Có thể dùng ID rồi query có scope/authorization tường minh nếu cần kiểm soát 404 và tenant boundary.

| Channel | Ai subscribe | Dùng khi | Lưu ý |
| --- | --- | --- | --- |
| `Channel` public | Mọi client | Dữ liệu công khai | Không chứa PII, secret hoặc trạng thái riêng |
| `PrivateChannel` | User được authorize | Cập nhật của owner/tenant | Callback phải xác minh quyền trên resource cụ thể |
| `PresenceChannel` | User được authorize, nhận danh sách thành viên | Chat/cộng tác trực tuyến | Payload membership cũng là dữ liệu cần bảo vệ |
| Encrypted private | Client có shared encryption setup | Payload cần mã hóa ở tầng broadcast | Không thay TLS/key management; không che channel metadata |

Private channel authorization chỉ quyết định quyền subscribe. Nó không thay policy HTTP/domain action và không biến payload thành encrypted transport. Dùng TLS; không gửi credential hoặc thông tin không cần thiết.

### Sanctum SPA và route authorize channel

#### `withBroadcasting($channels, $attributes)`

```php
return Application::configure(basePath: dirname(__DIR__))
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->create();
// Output: channel authorization route được đăng ký với prefix/middleware đã chọn.
```

**Bản chất.** `withBroadcasting()` đăng ký route dùng để authorize private/presence channel trong bootstrap application. Prefix và middleware của route này phải khớp với auth endpoint mà Echo gọi; nó không tự sửa cookie, CORS hay policy callback.

**Khi dùng.** Dùng cho Laravel application cần kiểm soát rõ middleware của broadcast auth route, đặc biệt Sanctum SPA. Chỉ đăng ký route một lần để tránh hai endpoint `/broadcasting/auth` có middleware khác nhau.

> [!WARNING]
> Route trả `401` có thể do session/CORS/stateful domain chứ không phải channel policy. Kiểm tra `route:list`, cookie/CSRF và middleware trước khi nới callback channel thành `true`.

SPA dùng Sanctum session cookie có thể authenticate API nhưng vẫn bị 401 khi gọi broadcast authorization endpoint: route mặc định thường đi qua middleware web/session, trong khi SPA cần stateful API middleware và `auth:sanctum`. Dùng `withBroadcasting()` để đăng ký channel routes với middleware phù hợp; không đăng ký route `channels` lần hai trong `withRouting()`.

Browser vẫn phải gửi session credentials/CSRF theo cấu hình Sanctum SPA và CORS. Nếu dùng bearer token thay session, xác nhận auth guard, token abilities và channel policy riêng. Không nới channel callback thành `return true` để chữa lỗi 401; kiểm tra route registration, cookie/stateful domains, middleware và policy theo thứ tự.

Ví dụ trên thêm prefix `api`, do đó auth route thường là `/api/broadcasting/auth`; cấu hình `authEndpoint` của Echo/client tương ứng và xác nhận route thực bằng `php artisan route:list`. Nếu bỏ prefix thì dùng URL thực tế mà ứng dụng đăng ký. Event gọi `toOthers()` phải dùng trait `InteractsWithSockets`; nếu không, bỏ `toOthers()` hoặc thêm trait vào event class.

## Client: xử lý sự kiện như một tín hiệu

#### `Echo.private(...).listen(...)`

```js
Echo.private(`orders.${orderId}`)
    .listen('.order.status-changed', ({ order_id, status, version }) => {
        if (order_id !== orderId || version <= renderedVersion) return;

        renderedVersion = version;
        updateVisibleStatus(status);
    });
// Output: client chỉ áp dụng event đúng resource và version mới hơn snapshot hiện tại.
```

**Bản chất.** `private()` tạo subscription cần server authorization; `listen()` đăng ký handler theo event name public contract. Đây là stream best-effort, không phải replayable event log và không tự loại event cũ/trùng.

**Khi dùng.** Dùng cho UI realtime khi payload có resource identity và version/sequence để client reconcile. Sau reconnect hoặc phát hiện gap, tải snapshot từ HTTP/read model rồi đăng ký tiếp stream.

> [!NOTE]
> Không cập nhật UI chỉ vì event đến sau; kiểm tra `order_id`, tenant context ở server và version/sequence ở client. Không đặt credential dài hạn vào event payload hoặc query URL của subscription.

Trong hệ thống quan trọng, thêm `event_id`/version/sequence vào payload và bỏ qua event cũ/trùng. Sau reconnect, refresh snapshot qua HTTP thay vì giả định đã nhận đủ event. Optimistic UI cần reconcile với response server.

### Mercure connector trong Laravel Echo

#### `new Echo({ broadcaster: 'mercure', host })`

```js
window.Echo = new Echo({
    broadcaster: 'mercure',
    host: import.meta.env.VITE_MERCURE_HUB_URL,
});
// Output: Echo dùng Mercure connector và EventSource để subscribe tới hub đã cấu hình.
```

**Bản chất.** Mercure connector dùng browser `EventSource` cho server-sent events; server publish URL và browser subscribe URL có thể là hai endpoint khác nhau. Connector không cung cấp replay/durability nếu client mất kết nối ngoài cơ chế hub/app đã thiết kế.

**Khi dùng.** Dùng khi mô hình một chiều server → browser và hạ tầng đã có Mercure hub. Cấu hình `MERCURE_URL` cho server publish, `MERCURE_PUBLIC_URL`/Vite host cho browser; kiểm tra CORS, JWT topic và HTTPS qua proxy.

> [!WARNING]
> Không đặt bearer token dài hạn vào query string vì URL có thể xuất hiện trong log/history. `EventSource` có giới hạn header tùy browser; dùng cơ chế cookie/JWT của hub và test reconnect, origin khác nhau, topic authorization.

Laravel Echo có connector Mercure dùng API `EventSource` của browser, không cần client transport library khác. Connector hỗ trợ public/private/presence/encrypted channels và whispers. Hub URL mặc định là `/.well-known/mercure` trên origin hiện tại; với Vite có thể cấu hình `VITE_MERCURE_HUB_URL` nếu hub khác origin/path.

### Kiểm thử event và broadcast contract

#### `Event::fake()`

```php
Event::fake();

OrderStatusChanged::dispatch(42, 'shipped');

Event::assertDispatched(OrderStatusChanged::class, function ($event): bool {
    return $event->orderId === 42 && $event->status === 'shipped';
});

// Output: event thật không chạy; assertion chỉ xác nhận dispatch/payload.
```

**Bản chất.** `Event::fake()` chặn event dispatcher trong test và ghi nhận event được dispatch. Nó không chạy listener, queue, broadcast driver hay browser.

**Khi dùng.** Dùng unit/feature test để kiểm tra event được phát đúng thời điểm và payload. Với test listener, dùng `Event::fake([...])` có chọn lọc hoặc test handler riêng; đừng kết luận delivery production từ fake.

> [!NOTE]
> Đặt fake trước call path cần kiểm tra; nếu assert listener mà fake toàn bộ event, listener sẽ không chạy và test có thể “pass giả”. Dùng `fakeFor()`/`except()` hoặc test handler riêng khi cần kiểm tra downstream.

#### `Broadcast::fake()`

```php
Broadcast::fake();

broadcast(new OrderStatusChanged(42, 'shipped'));

Broadcast::assertBroadcasted(OrderStatusChanged::class, function ($event, $channels): bool {
    return $event->orderId === 42;
});

// Output: kiểm tra event/channel/payload mà không mở kết nối WebSocket thật.
```

**Bản chất.** `Broadcast::fake()` chặn transport broadcast và cho phép assert event/channel. Nó không chứng minh queue worker đã xử lý hoặc client đã subscribe/nhận.

**Khi dùng.** Dùng để kiểm tra broadcast contract server-side; bổ sung feature/integration test cho channel authorization và Echo/Reverb khi cần kiểm tra network behavior.

> [!NOTE]
> Assert cả channel instance/name, payload và điều kiện event; fake không mở socket, không chạy authorization endpoint và không render Echo. Tách contract test cho Reverb/Pusher và browser test cho reconnect/client behavior.

Server driver và Echo connector là hai cấu hình riêng: `MERCURE_URL` dùng server publish, `MERCURE_PUBLIC_URL` dùng browser subscribe. Xác minh CORS, cookie/credentials, JWT topic authorization và HTTPS xuyên proxy. Native `EventSource` giới hạn cách gửi header tùy trình duyệt; không nhét token dài hạn vào query URL/log. Mercure publish đồng bộ mặc định; `MERCURE_ASYNC=true` đưa publish qua queue. Reconnect không bảo đảm replay event đã lỡ; tải lại state từ API/outbox khi cần.

### Tránh echo lại cho socket vừa gửi mutation

`broadcast($event)->toOthers()` loại socket hiện tại khỏi broadcast để tránh UI cập nhật hai lần khi client đã optimistic-update. Framework dựa vào socket ID (thường header `X-Socket-ID`) do Echo cung cấp; HTTP client và reverse proxy phải giữ header này. Nếu thiếu ID, event vẫn tới socket hiện tại; đừng dùng `toOthers()` làm cơ chế bỏ qua subscriber khác hoặc bảo đảm delivery.

```php
// Controller sau khi lưu thành công:
broadcast(new OrderStatusChanged($order->id, $order->status))->toOthers();
// Output: socket gửi mutation bị loại khỏi fan-out nếu request giữ đúng X-Socket-ID.
```

## Queue, transaction và delivery choice

| Tình huống | Lựa chọn | Trade-off |
| --- | --- | --- |
| Cập nhật UI best-effort | `ShouldBroadcast` | Cần queue worker; client có thể offline |
| Cần dispatch sau commit | `ShouldDispatchAfterCommit`/queue `after_commit` | Tránh đọc dữ liệu chưa commit, không bảo đảm atomic outbox |
| Realtime phải không mất khi enqueue crash | Outbox + publisher | Tăng schema/ops; delivery thường at-least-once, cần idempotency |
| Chỉ test nội dung event | `Event::fake()` assertions | Không chứng minh queue, driver hay Echo nhận được |
| Test broadcast contract | `Broadcast::fake()` và assert channel/payload | Không kiểm chứng network/service thật |

Không nhầm “job broadcast đã xử lý” với “browser đã xác nhận”. Nếu cần acknowledgement, thiết kế endpoint/protocol riêng, có timeout, idempotency và authorization.

## Mẫu kiểm thử

```php
use App\Events\OrderStatusChanged;
use Illuminate\Support\Facades\Broadcast;

Broadcast::fake();

OrderStatusChanged::dispatch(42, 'shipped');

Broadcast::assertBroadcasted(OrderStatusChanged::class);
// Output: fake xác nhận server đã tạo broadcast intent; không mở WebSocket hoặc kiểm tra browser.
```

Kiểm tra authorization channel riêng cho owner, user khác tenant, resource không tồn tại và guest. Fake không thay feature test qua broadcasting auth endpoint hay integration test driver.

## Chọn nhanh

- Dữ liệu hiển thị ngay: broadcast event với payload nhỏ, versioned và allowlisted.
- Không được lộ cross-tenant: private channel + authorization callback theo resource/tenant.
- Cần thành viên hiện diện: presence; chỉ công bố identity/metadata cần thiết.
- Không thể bỏ lỡ sự kiện: persist domain change + outbox, không dựa broadcast làm source of truth.
- Bài toán chỉ cần phản hồi khi poll: HTTP polling/SSE có thể đơn giản hơn WebSocket.

## Ví dụ trọng tâm

Luồng này minh họa cách broadcast một thay đổi nghiệp vụ mà vẫn tách acknowledgement của browser khỏi delivery phía server.

```php
broadcast(new OrderUpdated($order))->toOthers();
// Output: event được gửi đến channel theo authorization; client reconnect không tự bảo đảm nhận đủ event.
```

## So sánh API gần nghĩa

| Lựa chọn | Chọn khi | Đổi lại / rủi ro |
| --- | --- | --- |
| `ShouldBroadcast` | UI cần cập nhật bất đồng bộ, chấp nhận eventual consistency | Phụ thuộc queue/driver; client offline có thể bỏ lỡ event |
| `ShouldBroadcastNow` | Tín hiệu nhỏ cần phát ngay trong call path | Transport latency/exception đi vào request; không tạo delivery receipt |
| `PrivateChannel` | Chỉ user/resource được authorize mới được subscribe | Không chia sẻ membership; vẫn phải authorize mutation HTTP |
| `PresenceChannel` | Cần thêm danh sách member/join/leave cho collaboration | Membership payload là dữ liệu nhạy cảm và không phải source of truth online |
| `Broadcast::fake()` | Test channel/payload server-side | Không kiểm tra WebSocket, Echo, reconnect hoặc browser rendering |
| HTTP snapshot/polling | UI cần state đầy đủ sau reconnect hoặc không cần realtime liên tục | Tốn request/latency hơn; đổi lại dễ reconcile và audit hơn |

## Lưu ý khi sử dụng

> [!WARNING]
> Broadcast chỉ là realtime representation. Domain state phải nằm ở DB/read model/outbox; queue, channel authorization, reconnect và browser acknowledgement là các boundary cần quan sát riêng.

## Tham khảo

- [Broadcasting Laravel 13](https://laravel.com/docs/13.x/broadcasting)
- [Broadcast queue, conditions, `toOthers()` và `ShouldRescue`](https://laravel.com/docs/13.x/broadcasting)
- [Events và dispatch sau commit](https://laravel.com/docs/13.x/events)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Laravel Echo](https://laravel.com/docs/13.x/broadcasting#client-side-installation)
- [Sanctum: xác thực private/presence channel cho SPA](https://laravel.com/docs/13.x/sanctum#authorizing-private-broadcast-channels)
- [Laravel Framework changelog: Mercure Echo connector](https://laravel.com/framework/docs/changelog)

- [Tài liệu Laravel 13 — queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
