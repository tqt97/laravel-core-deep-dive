# Broadcasting và cập nhật realtime

> Laravel 13.x · Docs là rolling reference; kiểm tra `composer.lock`, driver, queue và client Echo của ứng dụng trước khi áp dụng. Broadcast server-side events thường được đẩy qua queue; tự bảo đảm worker và channel authorization.

## Luồng và ranh giới

Broadcasting đẩy thông báo từ ứng dụng sang browser qua WebSocket service (Reverb, Pusher, Ably hoặc Mercure). Client subscribe channel; server quyết định ai được phép subscribe. Đây là đường truyền cập nhật UI, không phải database, event store hay cam kết client đã nhận/xử lý sự kiện.

```text
transaction commit → dispatch event → queue → broadcast driver → channel → Echo listener → UI refresh/reconcile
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
```

- `ShouldBroadcast`: queued broadcast; phù hợp không chặn HTTP response, nhưng cần worker/queue vận hành. Cấu hình queue `after_commit` hoặc `ShouldDispatchAfterCommit` để client không nhận state chưa commit.
- `ShouldBroadcastNow`: gửi đồng bộ trong request/process. Dễ làm tăng latency và làm lỗi broadcast ảnh hưởng luồng gọi; chỉ chọn khi thật sự cần semantics này.
- `ShouldRescue` (Laravel 13) báo cáo exception khi broadcast nhưng không để lỗi broadcast phụ trợ làm hỏng luồng chính; chỉ dùng nếu broadcast thật sự best-effort, còn cần alert/metric và cơ chế client reconcile.
- `broadcastWith()` là allowlist payload. Tránh broadcast cả model nếu có attribute nhạy cảm, relation lớn, hidden fields thay đổi hoặc payload không ổn định.
- `broadcastAs()` tùy chỉnh event name; phía Echo thường cần lắng nghe tên có prefix `.` để bỏ namespace convention.
- `broadcastWhen()` có thể bỏ qua broadcast theo điều kiện; giữ payload/điều kiện ổn định và không dùng nó làm authorization.
- `broadcastQueue()` chọn queue name; attribute `#[Queue('realtime')]` và `#[Connection('redis')]` chọn queue/connection. Worker của queue đó vẫn cần được giám sát riêng.

`ShouldDispatchAfterCommit` xử lý thời điểm dispatch theo transaction; không tạo atomicity giữa DB commit và queue/broadcast. Nếu mất event trong khoảng commit→enqueue là không chấp nhận được, dùng transactional outbox và publisher idempotent.

## Private, presence và encrypted channel

```php
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('orders.{order}', function (User $user, Order $order): bool {
    return $user->id === $order->user_id;
});
```

Implicit model binding trong callback channel phụ thuộc tên/kiểu tham số và channel route setup; kiểm tra route model binding thật của ứng dụng. Có thể dùng ID rồi query có scope/authorization tường minh nếu cần kiểm soát 404 và tenant boundary.

| Channel | Ai subscribe | Dùng khi | Lưu ý |
| --- | --- | --- | --- |
| `Channel` public | Mọi client | Dữ liệu công khai | Không chứa PII, secret hoặc trạng thái riêng |
| `PrivateChannel` | User được authorize | Cập nhật của owner/tenant | Callback phải xác minh quyền trên resource cụ thể |
| `PresenceChannel` | User được authorize, nhận danh sách thành viên | Chat/cộng tác trực tuyến | Payload membership cũng là dữ liệu cần bảo vệ |
| Encrypted private | Client có shared encryption setup | Payload cần mã hóa ở tầng broadcast | Không thay TLS/key management; không che channel metadata |

Private channel authorization chỉ quyết định quyền subscribe. Nó không thay policy HTTP/domain action và không biến payload thành encrypted transport. Dùng TLS; không gửi credential hoặc thông tin không cần thiết.

### Sanctum SPA và route authorize channel

SPA dùng Sanctum session cookie có thể authenticate API nhưng vẫn bị 401 khi gọi broadcast authorization endpoint: route mặc định thường đi qua middleware web/session, trong khi SPA cần stateful API middleware và `auth:sanctum`. Dùng `withBroadcasting()` để đăng ký channel routes với middleware phù hợp; không đăng ký route `channels` lần hai trong `withRouting()`:

```php
// bootstrap/app.php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // Không truyền channels ở đây cho luồng Sanctum SPA.
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->create();
```

Browser vẫn phải gửi session credentials/CSRF theo cấu hình Sanctum SPA và CORS. Nếu dùng bearer token thay session, xác nhận auth guard, token abilities và channel policy riêng. Không nới channel callback thành `return true` để chữa lỗi 401; kiểm tra route registration, cookie/stateful domains, middleware và policy theo thứ tự.

Ví dụ trên thêm prefix `api`, do đó auth route thường là `/api/broadcasting/auth`; cấu hình `authEndpoint` của Echo/client tương ứng và xác nhận route thực bằng `php artisan route:list`. Nếu bỏ prefix thì dùng URL thực tế mà ứng dụng đăng ký. Event gọi `toOthers()` phải dùng trait `InteractsWithSockets`; nếu không, bỏ `toOthers()` hoặc thêm trait vào event class.

## Client: xử lý sự kiện như một tín hiệu

```js
Echo.private(`orders.${orderId}`)
    .listen('.order.status-changed', ({ order_id, status }) => {
        if (order_id !== orderId) return;
        updateVisibleStatus(status);
    });
```

Trong hệ thống quan trọng, thêm `event_id`/version/sequence vào payload và bỏ qua event cũ/trùng. Sau reconnect, refresh snapshot qua HTTP thay vì giả định đã nhận đủ event. Optimistic UI cần reconcile với response server.

### Mercure connector trong Laravel Echo

Laravel Echo có connector Mercure dùng API `EventSource` của browser, không cần client transport library khác. Connector hỗ trợ public/private/presence/encrypted channels và whispers. Hub URL mặc định là `/.well-known/mercure` trên origin hiện tại; với Vite có thể cấu hình `VITE_MERCURE_HUB_URL` nếu hub khác origin/path.

```js
import Echo from 'laravel-echo';

window.Echo = new Echo({
    broadcaster: 'mercure',
    host: import.meta.env.VITE_MERCURE_HUB_URL,
});
```

Server driver và Echo connector là hai cấu hình riêng: `MERCURE_URL` dùng server publish, `MERCURE_PUBLIC_URL` dùng browser subscribe. Xác minh CORS, cookie/credentials, JWT topic authorization và HTTPS xuyên proxy. Native `EventSource` giới hạn cách gửi header tùy trình duyệt; không nhét token dài hạn vào query URL/log. Mercure publish đồng bộ mặc định; `MERCURE_ASYNC=true` đưa publish qua queue. Reconnect không bảo đảm replay event đã lỡ; tải lại state từ API/outbox khi cần.

### Tránh echo lại cho socket vừa gửi mutation

`broadcast($event)->toOthers()` loại socket hiện tại khỏi broadcast để tránh UI cập nhật hai lần khi client đã optimistic-update. Framework dựa vào socket ID (thường header `X-Socket-ID`) do Echo cung cấp; HTTP client và reverse proxy phải giữ header này. Nếu thiếu ID, event vẫn tới socket hiện tại; đừng dùng `toOthers()` làm cơ chế bỏ qua subscriber khác hoặc bảo đảm delivery.

```php
// Controller sau khi lưu thành công:
broadcast(new OrderStatusChanged($order->id, $order->status))->toOthers();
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
```

Kiểm tra authorization channel riêng cho owner, user khác tenant, resource không tồn tại và guest. Fake không thay feature test qua broadcasting auth endpoint hay integration test driver.

## Chọn nhanh

- Dữ liệu hiển thị ngay: broadcast event với payload nhỏ, versioned và allowlisted.
- Không được lộ cross-tenant: private channel + authorization callback theo resource/tenant.
- Cần thành viên hiện diện: presence; chỉ công bố identity/metadata cần thiết.
- Không thể bỏ lỡ sự kiện: persist domain change + outbox, không dựa broadcast làm source of truth.
- Bài toán chỉ cần phản hồi khi poll: HTTP polling/SSE có thể đơn giản hơn WebSocket.

## Nguồn chính thức

- [Broadcasting Laravel 13](https://laravel.com/docs/13.x/broadcasting)
- [Broadcast queue, conditions, `toOthers()` và `ShouldRescue`](https://laravel.com/docs/13.x/broadcasting)
- [Events và dispatch sau commit](https://laravel.com/docs/13.x/events)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Laravel Echo](https://laravel.com/docs/13.x/broadcasting#client-side-installation)
- [Sanctum: xác thực private/presence channel cho SPA](https://laravel.com/docs/13.x/sanctum#authorizing-private-broadcast-channels)
- [Laravel Framework changelog: Mercure Echo connector](https://laravel.com/framework/docs/changelog)
