# HTTP, database và fakes

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; fake, database driver và provider behavior cần phân biệt rõ.

> [!IMPORTANT]
> Fake chứng minh application intent tại một boundary. Fake không chứng minh network, serialization, worker, database engine hoặc provider delivery thật.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [HTTP và database assertions](#http-va-database-assertions)
- [Outbound và async fakes](#outbound-va-async-fakes)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `assertCreated()` | Assert HTTP 201 cho create endpoint | Không chứng minh JSON/DB invariant |
| `assertJsonPath()` | Assert value tại JSON path | Không chứng minh schema đầy đủ hoặc persistence |
| `assertDatabaseHas()` | Assert row match trên DB test | Connection/table/transaction phải đúng |
| `Http::fake()` / `assertSent()` | Cô lập outbound HTTP và request intent | Không test DNS/TLS/provider thật |
| `Queue::fake()` / `assertPushed()` | Cô lập dispatch intent | Không test serialization/worker/retry/after-commit |
| `Event::fake()` / `assertDispatched()` | Cô lập event/listener | Listener bị fake sẽ không chạy |
| `Notification::fake()` | Assert notification intent | Không render/channel/provider delivery |
| `Mail::fake()` | Assert Mailable intent | Không test SMTP/render/delivery |

## HTTP và database assertions

#### `assertCreated()`

```php
$response = $this->actingAs($user)->postJson('/api/orders', $payload);
$response->assertCreated();
// Output: response status là HTTP 201; chưa kiểm tra body, DB hoặc queue.
```

**Bản chất.** `assertCreated()` là status assertion cho response 201. Nó diễn đạt create contract rõ hơn `assertStatus(200)`, nhưng chỉ quan sát HTTP response.

**Khi dùng.** Dùng cùng JSON shape, authorization và persistence tiêu chí kiểm chứng cho create endpoint.

> [!NOTE]
> Negative case phải kiểm tra 401/403/422 và đảm bảo không tạo row. Status 201 một mình có thể pass dù response thiếu ID hoặc DB rollback.

#### `assertJsonPath()`

```php
$response->assertJsonPath('data.status', 'pending');
$response->assertJsonPath('data.id', fn ($id) => is_int($id));
// Output: các value tại JSON path thỏa expected value/predicate.
```

**Bản chất.** `assertJsonPath()` kiểm tra value tại path trong JSON response, không phải toàn bộ schema và không kiểm tra database.

**Khi dùng.** Dùng để assert field quan trọng, status transition hoặc type/format tại API boundary.

> [!WARNING]
> Path thiếu và path có null phải được test riêng. Kết hợp `assertJsonStructure()`/schema contract nếu field bắt buộc; kết hợp DB assertion nếu cần persistence proof.

#### `assertDatabaseHas()`

```php
$this->assertDatabaseHas('orders', [
    'id' => $response->json('data.id'),
    'status' => 'pending',
]);
// Output: database connection/table có ít nhất một row khớp điều kiện tại thời điểm assertion.
```

**Bản chất.** Assertion query database test để tìm row match. Nó không chứng minh provider ngoài DB, replica visibility, unique invariant toàn bảng hoặc transaction đã commit theo production topology.

**Khi dùng.** Dùng cho persistence invariant sau feature action, cùng `assertDatabaseMissing`/count khi cần.

> [!IMPORTANT]
> Chọn đúng connection, table và transaction scope. Nếu code dùng after-commit hoặc read replica, test phải mô phỏng boundary đó thay vì coi test DB mặc định là production proof.

## Outbound và async fakes

#### `Http::fake()` và `Http::assertSent()`

```php
Http::fake([
    'api.payment.test/*' => Http::response(['id' => 'ch_123'], 201),
]);

$response = Http::post('https://api.payment.test/charges', ['amount' => 1200]);
Http::assertSent(fn (Request $request) =>
    $request->url() === 'https://api.payment.test/charges'
    && $request['amount'] === 1200
);
// Output: không có network thật; fake response và outbound request intent được assert.
```

**Bản chất.** `Http::fake()` intercept outbound HTTP; `assertSent()` kiểm tra request app định gửi. Không API nào trong fake kiểm tra DNS, TLS, proxy, timeout hoặc provider response thật.

**Khi dùng.** Dùng để test URL/method/header/body, response mapping và retry sequence định trước.

> [!WARNING]
> Fake có thể khớp URL pattern quá rộng hoặc bỏ sót request ngoài pattern. Thêm test timeout/5xx và provider sandbox khi client contract phụ thuộc network thật.

#### `Queue::fake()` và `Queue::assertPushed()`

```php
Queue::fake();
$order = Order::factory()->create();
$order->fulfill();

Queue::assertPushed(FulfillOrder::class, fn (FulfillOrder $job) =>
    $job->orderId === $order->id
);
// Output: dispatch intent và payload job được ghi nhận; job chưa chạy.
```

**Bản chất.** Queue fake chặn push và lưu job để assertion. Nó không serialize/unserialize, chạy worker, retry, visibility timeout hoặc after-commit behavior.

**Khi dùng.** Dùng để kiểm tra service/command dispatch đúng job, queue và connection.

> [!IMPORTANT]
> Test handler riêng và integration test queue khi cần proof serialization/worker. `assertPushed()` không chứng minh job đã xử lý hoặc side effect thành công.

#### `Event::fake()` và `Event::assertDispatched()`

```php
Event::fake([OrderPlaced::class]);
$order = $service->place($payload);

Event::assertDispatched(OrderPlaced::class, fn (OrderPlaced $event) =>
    $event->order->is($order)
);
// Output: event intent/payload được assert; listener của OrderPlaced bị fake và không chạy.
```

**Bản chất.** Partial fake chỉ intercept event được chỉ định; event khác vẫn hoạt động. Listener của event bị fake không tạo side effect.

**Khi dùng.** Dùng để test event payload, count, order hoặc dispatch boundary trong service.

> [!WARNING]
> Fake event có thể che listener, after-commit và projection side effect. Test listener/consumer riêng; dùng integration test nếu listener là phần acceptance criteria.

#### `Notification::fake()`

```php
Notification::fake();
$user->notify(new InvoiceReadyNotification($invoice));

Notification::assertSentTo($user, InvoiceReadyNotification::class);
// Output: notification intent và recipient được assert; channel/provider không chạy.
```

**Bản chất.** Notification fake intercept manager, không render mail, insert database notification hay broadcast thật.

**Khi dùng.** Dùng để assert recipient, notification class, channel routing và count.

> [!NOTE]
> Test `toMail()`/`toDatabase()`/`toBroadcast()` riêng nếu payload schema là contract. Fake không chứng minh provider acceptance hoặc user delivery.

#### `Mail::fake()`

```php
Mail::fake();
Mail::to($user)->send(new InvoiceMail($invoice));

Mail::assertSent(InvoiceMail::class, fn (InvoiceMail $mail) =>
    $mail->hasTo($user->email)
);
// Output: Mailable intent/recipient được assert; transport thật không được gọi.
```

**Bản chất.** Mail fake chặn transport và giữ Mailable cho assertion. Nó không kiểm tra rendered MIME cuối, SMTP/API provider, headers thực tế hoặc inbox delivery.

**Khi dùng.** Dùng để assert recipient, subject, attachment và send/queue intent.

> [!WARNING]
> Queue fake và mail fake có thể cùng xuất hiện nhưng đo boundary khác nhau. Tách test dispatch, render và provider sandbox; không gọi fake pass là delivery success.

## Flow tham khảo

```php
Queue::fake();
Http::fake(['api.payment.test/*' => Http::response(['ok' => true], 200)]);

$response = $this->postJson('/orders', $payload);
$response->assertCreated()->assertJsonPath('data.status', 'pending');
$this->assertDatabaseHas('orders', ['id' => $response->json('data.id')]);
Queue::assertPushed(SendOrderConfirmation::class);
// Output: HTTP, database và queue intent cùng được kiểm tra; provider/worker delivery chưa được chứng minh.
```

Feature test tốt chọn tiêu chí kiểm chứng theo side effect: HTTP shape, DB state, dispatch intent và external provider là các lớp khác nhau. Không cố chứng minh toàn bộ hệ thống bằng một fake.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Create endpoint trả 201 | `assertCreated()` | Status không thay body/DB assertion |
| Kiểm tra field response | `assertJsonPath()` | Không thay schema/persistence test |
| Row phải tồn tại | `assertDatabaseHas()` | Không chứng minh external side effect |
| Cô lập outbound HTTP | `Http::fake()` + `assertSent()` | Không test DNS/TLS/provider thật |
| Cô lập dispatch | `Queue::fake()` | Job chưa serialize/chạy/retry |
| Cô lập event listener | `Event::fake()` | Listener bị fake sẽ không chạy |
| Kiểm tra notification intent | `Notification::fake()` | Không test channel/provider delivery |
| Kiểm tra Mailable intent | `Mail::fake()` | Không test rendered MIME/inbox |

## Giới hạn bằng chứng

- **Static evidence:** assertions, fake boundary, output tiêu chí kiểm chứng và comparison được đối chiếu với rule và Laravel testing docs.
- **Chưa có runtime evidence:** chưa chạy app, real HTTP provider, queue broker/worker, mail renderer, SMTP, broadcast hoặc replica topology.
- **Khi tích hợp:** test transaction/after-commit, serialization, timeout/retry, provider sandbox, rendered message và database engine thật.

## Tham khảo

- [HTTP Tests Laravel 13](https://laravel.com/docs/13.x/http-tests)
- [Database Testing Laravel 13](https://laravel.com/docs/13.x/database-testing)
- [HTTP Client Testing Laravel 13](https://laravel.com/docs/13.x/http-client#testing)
- [Queues Laravel 13](https://laravel.com/docs/13.x/queues)
- [Mail và Notifications](https://laravel.com/docs/13.x/mail)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
