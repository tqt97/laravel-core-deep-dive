# Mail và Notifications

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; provider, queue backend và delivery status cần kiểm chứng runtime.

> [!IMPORTANT]
> Notification intent, queue completion, provider acceptance và người dùng thực sự nhìn thấy message là các trạng thái khác nhau.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn abstraction](#chon-abstraction)
- [Routing và payload theo channel](#routing-va-payload-theo-channel)
- [Test intent và queue delivery](#test-intent-va-queue-delivery)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `via()` | Chọn channel cho từng notifiable | Routing policy, không phải authorization/delivery receipt |
| `toMail()` | Tạo payload MailMessage/Mailable adapter | Template/provider failure xảy ra sau method |
| `toDatabase()` | Tạo database notification data | Schema, size và serializability là contract |
| `toBroadcast()` | Tạo broadcast payload | Channel auth và client schema riêng |
| `Notification::fake()` | Ghi nhận notification intent trong test | Không render/provider deliver/queue verify |
| `ShouldQueue` | Dispatch notification qua queue | Pending/retry/failed state và duplicate risk |
| `Mail::to()->send()` | Gửi Mailable đồng bộ | Request chịu provider latency/failure |
| `Mail::to()->queue()` | Queue một Mailable | Worker/provider acceptance chưa phải delivery |
| `Notification::route()` | Gửi tới on-demand route | Không có model policy/locale mặc định |

## Chọn abstraction

#### `Notification::notify()`

```php
$user->notify(new InvoiceReadyNotification($invoice));
// Output: notification intent được route qua via() của notification.
```

**Bản chất.** Notification là event-to-channel abstraction: cùng một event có thể phát mail, database, broadcast hoặc custom channel. `notify()` chưa phải provider delivery receipt.

**Khi dùng.** Dùng khi recipient và channel policy cần được mô hình hóa theo notifiable. Dùng Mailable khi message chỉ là email-specific.

> [!NOTE]
> Khi notification được queue hoặc phát lại, cần delivery record/idempotency policy nếu duplicate không chấp nhận được.

#### `Mail::to()->send()`

```php
Mail::to($user)->send(new InvoiceMail($invoice));
// Output: application gọi provider synchronously; request chỉ hoàn tất sau khi mailer trả kết quả/throw.
```

**Bản chất.** `send()` render và gửi Mailable trong call stack hiện tại. Provider timeout hoặc exception đi trực tiếp về request/command.

**Khi dùng.** Dùng cho tác vụ nhỏ, admin command hoặc khi caller thực sự cần biết provider call đã trả về trước khi tiếp tục.

> [!WARNING]
> Không dùng sync send trong latency-sensitive request nếu provider chậm. Provider response cũng không chứng minh người nhận đã mở email.

## Routing và payload theo channel

#### `via()`

```php
public function via(object $notifiable): array
{
    return $notifiable->prefers_sms
        ? ['database', SmsChannel::class]
        : ['mail', 'database'];
}
// Output: Laravel gọi payload method tương ứng cho từng channel được chọn.
```

**Bản chất.** `via()` trả danh sách channel cho một notifiable. Đây là routing policy của notification; method có thể được gọi trong lúc serialize/queue.

**Khi dùng.** Chọn channel theo recipient preference hoặc notification type, sau khi policy dữ liệu đã rõ.

> [!WARNING]
> Giữ `via()` thuần, nhanh và không gọi provider. `via()` không authorize recipient và không phải delivery receipt; channel authorization phải nằm ở channel layer.

#### `toMail()`

```php
public function toMail(object $notifiable): MailMessage
{
    return (new MailMessage)
        ->subject('Invoice ready')
        ->line('Invoice #'.$this->invoice->number);
}
// Output: MailMessage được đưa vào mail channel; provider render/delivery xảy ra sau đó.
```

**Bản chất.** `toMail()` tạo representation cho mail channel. Nó không gửi mail và không biết SMTP/provider acceptance.

**Khi dùng.** Dùng cho email notification có action/subject/template contract rõ. Giữ payload serializable và tránh lazy-loaded relation không ổn định khi queue.

> [!NOTE]
> Test subject/body/action bằng rendered message riêng; `toMail()` chạy thành công chưa chứng minh queue hoặc provider delivery.

#### `toDatabase()`

```php
public function toDatabase(object $notifiable): array
{
    return [
        'invoice_id' => $this->invoice->id,
        'version' => 1,
    ];
}
// Output: dữ liệu serializable được ghi vào database notifications theo schema ứng dụng.
```

**Bản chất.** `toDatabase()` tạo data cho database notification, không phải arbitrary model snapshot. Schema và version của payload là contract client/UI.

**Khi dùng.** Dùng cho inbox/in-app notification cần query, đọc/unread và retention policy.

> [!IMPORTANT]
> Payload phải nhỏ, serializable và không chứa secret/PII dư thừa. Migration/schema, index, pruning và duplicate policy phải được thiết kế ngoài method.

#### `toBroadcast()`

```php
public function toBroadcast(object $notifiable): BroadcastMessage
{
    return new BroadcastMessage([
        'invoice_id' => $this->invoice->id,
        'version' => 1,
    ]);
}
// Output: broadcast payload được gửi tới channel; client nhận theo schema đã công bố.
```

**Bản chất.** `toBroadcast()` tạo payload cho broadcast channel. Việc client nhận được còn phụ thuộc channel authorization, broadcaster, connection và consumer compatibility.

**Khi dùng.** Dùng cho realtime UI cần event nhỏ, versioned và có client fallback.

> [!WARNING]
> Không đưa toàn model hoặc secret vào broadcast. Test channel auth, reconnect/replay và client xử lý version mismatch riêng với serializer test.

#### `Mail::to()->queue()`

```php
$mail = Mail::to($user)->queue(new InvoiceMail($invoice));
// Output: Mailable được dispatch vào queue; worker mới render/gọi provider.
```

**Bản chất.** `queue()` tách provider work khỏi request nhưng tạo trạng thái pending/retry/failed. Return/dispatch thành công không phải provider message ID.

**Khi dùng.** Dùng khi mailer chậm hoặc cần retry/backoff có quan sát.

> [!IMPORTANT]
> Queue retry có thể gửi trùng nếu provider timeout sau khi đã nhận message. Dùng idempotency key/delivery record hoặc reconciliation provider khi email nghiệp vụ quan trọng.

#### `ShouldQueue`

```php
final class InvoiceReadyNotification extends Notification implements ShouldQueue
{
    public int $tries = 3;
    public array $backoff = [10, 60, 300];
}
// Output: notification được dispatch nền; worker áp dụng retry/backoff theo job policy.
```

**Bản chất.** `ShouldQueue` đổi notification thành queued job. Payload phải serialize tại dispatch; delivery xảy ra sau request và có thể thất bại/retry.

**Khi dùng.** Dùng cho provider chậm, fan-out channel hoặc notification không cần blocking request.

> [!WARNING]
> Không giữ resource/closure/lazy relation không serialize được trong notification. Job success chỉ chứng minh code hoàn tất, không chứng minh người dùng nhận hoặc đọc message.

#### `Notification::fake()`

```php
Notification::fake();
$user->notify(new InvoiceReadyNotification($invoice));
Notification::assertSentTo($user, InvoiceReadyNotification::class);
// Output: assertion pass nghĩa là notification intent được phát tới recipient trong test.
```

**Bản chất.** Fake thay channel manager và ghi nhận lời gọi; nó chặn network/provider delivery và không render đầy đủ message như production.

**Khi dùng.** Dùng feature test để kiểm tra recipient, class, channel routing và notification count.

> [!WARNING]
> Fake không chứng minh template render, queue serialization, provider response, retry hoặc delivery. Những boundary đó cần test riêng bằng rendered message, queue fake/integration và provider contract.

#### `Notification::route()`

```php
Notification::route('mail', $user->email)
    ->notify(new InvoiceReadyNotification($invoice));
// Output: notification được gửi tới on-demand mail route; không resolve User model làm notifiable.
```

**Bản chất.** `route()` tạo on-demand notifiable với route address trực tiếp. Nó không tự cung cấp policy, locale, tenant context hoặc preference từ User model.

**Khi dùng.** Dùng cho recipient không có model hoặc system address đã được validate/allowlist.

> [!NOTE]
> Validate address và chống data exfiltration trước khi route. Nếu cần user policy/locale/audit, notify model thay vì route raw.

## Test intent và queue delivery

```php
Notification::fake();
Mail::fake();

$user->notify(new InvoiceReadyNotification($invoice));

Notification::assertSentTo($user, InvoiceReadyNotification::class);
// Output: test chứng minh intent/routing; chưa chứng minh rendered mail hoặc provider acceptance.
```

`Notification::fake()` và `Mail::fake()` là test boundary. Đừng gọi `assertSent` rồi kết luận email đã tới inbox; hãy tách serializer test, queue dispatch test, provider acceptance test và reconciliation/monitoring.

## Flow tham khảo

```php
$user->notify((new InvoiceReadyNotification($invoice))->locale('vi'));

Notification::route('mail', $user->email)
    ->notify(new InvoiceReadyNotification($invoice));
// Output: model notifiable giữ policy/locale của user; on-demand route chỉ có địa chỉ mail đã cung cấp.
```

Nếu invoice event có thể phát lại, notification cần idempotency key hoặc delivery record. `Mail::to()->queue()` phù hợp khi message đã là email cụ thể; Notification phù hợp khi cùng event có nhiều channel.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Một event cần mail/database/broadcast | Notification + `via()` | Mailable chỉ mô tả email |
| Email-specific message | Mailable + `Mail::to()` | Không cần channel routing khác |
| Cần biết provider call ngay | `send()` | `queue()` chỉ xác nhận dispatch |
| Tách latency khỏi request | `queue()`/`ShouldQueue` | Tạo pending/retry/duplicate state |
| Test recipient/channel intent | `Notification::fake()` | Không test provider delivery |
| Recipient không có model | `Notification::route()` | Mất policy/locale từ User |
| Payload channel-specific | `toMail`/`toDatabase`/`toBroadcast` | Không dùng một payload lớn cho mọi channel |

## Giới hạn bằng chứng

- **Static evidence:** card, sample, channel boundary, queue semantics và comparison được đối chiếu với rule và Laravel mail/notification docs.
- **Chưa có runtime evidence:** chưa chạy mailer/provider, queue broker, rendered template, broadcast client hoặc inbox delivery.
- **Khi tích hợp:** test serialization, locale, channel authorization, retry duplicate, provider message ID/webhook và reconciliation trước production.

## Tham khảo

- [Mail Laravel 13](https://laravel.com/docs/13.x/mail)
- [Notifications Laravel 13](https://laravel.com/docs/13.x/notifications)
- [Queues Laravel 13](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
