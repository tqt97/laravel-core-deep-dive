# Events, Notifications và Mail

> Tham chiếu Laravel 13.x, đối chiếu docs chính thức ngày 29-11-2026. Ví dụ minh họa chưa chạy trên runtime của repo; queue transport, mail transport và notification channel cần cấu hình riêng.

## 1. Event dispatch và listener

```php
OrderPaid::dispatch($order);

// Hoặc facade:
Event::dispatch(new OrderPaid($order));
```

Event biểu đạt điều đã xảy ra; listener thực hiện phản ứng. Tách side effect ra listener giúp caller không cần biết cache, email hay search indexing. Đừng dùng event như lời gọi hàm ẩn nếu caller cần kết quả đồng bộ hoặc exception trực tiếp.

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

Listener implement `ShouldQueue` có thể khai báo `tries`, `backoff`, `retryUntil`, `maxExceptions`, `timeout` như job; chọn cửa sổ theo loại lỗi. Ví dụ `tries` cao nhưng `maxExceptions` thấp cho phép chờ/release vì quota mà vẫn dừng sớm khi dependency liên tục ném exception. Mọi listener retry phải idempotent vì worker có thể chết sau side effect trước khi ACK.

Với listener closure ít cần tái sử dụng, `queueable()` cho phép chọn connection/queue/delay và bắt failure sau khi retries cạn:

```php
use Illuminate\Support\Facades\Event;
use Throwable;
use function Illuminate\Events\queueable;

Event::listen(queueable(function (OrderPaid $event): void {
    // Consumer nhẹ; hành vi phải idempotent.
})->onConnection('redis')->onQueue('domain-events')->catch(
    function (OrderPaid $event, Throwable $exception): void {
        // Alert/recovery metadata; không coi catch là retry thay thế.
    }
));
```

Event discovery có thể cache bằng `php artisan event:cache` (hoặc deployment `optimize`) và xóa bằng `event:clear`; chạy sau khi code listener mới đã được deploy. `event:list` hữu ích kiểm tra listener manifest khi event không được xử lý. Closure đăng ký thủ công vẫn thuộc bootstrap code, không biến thành discovered class listener.

Với event liên quan ghi DB:

```php
// Event class implements ShouldDispatchAfterCommit.
DB::transaction(function () use ($order) {
    $order->markPaid();
    OrderPaid::dispatch($order); // event có ShouldDispatchAfterCommit
});
```

Dispatch sau commit tránh consumer đọc trạng thái chưa commit, nhưng vẫn có cửa sổ mất event nếu process chết sau commit. Khi cần đảm bảo publication, ghi outbox row cùng transaction rồi publish/retry riêng.

## 2. Model observers và event suppression

Observers gom `created`, `updated`, `deleted`, `restored` và các lifecycle callbacks theo model. Dùng chúng cho phản ứng gắn với persistence; tránh nhét orchestration nghiệp vụ lớn vào observer vì nó khiến side effects khó lần theo.

Bulk query như `Model::where(...)->update(...)` không hydrate và phát model event theo từng row. `saveQuietly()`/`withoutEvents()` bỏ các listener tương ứng; chúng không phải tối ưu vô hại nếu observer đang giữ invariant hay side effect bắt buộc.

Khi use case tạo nhiều model liên quan và listener cần thấy toàn bộ tập sau khi tạo, Laravel 13 có `Event::defer()`:

```php
Event::defer(function () use ($payload): void {
    $user = User::create($payload['user']);
    $user->posts()->createMany($payload['posts']);
});
```

Events trong closure được dispatch sau khi closure kết thúc; nếu closure ném exception thì deferred events không được dispatch. Đây không phải DB transaction: nếu một insert lỗi mà không có transaction, các write trước đó vẫn có thể commit. Dùng `DB::transaction()` cho atomic writes; `Event::defer()` chỉ điều khiển thời điểm listener chạy sau khi đủ related rows được tạo.

## 3. Notifications: channel, queue và locale

```php
// OrderShipped implements ShouldQueue và dùng Queueable.
$user->notify((new OrderShipped($order))
    ->onQueue('notifications')
    ->afterCommit()
    ->locale('vi'));
```

Notification hỗ trợ nhiều channel qua `via($notifiable)`, như mail, database, broadcast, SMS hoặc channel package. `toMail`, `toDatabase`/`toArray` và `toBroadcast` định dạng payload theo channel. Không giả định mọi channel đều có cùng delivery guarantee hoặc transaction semantics.

- `Notification::send($users, $notification)` gửi tới tập notifiable; queue phụ thuộc notification có implement `ShouldQueue` hay không.
- `Notification::sendNow(...)` gửi đồng bộ ngay cả khi notification implement `ShouldQueue`; dùng khi caller chủ đích chờ delivery và nhận lỗi tại call site.
- `Notification::route('mail', $address)->notify(...)` gửi tới recipient on-demand không cần model.
- `delay([...])` có thể đặt thời điểm theo channel; kiểm tra driver/channel thực tế.
- `viaConnections()` / `viaQueues()` chọn connection và queue riêng theo channel; ví dụ database notification có thể ghi đồng bộ còn mail đi Redis. Tách queue theo latency/SLO để email chậm không giữ notification trong-app.
- `locale('vi')` chọn locale cho notification; `HasLocalePreference` cho phép recipient quyết định locale.
- `shouldSend($notifiable, $channel)` có thể ngăn gửi ở thời điểm xử lý; điều kiện nên ổn định và được kiểm thử.
- `#[DeleteWhenMissingModels]` trên queued notification (Laravel 13) bỏ notification job nếu model liên quan đã mất; dùng khi recipient/resource bị xóa thì không còn cần gửi, không dùng để che lỗi dữ liệu bắt buộc.
- `Notification::fake()` cùng `assertSentTo`, `assertNotSentTo`, `assertCount` kiểm tra orchestration; không xác nhận provider bên ngoài đã nhận.

`shouldSend()` chạy lúc worker xử lý, nên có thể dùng trạng thái mới nhất để hủy gửi (ví dụ invoice đã bị void sau lúc enqueue). Tuy nhiên đây không phải idempotency: hai delivery cùng channel vẫn có thể chạy; ghi delivery key/unique constraint hoặc idempotency provider nếu gửi trùng gây hậu quả.

`NotificationSending` cho phép listener trả `false` để veto một lần gửi theo notifiable/channel; `NotificationSent` và `afterSending()` nhận response của channel để telemetry. Những hook này chỉ báo flow/channel adapter đã hoàn tất theo semantics của nó, không chứng minh người nhận đã đọc email/SMS hoặc provider đã giao tận thiết bị. Không phát lại notification từ `afterSending()` đồng bộ nếu lỗi telemetry có thể làm retry side effect gửi lần nữa.

```php
public function viaConnections(): array
{
    return ['mail' => 'redis', 'database' => 'sync'];
}

public function viaQueues(): array
{
    return ['mail' => 'mail-low', 'database' => 'default'];
}

public function shouldSend(object $notifiable, string $channel): bool
{
    return $channel !== 'mail' || $this->invoice->isStillPayable();
}
```

Khi queue notification, serialize model có thể chỉ lưu định danh rồi truy vấn lại khi worker chạy. Dữ liệu recipient/template có thể thay đổi giữa dispatch và handle. Nếu cần snapshot, chuyển primitive immutable fields rõ ràng; không nhét secret/PII dư thừa vào job payload.

## 4. Mailables và transport

```php
Mail::to($user->email)
    ->cc($manager->email)
    ->queue(new InvoiceReady($invoice));

Mail::to($user->email)->later(now()->addMinutes(5), new Reminder($invoice));
```

| API | Kết quả/hành vi | Chọn khi |
| --- | --- | --- |
| `Mail::to(...)->send($mailable)` | Gửi đồng bộ | Tác vụ nhỏ, chấp nhận thời gian provider trong request |
| `queue($mailable)` | Dispatch mail job | Gửi bất đồng bộ, cần queue worker |
| `later($when, $mailable)` | Dispatch có delay | Hẹn gửi; cần xử lý cancel/duplicate theo nghiệp vụ |
| `Mailable::withSymfonyMessage(...)` | Tùy biến message transport-level | Chỉ khi API cấp cao không đủ; khóa vào transport implementation |
| `Mail::fake()` / `assertQueued` / `assertSent` | Kiểm thử mail orchestration | Không thay provider integration test |

Nhiều mail recipient không có nghĩa là gửi nguyên tử: provider có thể nhận một phần hoặc timeout sau khi đã nhận. Với retry, thiết kế email idempotency ở cấp nghiệp vụ (outbox/delivery record/provider key nếu hỗ trợ). Không log body/header nhạy cảm.

### Assertion gửi đúng một lần

Laravel 13 thêm assertion chuyên biệt cho fakes: `Mail::assertSentOnce()`, `Mail::assertQueuedOnce()`, `Notification::assertSentToOnce()` và `Notification::assertSentOnDemandOnce()`. Chúng giúp orchestration test thể hiện rõ invariant một lần thay vì tự đếm fake collection:

```php
Mail::fake();

$service->sendInvoice($invoice);

Mail::assertQueuedOnce(InvoiceReady::class);
```

Assertion dispatch một lần không chứng minh provider giao đúng một lần trong production. Timeout sau khi provider nhận message vẫn có thể gây retry; delivery guarantee cần idempotency/provider key và reconciliation riêng.

## 5. Chọn event, notification hay mail trực tiếp

| Nhu cầu | API phù hợp | Lý do |
| --- | --- | --- |
| Phát tín hiệu nội bộ sau một thay đổi | Domain/application event | Nhiều consumer có thể phản ứng độc lập |
| Báo cho một người dùng qua nhiều kênh | Notification | Route/channel/locale thống nhất |
| Gửi một email nghiệp vụ đã định dạng | Mailable | Template và recipient email cụ thể |
| Đảm bảo thay đổi DB và outbound message được khôi phục cùng nhau | Transactional outbox | Event/job queue thông thường không atomic với DB |

## Nguồn chính thức

- [Events](https://laravel.com/docs/13.x/events)
- [Queued listeners và event caching](https://laravel.com/docs/13.x/events#queued-event-listeners)
- [Notifications](https://laravel.com/docs/13.x/notifications)
- [Notification events](https://laravel.com/docs/13.x/notifications#notification-events)
- [Mail](https://laravel.com/docs/13.x/mail)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Laravel Framework changelog: one-time mail/notification assertions](https://laravel.com/framework/docs/changelog)
- [Workflow tin cậy trong repo](../../topics/10-reliable-workflows/README.md)
