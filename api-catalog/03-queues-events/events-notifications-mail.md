# Events, Notifications và Mail

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Phải phân biệt event dispatch, listener processing, notification routing và mail provider delivery; mỗi boundary có retry/idempotency riêng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Event dispatch và listener](#event-dispatch-va-listener)
- [Model observers và event suppression](#model-observers-va-event-suppression)
- [Notifications: channel, queue và locale](#notifications-channel-queue-va-locale)
- [Mailables và transport](#mailables-va-transport)
- [Chọn event, notification hay mail trực tiếp](#chon-event-notification-hay-mail-truc-tiep)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Event::dispatch()` / `OrderPaid::dispatch()` | Phát domain event tới listener | Không trả delivery result; side effect cần idempotency |
| `ShouldQueue` / `ShouldQueueAfterCommit` | Chạy listener bất đồng bộ | Queue retry và failure semantics trở thành một phần contract |
| `Event::fake()` / `assertDispatched()` | Kiểm tra event orchestration | Không chứng minh listener/consumer đã chạy |
| `Model::where(...)->update(...)` | Bulk write không hydrate từng model | Không phát model event theo từng row |
| `saveQuietly()` / `withoutEvents()` | Suppress event có chủ đích | Có thể bỏ invariant/side effect bắt buộc |
| `Event::defer()` | Trì hoãn event tới cuối closure | Không phải DB transaction hoặc outbox |
| `Notification::send()` / `sendNow()` | Gửi notification qua channel | `sendNow()` bỏ queue, không đồng nghĩa provider đã giao |
| `via($notifiable)` | Chọn channel theo từng recipient | Channel selection khác authorization và delivery |
| `Mail::to(...)->send/queue/later()` | Render và gửi hoặc enqueue email | Delivery provider, retry và idempotency cần theo dõi riêng |
| `Mail::to(...)->cc(...)` | Thêm recipient vào cùng mail intent | Không phải fan-out độc lập theo recipient |

## Event dispatch và listener

#### `Event::listen(Event::class, Listener::class)`

```php
Event::listen(OrderPaid::class, RebuildOrderProjection::class);

OrderPaid::dispatch($order);
// Output: listener được resolve và gọi theo event registration; thứ tự listener không phải delivery guarantee.
```

**Bản chất.** `Event::listen()` đăng ký mapping event → listener trong dispatcher hiện tại. Registration chỉ quyết định ai được gọi khi event dispatch; nó không tạo durable log, không bảo đảm thứ tự giữa nhiều listener và không tự biến listener thành queued work.

**Khi dùng.** Dùng cho registration động hoặc bootstrap mapping có chủ đích. Với listener cố định, ưu tiên discovery/provider convention để manifest deterministic; listener cần bất đồng bộ thì implement `ShouldQueue` riêng.

> [!NOTE]
> Khi kiểm tra, một lần dispatch chỉ tạo một lần listener invocation dù provider được boot lại; listener phải nhận đúng event class. Không đăng ký mapping phụ thuộc request/user state, vì worker và HTTP process có lifecycle khác nhau.

#### `OrderPaid::dispatch()`

```php
OrderPaid::dispatch($order);
// Output: event class được dispatch tới listener; return value không phải delivery receipt.
```

**Bản chất.** Static dispatch trên event class biểu đạt một domain fact; listener thực hiện phản ứng. Tách side effect ra listener giúp caller không cần biết cache, email hay search indexing.

**Khi dùng.** Dùng cho domain fact có thể có nhiều consumer. Nếu caller cần kết quả đồng bộ hoặc phải rollback cùng mutation, gọi application service trong transaction thay vì trông chờ listener.

> [!NOTE]
> Event dispatch chỉ là điểm bắt đầu của fan-out: một listener sync có thể làm caller fail, còn listener queued có thể thất bại sau đó. Test riêng số lần dispatch, listener failure và provider side effect; không dùng `assertDispatched()` làm delivery receipt.

#### `Event::dispatch(...)`

```php
Event::dispatch(new OrderPaid($order));
// Output: facade chuyển event object qua dispatcher hiện tại; listener sync/queued tùy contract của listener.
```

**Bản chất.** `Event::dispatch()` là facade-level entrypoint hữu ích khi event object đã được tạo hoặc cần dispatch dynamic. Nó không làm event durable hơn static dispatch và không trả provider/consumer delivery receipt.

**Khi dùng.** Dùng khi caller cần truyền event object đã cấu hình hoặc code đang làm việc qua dispatcher facade. Giữ event immutable và không nhét quyết định authorization/request state vào event.

> [!NOTE]
> Khi kiểm tra, listener nhận đúng event object và số lần dispatch đúng invariant (thường là một lần); facade call thành công không chứng minh listener đã ACK. Nếu event phải đợi transaction, dùng `ShouldDispatchAfterCommit`/outbox thay vì đổi entrypoint.

#### `ShouldQueueAfterCommit`

```php
final class UpdateSearchProjection implements ShouldQueueAfterCommit
{
    public function handle(OrderPaid $event): void
    {
        // Đọc trạng thái sau commit; handler vẫn phải idempotent.
    }
}

// Output: listener chỉ được enqueue sau khi transaction commit thành công.
```

**Bản chất.** `ShouldQueueAfterCommit` làm listener queue đợi transaction hiện hành commit trước khi enqueue. Nó ngăn consumer thấy dữ liệu chưa commit nhưng không tạo atomicity giữa DB và queue broker.

**Khi dùng.** Dùng cho projection/email/indexing đọc record vừa thay đổi. Nếu mất event sau commit là không chấp nhận được, cần transactional outbox và publisher retry.

> [!IMPORTANT]
> Khi kiểm tra, rollback không enqueue listener, commit mới enqueue listener, còn crash sau commit vẫn để lộ khoảng trống DB đã commit nhưng queue chưa nhận. `ShouldQueueAfterCommit` chỉ điều chỉnh thời điểm enqueue; không biến database commit và queue publish thành một transaction chung.

| API/cấu hình | Ý nghĩa | Giới hạn |
| --- | --- | --- |
| `Event::listen(Event::class, Listener::class)` | Đăng ký listener | Thứ tự/listener discovery là cấu hình app; không đảm bảo delivery bền vững |
| `ShouldQueue` trên listener | Listener được đẩy vào queue | Thêm retry, serialization và failure modes của queue |
| `ShouldQueueAfterCommit` trên listener | Chỉ enqueue listener sau commit | Tránh consumer đọc dữ liệu chưa commit; không thay outbox |
| `ShouldHandleEventsAfterCommit` | Chờ transaction commit trước khi xử lý model event | Không thay transactional outbox; process có thể chết sau commit trước dispatch |
| `ShouldDispatchAfterCommit` trên event | Delay event dispatch đến commit | Tương tự: commit và broker không thành một transaction chung |
| `Event::fake()` | Chặn event thật và ghi nhận dispatch trong test | Fake trước hành động; một số event framework cần `except()` hoặc `fakeFor()` |
| `Event::assertDispatched(...)` | Khẳng định dispatch và kiểm tra payload | Không kiểm tra listener đã chạy thành công |

### Queued listener: retry, queue và failure callback

#### `ShouldQueue`

```php
final class UpdateSearchIndex implements ShouldQueue
{
    public function handle(OrderPaid $event): void
    {
        SearchOrder::upsertFromDatabase($event->orderId);
    }
}
// Output: listener được đưa thành queued job thay vì chạy trong call path dispatch event.
```

**Bản chất.** `ShouldQueue` chuyển listener sang queue handler; serialization, worker timeout, retry và failed-job storage trở thành một phần contract. Event dispatch thành công chỉ chứng minh listener job đã được tạo theo queue semantics.

**Khi dùng.** Dùng cho indexing, mail, webhook và side effect không cần trả kết quả đồng bộ. Handler phải đọc lại state cần thiết và idempotent vì worker có thể retry sau khi side effect đã xảy ra.

> [!NOTE]
> Nếu listener serialize model rồi worker chạy sau khi record đổi/xóa, kết quả phải được quyết định rõ: re-query, bỏ qua, hay đưa failed workflow. Với dữ liệu vừa ghi trong transaction, `ShouldQueue` một mình vẫn có thể enqueue quá sớm; thêm after-commit contract và test rollback.

#### `ShouldHandleEventsAfterCommit`

```php
final class OrderObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Order $order): void
    {
        OrderProjection::refresh($order->getKey());
    }
}
// Output: model observer chờ transaction hiện hành commit rồi mới xử lý event.
```

**Bản chất.** `ShouldHandleEventsAfterCommit` áp dụng boundary sau commit cho model observer/event handler. Nó tránh observer nhìn thấy state chưa commit nhưng không đảm bảo process sẽ publish lại nếu chết sau commit.

**Khi dùng.** Dùng cho observer đọc projection hoặc gửi side effect dựa trên row vừa thay đổi. Nếu publication không được phép mất, ghi outbox trong cùng transaction và xử lý outbox riêng.

> [!WARNING]
> Với nested transaction, handler chỉ nên chạy sau outer transaction commit; rollback outer phải không tạo projection/mail. Process chết sau commit vẫn có thể làm mất side effect, nên audit/outbox không được phụ thuộc riêng vào interface này.

#### `ShouldDispatchAfterCommit`

```php
final class OrderPaid implements ShouldDispatchAfterCommit
{
    public function __construct(public int $orderId) {}
}

DB::transaction(fn () => OrderPaid::dispatch($order->id));
// Output: event chỉ được dispatch sau commit; rollback thì event không được phát.
```

**Bản chất.** `ShouldDispatchAfterCommit` trì hoãn chính event dispatch đến khi transaction thành công. Nó khác `ShouldQueueAfterCommit` ở điểm boundary: một cái điều khiển event publication, một cái điều khiển enqueue của queued listener.

**Khi dùng.** Dùng khi mọi listener của domain event đều không được nhìn thấy transaction chưa commit. Với event cần durable publication, kết hợp outbox vì DB commit và broker publish vẫn là hai hệ thống.

> [!NOTE]
> Khi kiểm tra, event chỉ tồn tại sau commit nếu đó là contract đã chọn; rollback không được tạo projection/mail, còn listener sync/queued phải có outcome riêng. Nếu rollback vẫn cần audit, ghi compensating record/outbox thay vì trông chờ event đã bị bỏ.

#### `Event::fake()`

```php
Event::fake([OrderPaid::class]);

$service->markOrderPaid($order);
// Output: OrderPaid bị chặn khỏi listener thật và được ghi lại trong fake dispatcher.
```

**Bản chất.** `Event::fake()` thay dispatcher thật bằng fake trong phạm vi test, nên event được ghi nhận nhưng listener không chạy. Nó không mô phỏng queue, broadcast, transaction commit hay provider side effect.

**Khi dùng.** Dùng để cô lập orchestration của service và giới hạn event cần fake bằng allowlist. Khi muốn kiểm tra listener thật, dùng `fakeFor()`/`except()` có chọn lọc hoặc chạy handler ở test riêng.

> [!NOTE]
> Cài fake trước call path cần kiểm tra và assert cả nhánh listener không được gọi. Fake toàn bộ event rồi assert downstream là test sai tầng; cần tách assertion dispatch khỏi worker/provider integration test.

#### `Event::assertDispatched(...)`

```php
Event::fake();

$service->markOrderPaid($order);

Event::assertDispatched(OrderPaid::class, fn (OrderPaid $event): bool =>
    $event->orderId === $order->id
);
// Output: assertion xác nhận event và payload predicate; listener thật không chạy.
```

**Bản chất.** `assertDispatched()` kiểm tra event dispatcher đã ghi nhận event phù hợp predicate. Nó không kiểm tra listener execution, queue completion, broadcast delivery hoặc provider side effect.

**Khi dùng.** Dùng để test orchestration và payload contract ở feature/unit test. Test listener/queue/provider ở lớp riêng để không biến một assertion fake thành bằng chứng end-to-end.

> [!NOTE]
> Gọi `Event::fake()` trước hành động cần kiểm tra và assert cả số lần dispatch khi duplicate gây hậu quả. Với event framework cần chạy thật, dùng `fakeFor()`/`except()` có chọn lọc.

#### `queueable(...)`

```php
Event::listen(queueable(function (OrderPaid $event): void {
    RebuildOrderProjection::for($event->orderId);
})->onConnection('redis')->onQueue('domain-events')->catch(
    function (OrderPaid $event, Throwable $exception): void {
        ReportListenerFailure::for($event->orderId, $exception);
    }
));
// Output: closure listener được enqueue vào connection/queue đã chọn; catch chạy sau khi retry cạn.
```

**Bản chất.** `queueable()` biến closure listener thành queued listener có thể cấu hình connection, queue, delay và failure callback. Nó tiện cho consumer nhỏ nhưng không có class riêng để chứa policy phức tạp, versioning hoặc dependency rõ ràng.

**Khi dùng.** Dùng cho listener ngắn, local và ít tái sử dụng. Khi logic có retry policy, authorization/context, test nhiều nhánh hoặc cần observability riêng, tạo listener class implement `ShouldQueue` để contract được nhìn thấy rõ.

> [!NOTE]
> `catch()` là failure hook sau retry, không phải transaction rollback và không tự retry lần nữa. Ghi failure metadata có idempotency; không gửi cùng side effect lần hai từ callback nếu chưa có delivery key.

Listener implement `ShouldQueue` có thể khai báo `tries`, `backoff`, `retryUntil`, `maxExceptions`, `timeout` như job; chọn cửa sổ theo loại lỗi. Ví dụ `tries` cao nhưng `maxExceptions` thấp cho phép chờ/release vì quota mà vẫn dừng sớm khi dependency liên tục ném exception. Mọi listener retry phải idempotent vì worker có thể chết sau side effect trước khi ACK.

Với listener closure ít cần tái sử dụng, `queueable()` phù hợp khi connection, queue và failure callback đã được cấu hình rõ trong registration; nếu logic lớn dần, chuyển sang listener class để tránh policy bị ẩn trong closure.

Event discovery có thể cache bằng `php artisan event:cache` (hoặc deployment `optimize`) và xóa bằng `event:clear`; chạy sau khi code listener mới đã được deploy. `event:list` hữu ích kiểm tra listener manifest khi event không được xử lý. Closure đăng ký thủ công vẫn thuộc bootstrap code, không biến thành discovered class listener.

Với event liên quan ghi DB:

```php
// Event class implements ShouldDispatchAfterCommit.
DB::transaction(function () use ($order) {
    $order->markPaid();
    OrderPaid::dispatch($order); // event có ShouldDispatchAfterCommit
});
// Output: event chỉ được dispatch sau commit; rollback không tạo event cho listener.
```

Dispatch sau commit tránh consumer đọc trạng thái chưa commit, nhưng vẫn có cửa sổ mất event nếu process chết sau commit. Khi cần đảm bảo publication, ghi outbox row cùng transaction rồi publish/retry riêng.

## Model observers và event suppression

#### `Model::where(...)->update(...)`

```php
 $updated = User::query()->where('inactive', true)->update(['status' => 'archived']);
// Output: $updated là số row affected; model events/observers không chạy cho từng row.
```

**Bản chất.** Bulk `update()` phát SQL trực tiếp và không hydrate từng model, nên không chạy `saving/updating/updated` theo từng record.

**Khi dùng.** Dùng cho maintenance/bulk state change khi lifecycle side effect không cần chạy. Nếu cần observer, audit row hoặc per-model policy, lấy model theo chunk và xử lý explicit.

> [!NOTE]
> `$updated` chỉ là số row affected; không có model instance để chạy `updated` observer, cast-level mutation hay per-row policy. Nếu search/cache/audit là invariant, dùng chunk + explicit service hoặc bulk write kèm outbox riêng.

#### `saveQuietly()`

```php
$user->saveQuietly();
// Output: model được lưu nhưng model events của lần save này bị suppress.
```

**Bản chất.** `saveQuietly()` chỉ suppress events trong lần save của model đó; nó không bypass database constraint, cast, dirty checking hoặc authorization.

**Khi dùng.** Dùng khi caller đã tự thực hiện side effect/invalidation tương ứng và muốn tránh observer chạy lại. Đặt tên service/method rõ để suppression không bị dùng âm thầm.

> [!NOTE]
> Khi kiểm tra, DB write vẫn hoàn tất dù observer không chạy, và constraint/rollback vẫn được xử lý như write bình thường. Không dùng để che một invariant mà observer đang bảo vệ; phải chuyển invariant đó xuống database hoặc application service.

#### `withoutEvents()`

```php
$result = User::withoutEvents(fn () => User::create($payload));
// Output: callback chạy với model events tạm thời bị suppress; $result vẫn là User đã tạo.
```

**Bản chất.** `withoutEvents()` suppress events trong callback scope của model; cần tránh để exception làm caller tưởng side effect event đã được phát.

**Khi dùng.** Dùng cho import/rebuild khi side effect được thay bằng batch process riêng. Với code domain thông thường, giữ events bật để không tạo đường ghi thiếu invariant.

> [!NOTE]
> `withoutEvents()` ảnh hưởng toàn bộ model events trong callback, kể cả call lồng từ service khác; exception không tự phát bù event đã bị suppress. Giới hạn scope nhỏ và ghi rõ side effect/audit thay thế.

#### `Event::defer()`

```php
Event::defer(function () use ($payload): void {
    $user = User::create($payload['user']);
    $user->posts()->createMany($payload['posts']);
});
// Output: events phát sinh trong closure được defer tới khi closure kết thúc thành công.
```

**Bản chất.** `Event::defer()` gom event dispatch trong closure và phát sau khi closure kết thúc; nó không bao bọc DB transaction và không tạo outbox.

**Khi dùng.** Dùng khi một use case tạo nhiều model liên quan và listener cần thấy tập dữ liệu hoàn chỉnh. Kết hợp `DB::transaction()` nếu các write phải atomic.

> [!NOTE]
> Closure throw trước khi kết thúc sẽ không tạo cùng semantics với một event đã publish; nested defer còn phụ thuộc outer scope. `defer()` chỉ gom dispatch trong memory của call path, không persist event và không thay transaction/outbox.

Observers gom `created`, `updated`, `deleted`, `restored` và các lifecycle callbacks theo model. Dùng chúng cho phản ứng gắn với persistence; tránh nhét orchestration nghiệp vụ lớn vào observer vì nó khiến side effects khó lần theo.

Bulk query như `Model::where(...)->update(...)` không hydrate và phát model event theo từng row. `saveQuietly()`/`withoutEvents()` bỏ các listener tương ứng; chúng không phải tối ưu vô hại nếu observer đang giữ invariant hay side effect bắt buộc.

Khi use case tạo nhiều model liên quan và listener cần thấy toàn bộ tập sau khi tạo, Laravel 13 có `Event::defer()`:

```php
Event::defer(function () use ($payload): void {
    $user = User::create($payload['user']);
    $user->posts()->createMany($payload['posts']);
});
// Output: listener của các event trong closure chạy sau khi closure hoàn tất thành công.
```

Events trong closure được dispatch sau khi closure kết thúc; nếu closure ném exception thì deferred events không được dispatch. Đây không phải DB transaction: nếu một insert lỗi mà không có transaction, các write trước đó vẫn có thể commit. Dùng `DB::transaction()` cho atomic writes; `Event::defer()` chỉ điều khiển thời điểm listener chạy sau khi đủ related rows được tạo.

## Notifications: channel, queue và locale

Notification hỗ trợ nhiều channel qua `via($notifiable)`, như mail, database, broadcast, SMS hoặc channel package. Mỗi channel có delivery contract riêng; cùng một notification không nên mặc định có cùng latency, retry hay transaction semantics.

#### `Notification::send()`

```php
Notification::send($users, new InvoiceReady($invoice));
// Output: notification được route tới các notifiable; queue hay sync phụ thuộc notification contract.
```

**Bản chất.** `send()` dispatch notification qua `via()` của từng recipient. Nếu notification implement `ShouldQueue`, channel work được enqueue; API không phải provider delivery receipt.

**Khi dùng.** Dùng khi gửi tới tập user/model đã resolve. Chọn queue/connection theo channel và giữ notification idempotent nếu provider retry.

> [!NOTE]
> Một notification có thể fan-out thành nhiều channel và mỗi channel có retry/queue riêng. Assert recipient, channel và payload theo từng channel; dùng sandbox/provider test để phân biệt “đã route” với “provider đã accept/deliver”.

#### `via($notifiable)`

```php
public function via(object $notifiable): array
{
    return $notifiable->prefersSms()
        ? ['vonage']
        : ['mail', 'database'];
}
// Output: mỗi notifiable được chọn channel theo preference của chính nó.
```

**Bản chất.** `via()` là bước resolve channel cho từng notifiable; nó quyết định fan-out nào được tạo, không phải authorization check và cũng không phải delivery result. Cùng một notification có thể tạo graph channel khác nhau cho hai recipient.

**Khi dùng.** Dùng cho preference/eligibility đã được resolve từ server, ví dụ user chọn email hoặc SMS. Giữ method thuần và ổn định; không gọi provider hoặc mutate domain state trong lúc chọn channel.

> [!WARNING]
> Khi kiểm tra, recipient A có `['mail', 'database']` còn recipient B có `['vonage']`, và failure của mail không được tự suy diễn là database notification cũng fail. Nếu channel selection phụ thuộc state thay đổi, ghi delivery plan/version để retry không gửi sai kênh.

#### `Notification::sendNow()`

```php
Notification::sendNow($user, new InvoiceReady($invoice));
// Output: channel được xử lý đồng bộ trong call path, kể cả notification có ShouldQueue.
```

**Bản chất.** `sendNow()` bypass queue cho lần gửi này; provider latency/exception đi thẳng vào caller và có thể làm request fail.

**Khi dùng.** Chỉ dùng cho notification nhỏ khi caller thực sự cần xử lý ngay. Không dùng để biến delivery provider thành exactly-once.

> [!WARNING]
> `sendNow()` kéo latency và exception của provider vào request hiện tại; nếu provider timeout sau khi đã nhận message, retry ở caller vẫn có thể gửi trùng. Chỉ dùng khi deadline rõ và có delivery/idempotency strategy.

#### `Notification::route(...)->notify()`

```php
Notification::route('mail', $address)->notify(new InvoiceReady($invoice));
// Output: notification gửi tới on-demand route; không cần một User model làm notifiable.
```

**Bản chất.** `route()` tạo on-demand notifiable với channel address được caller cung cấp; địa chỉ không tự được authorize hay canonicalize.

**Khi dùng.** Dùng cho recipient ngoài model khi address đã được server resolve. Không truyền email/phone tùy ý từ client nếu đây là flow có quyền riêng tư.

> [!NOTE]
> `route()` nhận địa chỉ do caller cung cấp, nên email/phone hợp lệ về syntax vẫn có thể là recipient không được phép. Resolve recipient từ server state, áp rate limit và redaction; không cho client tự chọn địa chỉ nhạy cảm.

#### `viaConnections()`

```php
public function viaConnections(): array
{
    return ['mail' => 'redis', 'database' => 'sync'];
}
// Output: mỗi channel được route tới queue connection riêng theo notification contract.
```

**Bản chất.** `viaConnections()` chọn queue connection theo channel; mail có thể dùng Redis trong khi database notification chạy sync. Nó không chọn queue name và không thay provider retry policy.

**Khi dùng.** Dùng khi channel có backend/throughput khác nhau. Connection name phải là server configuration và worker phải chạy cùng topology.

> [!NOTE]
> Khi kiểm tra, mail job mang connection `redis`, database notification mang connection `sync`; không được suy ra delivery từ metadata này. Connection đúng vẫn không chứng minh queue có worker hoặc channel delivery thành công.

#### `viaQueues()`

```php
public function viaQueues(): array
{
    return ['mail' => 'mail-low', 'database' => 'default'];
}
// Output: mail và database notification đi vào queue name khác nhau.
```

**Bản chất.** `viaQueues()` chọn queue name theo channel, khác `viaConnections()` là chọn backend connection. Nó không biến nhiều channel thành một transaction aggregate.

**Khi dùng.** Dùng để tách SLO mail chậm khỏi database notification hoặc broadcast realtime. Worker phải lắng nghe đúng queue và failure policy phải rõ cho từng channel.

> [!WARNING]
> Notification có thể gửi thành công ở một channel và fail ở channel khác. Persist delivery status theo channel; đừng retry toàn notification mù nếu provider đã nhận một phần.

#### `locale()`

```php
$user->notify((new InvoiceReady($invoice))
    ->locale('vi'));
// Output: notification chọn locale `vi` cho lần gửi này.
```

**Bản chất.** `locale()` override locale của notification cho recipient/call hiện tại; nó không thay locale fallback, template translation key hoặc consent policy.

**Khi dùng.** Dùng khi locale đã được resolve từ server/user preference. Không nhận locale tùy ý từ client nếu có thể gây template injection hoặc cross-tenant content.

> [!NOTE]
> Khi kiểm tra, notification chọn locale override khi có giá trị, rồi fallback theo locale đã cấu hình khi không có override; queued notification vẫn phải giữ locale qua serialization. Locale đúng chỉ chọn nội dung ngôn ngữ, không chứng minh notification được gửi.

#### `shouldSend()`

```php
public function shouldSend(object $notifiable, string $channel): bool
{
    return $channel !== 'mail' || $this->invoice->isStillPayable();
}
// Output: channel mail bị veto nếu invoice đã không còn payable tại thời điểm worker xử lý.
```

**Bản chất.** `shouldSend()` là re-check trước channel delivery, thường chạy sau enqueue nên state có thể khác lúc dispatch. Nó không phải authorization policy tổng quát và không chống duplicate delivery.

**Khi dùng.** Dùng để hủy notification đã stale như invoice void/unsubscribe. Ghi reason/metric khi trả false để phân biệt business veto với provider failure.

> [!WARNING]
> Khi kiểm tra, notification stale bị veto ở đúng channel khi worker xử lý, nhưng hai job đồng thời vẫn có thể cùng vượt predicate. `shouldSend()` chỉ là business gate; cần delivery key/unique constraint/provider idempotency để chống gửi trùng.

#### `NotificationSending`

```php
Event::listen(NotificationSending::class, function (NotificationSending $event): ?bool {
    return $event->channel === 'mail' && $event->notifiable->allowsMail();
});
// Output: listener chạy trước channel send; trả false để veto riêng recipient/channel này.
```

**Bản chất.** `NotificationSending` là pre-send event và cho phép listener trả `false` để ngăn một lần gửi. Nó không thay authorization policy tổng quát và không tạo audit record nếu listener chỉ veto trong memory.

**Khi dùng.** Dùng cho consent/business veto tại boundary channel khi notification đã được route. Ghi reason/metric nếu business cần biết vì sao channel bị bỏ qua.

> [!WARNING]
> Không dùng `NotificationSending` thay cho authorization hoặc idempotency. Hai worker có thể cùng qua predicate; delivery key/unique constraint vẫn cần nếu gửi trùng gây hậu quả.

#### `NotificationSent`

```php
Event::listen(NotificationSent::class, function (NotificationSent $event): void {
    DeliveryMetric::recordAttempt($event->notification, $event->channel, $event->response);
});
// Output: channel adapter đã trả response; metric ghi nhận attempt theo semantics của adapter.
```

**Bản chất.** `NotificationSent` phát sau khi channel adapter hoàn tất theo semantics của nó. Response có thể là provider response hoặc object channel, không phải bằng chứng người nhận đã đọc hay message đã giao cuối cùng.

**Khi dùng.** Dùng để ghi latency, provider message ID và delivery attempt. Lưu delivery key trước/sau provider call theo protocol của provider để reconciliation được khi connection mất.

> [!WARNING]
> Provider có thể accept message rồi app chết trước khi listener ghi metric; cũng có thể timeout sau khi provider đã nhận. Không retry từ listener một cách mù vì có thể duplicate side effect.

#### `afterSending()`

```php
public function afterSending(object $notifiable, string $channel, mixed $response): void
{
    DeliveryMetric::record($this->deliveryId, $channel, $response);
}
// Output: callback của notification nhận response sau channel send để ghi telemetry cục bộ.
```

**Bản chất.** `afterSending()` là hook gắn trên notification cho post-send telemetry; nó chạy trong flow notification và không phải queue callback độc lập hay transaction boundary.

**Khi dùng.** Dùng cho metric/context nhỏ, không dùng để thực hiện domain mutation, gửi notification khác hoặc quyết định retry. Tách side effect nghiệp vụ sang listener/outbox có delivery contract riêng.

> [!NOTE]
> Nếu telemetry throw hoặc timeout, có thể làm flow notification fail sau provider call. Bắt lỗi/đẩy metric non-blocking phù hợp và không suy ra retry an toàn từ hook này.

#### `#[DeleteWhenMissingModels]`

```php
#[DeleteWhenMissingModels]
final class InvoiceReady implements ShouldQueue
{
    public function __construct(public Invoice $invoice) {}
}
// Output: job bị xóa khi model serialize không còn tồn tại theo attribute semantics.
```

**Bản chất.** Attribute chọn behavior bỏ queued notification khi model liên quan missing; nó không nên che mất dữ liệu bắt buộc cho audit/payment.

**Khi dùng.** Dùng khi resource bị xóa thì notification không còn giá trị. Với compliance/audit, dùng failure path hoặc snapshot primitive rõ ràng.

> [!WARNING]
> Khi kiểm tra, model missing làm queued notification bị bỏ theo policy, trong khi tenant scope sai hoặc retry policy không được nuốt thành success. “Đã xóa job” không phải “đã xử lý thành công”; cần metric để phân biệt dropped notification.

#### `Notification::fake()`

```php
Notification::fake();
$user->notify(new InvoiceReady($invoice));
// Output: channel dispatch bị fake; provider thật không được gọi.
```

**Bản chất.** `Notification::fake()` chặn channel dispatch và giữ record để assertion; nó không render template hoặc gọi provider.

**Khi dùng.** Dùng unit/feature test cho routing và payload. Dùng sandbox/contract test riêng cho mail/SMS/push provider.

> [!NOTE]
> Khi kiểm tra, fake được cài trước action, notification được ghi vào fake khi orchestration chạy, còn provider thật không nhận request. Nhánh `shouldSend()` false và delivery/retry phải có test riêng; fake pass không phải delivery proof.

#### `Notification::assertSentTo(...)`

```php
Notification::assertSentTo($user, InvoiceReady::class, function (InvoiceReady $notification): bool {
    return $notification->invoice->is($invoice);
});
// Output: fake xác nhận đúng notifiable và notification payload predicate.
```

**Bản chất.** `assertSentTo()` match recipient/class và có thể kiểm tra payload bằng callback; nó không chứng minh channel nào đã gửi thành công nếu notification fan-out nhiều channel.

**Khi dùng.** Dùng để test routing tới user/model cụ thể, kết hợp assertion channel/payload khi mỗi channel có contract khác nhau.

> [!NOTE]
> Nếu notification bị `shouldSend()` veto hoặc queue chưa chạy, assertion behavior phụ thuộc fake path đang test. Tách orchestration assertion khỏi worker/provider integration test.

## Mailables và transport

```php
Mail::to($user->email)
    ->cc($manager->email)
    ->queue(new InvoiceReady($invoice));

Mail::to($user->email)->later(now()->addMinutes(5), new Reminder($invoice));
// Output: mailable được queue; reminder chỉ khả dụng sau delay và vẫn phải re-check state khi worker chạy.
```

#### `Mail::to(...)->cc(...)`

```php
Mail::to($user->email)
    ->cc($manager->email)
    ->queue(new InvoiceReady($invoice));
// Output: mailable được enqueue với primary recipient và CC recipient trong cùng message intent.
```

**Bản chất.** `cc()` thêm recipient vào message envelope của mailable; nó không tạo một queued job độc lập cho từng địa chỉ và không đảm bảo provider phân phối nguyên tử cho toàn bộ recipient.

**Khi dùng.** Dùng khi các địa chỉ thực sự thuộc cùng email intent và có quyền xem cùng nội dung. Nếu mỗi recipient có consent, locale hoặc retry policy khác nhau, tách thành notification/channel delivery riêng.

> [!WARNING]
> Khi kiểm tra, `to`, `cc`, header và rendered content không làm lộ dữ liệu cho người không có quyền; provider có thể accept một phần recipient rồi timeout. Không dùng `cc()` để mô phỏng fan-out có policy độc lập hoặc gửi dữ liệu tenant chéo.

#### `Mail::to(...)->send($mailable)`

```php
Mail::to($user->email)->send(new InvoiceReady($invoice));
// Output: mailable được render và gửi đồng bộ; provider latency nằm trong request.
```

**Bản chất.** `send()` thực hiện transport trong call path hiện tại; exception/provider timeout trả trực tiếp cho caller nhưng không chứng minh người nhận đã đọc.

**Khi dùng.** Chỉ dùng cho flow nhỏ có deadline đủ rộng. Email nghiệp vụ thường nên queue để tách latency và retry khỏi HTTP request.

> [!NOTE]
> Khi kiểm tra, `send()` truyền exception/timeout về caller, nhưng timeout sau khi provider nhận vẫn là trạng thái không chắc chắn và có thể retry trùng. Không log rendered body/header chứa PII hoặc secret.

#### `Mail::to(...)->queue($mailable)`

```php
Mail::to($user->email)->queue(new InvoiceReady($invoice));
// Output: mail job được enqueue; worker sẽ render/send sau.
```

**Bản chất.** `queue()` serialize mailable/job và tách delivery khỏi request; recipient/model state có thể thay đổi trước lúc worker xử lý.

**Khi dùng.** Dùng cho email không cần response chờ provider. Snapshot primitive cần thiết, chọn queue riêng và thiết kế idempotency/reconciliation.

> [!NOTE]
> `queue()` chỉ ghi ý định gửi vào queue; mailable có thể hydrate state khác lúc enqueue và worker có thể retry sau timeout mơ hồ. Snapshot dữ liệu cần thiết, không serialize secret, và lưu delivery key nếu duplicate email có hậu quả.

#### `Mail::to(...)->later($when, $mailable)`

```php
Mail::to($user->email)->later(now()->addMinutes(5), new Reminder($invoice));
// Output: mail job chỉ khả dụng sau thời điểm delay theo queue backend.
```

**Bản chất.** `later()` kết hợp mail queue với delay; nó không tự hủy reminder khi invoice đã paid hoặc user unsubscribe.

**Khi dùng.** Dùng cho reminder có điều kiện hủy rõ; kiểm tra state mới nhất trong job/`shouldSend()` trước khi gửi.

> [!NOTE]
> `later()` chỉ trì hoãn thời điểm job khả dụng; nó không tự hủy khi invoice đã paid hoặc user unsubscribe. Worker phải re-check state/consent tại thời điểm gửi và xử lý duplicate sau retry.

#### `Mailable::withSymfonyMessage(...)`

```php
public function withSymfonyMessage(Email $message): void
{
    $message->getHeaders()->addTextHeader('X-Workflow-ID', $this->workflowId);
}
// Output: transport message nhận header bổ sung trước khi gửi.
```

**Bản chất.** `withSymfonyMessage()` mở seam ở transport-level message; nó gắn mailable với Symfony Mailer implementation và không đổi delivery semantics.

**Khi dùng.** Dùng cho provider header/correlation ID khi API Mailable cấp cao không đủ. Giữ value server-controlled và test cả queued rendering.

> [!WARNING]
> Khi kiểm tra, header xuất hiện đúng trên Symfony message cả ở sync và queued rendering, không bị trùng khi retry render. Không đưa token/PII dư thừa vào header và không dùng transport hook để thực hiện domain mutation hoặc retry send.

#### `Mail::fake()`

```php
Mail::fake();
$service->sendInvoice($invoice);
// Output: mail transport bị fake; provider thật không được gọi.
```

**Bản chất.** `Mail::fake()` chặn transport và lưu sent/queued mailable để assertion; nó không render/validate provider protocol như production.

**Khi dùng.** Dùng feature test cho recipient, queue và mailable class; thêm provider sandbox/contract test cho MIME, attachment và auth.

> [!NOTE]
> Khi kiểm tra, `Mail::fake()` phải được gọi trước action; `queue()` chỉ làm tăng queued fake, `send()` chỉ làm tăng sent fake, còn recipient/delay phải được assert riêng. Attachment MIME, auth provider và timeout sau khi provider nhận phải test ở sandbox.

| API | Kết quả/hành vi | Chọn khi |
| --- | --- | --- |
| `Mail::to(...)->send($mailable)` | Gửi đồng bộ | Tác vụ nhỏ, chấp nhận thời gian provider trong request |
| `queue($mailable)` | Dispatch mail job | Gửi bất đồng bộ, cần queue worker |
| `later($when, $mailable)` | Dispatch có delay | Hẹn gửi; cần xử lý cancel/duplicate theo nghiệp vụ |
| `Mailable::withSymfonyMessage(...)` | Tùy biến message transport-level | Chỉ khi API cấp cao không đủ; khóa vào transport implementation |
| `Mail::fake()` / `assertQueued` / `assertSent` | Kiểm thử mail orchestration | Không thay provider integration test |

Nhiều mail recipient không có nghĩa là gửi nguyên tử: provider có thể nhận một phần hoặc timeout sau khi đã nhận. Với retry, thiết kế email idempotency ở cấp nghiệp vụ (outbox/delivery record/provider key nếu hỗ trợ). Không log body/header nhạy cảm.

### Assertion gửi đúng một lần

Laravel 13 thêm assertion chuyên biệt cho fakes để orchestration test thể hiện invariant một lần thay vì tự đếm fake collection.

#### `Mail::assertQueuedOnce()`

```php
Mail::fake();

$service->sendInvoice($invoice);

Mail::assertQueuedOnce(InvoiceReady::class);
// Output: fake xác nhận orchestration queue đúng một lần; provider thật không được gọi.
```

**Bản chất.** `assertQueuedOnce()` kiểm tra fake đã ghi nhận đúng một queued mailable class trong test. Nó không kiểm tra worker, MIME, provider acceptance hoặc delivery count ngoài production.

**Khi dùng.** Dùng để khóa invariant “service chỉ enqueue một lần” khi duplicate dispatch là bug. Assert recipient/queue/delay riêng nếu chúng là contract của service.

> [!WARNING]
> Provider timeout sau khi nhận message vẫn có thể làm worker retry; assertion pass không chứng minh exactly-once delivery. Cần delivery key/provider idempotency và reconciliation nếu email quan trọng.

#### `Mail::assertSentOnce()`

```php
Mail::fake();

$service->sendInvoiceSynchronously($invoice);

Mail::assertSentOnce(InvoiceReady::class);
// Output: fake xác nhận mailable được gửi qua orchestration sync đúng một lần.
```

**Bản chất.** `assertSentOnce()` kiểm tra fake đã ghi nhận một synchronous mailable; nó không chạy transport thật và không kiểm tra provider response/MIME.

**Khi dùng.** Dùng khi service chủ ý dùng `send()` và muốn khóa số lần gọi transport trong test. Nếu flow dùng `queue()`/`later()`, dùng assertion queued tương ứng để không kiểm tra sai contract.

> [!NOTE]
> Synchronous fake pass không loại trừ provider timeout sau accept hoặc retry ở caller. Tách provider sandbox test và delivery idempotency khỏi orchestration assertion.

#### `Notification::assertSentToOnce()`

```php
Notification::fake();

$user->notify(new InvoiceReady($invoice));

Notification::assertSentToOnce($user, InvoiceReady::class);
// Output: fake xác nhận recipient nhận orchestration notification đúng một lần.
```

**Bản chất.** `assertSentToOnce()` kiểm tra số lần notification được route tới notifiable trong fake; nó không chứng minh channel/provider delivery và cần phân biệt mỗi channel nếu notification fan-out nhiều kênh.

**Khi dùng.** Dùng cho invariant không được enqueue duplicate từ application service. Kết hợp assertion channel/payload và test `shouldSend()` để tránh pass do notification bị veto.

> [!NOTE]
> Một notification có thể tạo nhiều channel attempts; “sent once” ở fake không đồng nghĩa email/SMS chỉ có một provider attempt sau retry.

#### `Notification::assertSentOnDemandOnce()`

```php
Notification::fake();

Notification::route('mail', $address)->notify(new InvoiceReady($invoice));

Notification::assertSentOnDemandOnce(InvoiceReady::class);
// Output: fake xác nhận on-demand notification được dispatch đúng một lần.
```

**Bản chất.** Assertion này kiểm tra on-demand notifiable orchestration; nó không tự chứng minh address hợp lệ, được authorize hoặc provider đã accept.

**Khi dùng.** Dùng cùng assertion route/address khi service tạo recipient ngoài model. Không dùng nó thay rate limit, privacy check hoặc delivery reconciliation.

> [!WARNING]
> Address hợp lệ về syntax vẫn có thể là recipient sai quyền. Redact address trong log/test output và kiểm tra duplicate delivery ở provider boundary.

`Mail::assertSentOnce()` có cùng mục đích cho synchronous mailable; assertion dispatch một lần không chứng minh provider giao đúng một lần trong production.

## Chọn event, notification hay mail trực tiếp

| Nhu cầu | API phù hợp | Lý do |
| --- | --- | --- |
| Phát tín hiệu nội bộ sau một thay đổi | Domain/application event | Nhiều consumer có thể phản ứng độc lập |
| Báo cho một người dùng qua nhiều kênh | Notification | Route/channel/locale thống nhất |
| Gửi một email nghiệp vụ đã định dạng | Mailable | Template và recipient email cụ thể |
| Đảm bảo thay đổi DB và outbound message được khôi phục cùng nhau | Transactional outbox | Event/job queue thông thường không atomic với DB |

## Ví dụ trọng tâm

Luồng này minh họa cách dispatch side effect sau commit và giữ delivery/retry ở lớp worker thay vì trong transaction DB.

```php
OrderPlaced::dispatch($order)->afterCommit();
// Output: side effect chỉ được dispatch sau commit; retry handler vẫn phải idempotent.
```

## So sánh API gần nghĩa

| Lựa chọn | Chọn khi | Đổi lại / rủi ro |
| --- | --- | --- |
| Domain event | Một fact cần nhiều consumer độc lập phản ứng | Không trả kết quả delivery; listener sync/queue có failure semantics riêng |
| Notification | Một recipient cần nhiều channel, locale và routing | Mỗi channel có queue/retry/provider contract khác nhau |
| Mailable | Một email nghiệp vụ cần template/header/attachment cụ thể | Phạm vi hẹp hơn Notification; provider timeout/duplicate vẫn phải xử lý |
| `sendNow()` | Caller thật sự cần thực hiện channel ngay | Kéo provider latency vào request; timeout sau provider accept có thể gửi trùng |
| `ShouldQueueAfterCommit` | Listener đọc dữ liệu vừa ghi và có thể eventual consistency | Không tạo atomic DB-broker; mất intent sau commit vẫn cần outbox |
| Transactional outbox | Không được mất outbound intent giữa DB commit và publish | Tăng schema, publisher, retry và reconciliation cần vận hành |

## Lưu ý khi sử dụng

> [!WARNING]
> Event, notification và mail không phải ba tên gọi cho cùng một delivery mechanism. Chọn boundary theo recipient, consistency, retry window và bằng chứng delivery cần lưu; không suy ra provider delivery từ dispatch/fake assertion.

## Tham khảo

- [Events](https://laravel.com/docs/13.x/events)
- [Queued listeners và event caching](https://laravel.com/docs/13.x/events#queued-event-listeners)
- [Notifications](https://laravel.com/docs/13.x/notifications)
- [Notification events](https://laravel.com/docs/13.x/notifications#notification-events)
- [Mail](https://laravel.com/docs/13.x/mail)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Laravel Framework changelog: one-time mail/notification assertions](https://laravel.com/framework/docs/changelog)
- [Workflow tin cậy trong repo](../../topics/10-reliable-workflows/README.md)

- [Tài liệu Laravel 13 — queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
