# Lab: transactional outbox relay và consumer idempotent

> Laravel 13.44.1 · PHP 8.3+ · MySQL 8/InnoDB hoặc PostgreSQL được hỗ trợ. Lab hướng dẫn dựng trong app Laravel hiện có; chưa chạy migration, queue hay thử crash trong checkout này.

## Vì sao `afterCommit()` chưa đủ

`afterCommit()` ngăn worker nhìn thấy dữ liệu chưa commit. Nhưng process vẫn có thể chết sau DB commit và trước khi gửi job; intent sẽ mất. Outbox ghi state nghiệp vụ và event vào cùng transaction. Relay đọc event đã commit rồi publish; crash ở ranh giới publish/đánh dấu sẽ có thể gửi lặp, nên consumer phải idempotent.

```mermaid
sequenceDiagram
    participant API
    participant DB as Database
    participant Relay
    participant Queue as Queue / broker
    participant Consumer
    API->>DB: BEGIN: business rows + outbox row
    API->>DB: COMMIT
    Relay->>DB: claim batch + lease, COMMIT
    Relay->>Queue: publish event_id
    Relay->>DB: mark published nếu còn giữ claim
    Queue->>Consumer: giao ít nhất một lần
    Consumer->>DB: inbox receipt + local effect trong cùng transaction
```

## 1. Tạo bảng outbox và inbox

```shell
php artisan make:migration create_outbox_messages_table
php artisan make:migration create_inbox_receipts_table
```

Trong migration outbox:

```php
Schema::create('outbox_messages', function (Blueprint $table): void {
    $table->id();
    $table->uuid('event_id')->unique();
    $table->string('event_type', 120);
    $table->string('aggregate_type', 100);
    $table->string('aggregate_id', 100);
    $table->unsignedBigInteger('aggregate_version')->nullable();
    $table->json('payload');
    $table->timestamp('occurred_at');
    $table->timestamp('available_at')->index();
    $table->timestamp('claimed_until')->nullable();
    $table->uuid('claim_token')->nullable();
    $table->unsignedInteger('attempts')->default(0);
    $table->timestamp('published_at')->nullable();
    $table->text('last_error')->nullable();
    $table->timestamps();

    $table->index(['published_at', 'available_at', 'id']);
    $table->index(['claim_token', 'claimed_until']);
});
```

`event_id` là identity ổn định đi qua mọi lần publish/retry. `claim_token` là ownership token ngẫu nhiên để compare-and-set, không phải fencing sequence tăng đơn điệu. `aggregate_version` giúp phát hiện/reorder event; muốn đảm bảo thứ tự phải partition/serialize theo aggregate, chỉ `orderBy(id)` không đảm bảo consumer xử lý đúng thứ tự.

Bảng inbox cho consumer có side effect nằm cùng database:

```php
Schema::create('inbox_receipts', function (Blueprint $table): void {
    $table->id();
    $table->uuid('event_id');
    $table->string('consumer', 120);
    $table->timestamp('processed_at');
    $table->unique(['consumer', 'event_id']);
});
```

Chạy migration và xem query plan với dữ liệu gần thực tế. Index cần chỉnh theo driver, tỷ lệ hàng đã publish, độ trễ và điều kiện lease; PostgreSQL có thể phù hợp với partial index. Không lưu secrets/card data trong payload. Định nghĩa retention/partition và quyền truy cập bảng outbox trước khi đưa dữ liệu nhạy cảm vào đó.

## 2. Ghi intent cùng transaction nghiệp vụ

Mọi bảng business và outbox phải dùng **cùng database connection**. Dùng UUID được tạo trước transaction để retry toàn bộ operation vẫn giữ được event identity; với HTTP retry, gắn event với idempotency key của command để tránh tạo hai đơn hàng hợp lệ riêng biệt.

```php
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$eventId = (string) Str::uuid();

$orderId = DB::transaction(function () use ($eventId, $command): int {
    // Validate lại invariant/giá ở server; lock/constraint theo domain.
    $orderId = DB::table('orders')->insertGetId([
        'customer_id' => $command->customerId,
        'status' => 'pending',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('outbox_messages')->insert([
        'event_id' => $eventId,
        'event_type' => 'order.placed.v1',
        'aggregate_type' => 'order',
        'aggregate_id' => (string) $orderId,
        'aggregate_version' => 1,
        'payload' => json_encode([
            'order_id' => $orderId,
            'customer_id' => $command->customerId,
        ], JSON_THROW_ON_ERROR),
        'occurred_at' => now(),
        'available_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $orderId;
}, attempts: 3);
```

Đoạn này lược bỏ authorization, request validation, pricing, inventory và idempotency của command. Nếu transaction closure được retry, không gọi email/provider/broker trong closure; chỉ ghi DB. Nếu `orders` dùng UUID hoặc key không phải bigint, sửa kiểu trả về của ID cho khớp.

## 3. Claim một batch ngắn bằng row lock và lease

Tạo `OutboxPublisher`. Claim trong transaction ngắn, publish **sau khi transaction đóng**. Ví dụ dưới đây ưu tiên tính dễ hiểu; nhiều publisher có thể chờ row lock trong lúc claim. `lockForUpdate()` cần transaction và semantics lock của engine thật.

```php
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

private function claim(int $limit = 100): array
{
    $token = (string) Str::uuid();

    $rows = DB::transaction(function () use ($limit, $token): Collection {
        $now = now();

        $rows = DB::table('outbox_messages')
            ->whereNull('published_at')
            ->where('available_at', '<=', $now)
            ->where(fn ($query) => $query
                ->whereNull('claimed_until')
                ->orWhere('claimed_until', '<=', $now))
            ->orderBy('id')
            ->limit($limit)
            ->lockForUpdate()
            ->get();

        if ($rows->isNotEmpty()) {
            DB::table('outbox_messages')
                ->whereIn('id', $rows->pluck('id'))
                ->update([
                    'claim_token' => $token,
                    'claimed_until' => $now->copy()->addSeconds(60),
                    'attempts' => DB::raw('attempts + 1'),
                    'updated_at' => $now,
                ]);
        }

        return $rows->all();
    });

    return [$token, $rows];
}
```

Giới hạn batch, timeout publish và lease phải phối hợp: lease ngắn hơn thời gian xử lý dễ cho publisher khác claim lại khi publisher đầu vẫn chạy. Dùng đồng hồ đồng bộ; nếu publisher xử lý lâu, gia hạn lease bằng điều kiện `id + claim_token`, hoặc claim batch nhỏ hơn. Tốc độ poll nên có backoff khi rỗng.

Với throughput cao, có thể dùng `skip locked` trên engine hỗ trợ để publisher khác lấy row chưa bị khóa thay vì chờ. Đây là lựa chọn DB/version-specific: kiểm tra SQL do grammar Laravel phát ra và migration/query plan trên đúng MySQL/PostgreSQL của ứng dụng; không giả định SQLite mô phỏng được. Không giữ transaction mở trong lúc publish tới network.

## 4. Publish và cập nhật có điều kiện sở hữu

`OutboxTransport` là adapter của ứng dụng; có thể đẩy vào Laravel Queue hoặc broker khác. Chỉ coi publish thành công khi transport xác nhận đã nhận message theo hợp đồng của nó. Trạng thái phải update theo `claim_token`; worker cũ không được ghi đè claim mới.

Adapter nhỏ cho Laravel Queue có thể dispatch một job mang envelope tối thiểu:

```php
interface OutboxTransport
{
    public function publish(array $envelope): void;
}

final class LaravelQueueOutboxTransport implements OutboxTransport
{
    public function publish(array $envelope): void
    {
        DeliverOutboxEvent::dispatch($envelope)->onQueue('outbox-events');
    }
}

final class DeliverOutboxEvent implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function __construct(public readonly array $event) {}

    public function handle(OrderProjectionHandler $handler): void
    {
        $handler->handle($this->event);
    }
}
```

Đây là các đoạn từ nhiều file; thêm namespace/import cho Queue contracts, traits và handler. Job được enqueue sau khi claim transaction đã commit nên `afterCommit()` không giải quyết crash window DB→queue. Nếu dùng database queue, xác nhận connection/job table và outbox dùng cùng hay khác DB; dù cùng DB, publish và mark vẫn là hai thao tác ngoài một transaction chung trong lab này. Bảo vệ payload queue khỏi PII/secrets như bảng outbox.

```php
[$token, $rows] = $this->claim();

foreach ($rows as $row) {
    try {
        $this->transport->publish([
            'event_id' => $row->event_id,
            'event_type' => $row->event_type,
            'aggregate_type' => $row->aggregate_type,
            'aggregate_id' => $row->aggregate_id,
            'aggregate_version' => $row->aggregate_version,
            'payload' => json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR),
        ]);

        $marked = DB::table('outbox_messages')
            ->where('id', $row->id)
            ->where('claim_token', $token)
            ->whereNull('published_at')
            ->update([
                'published_at' => now(),
                'claimed_until' => null,
                'claim_token' => null,
                'last_error' => null,
                'updated_at' => now(),
            ]);

        if ($marked !== 1) {
            // Claim đã hết hạn/bị thay; publish có thể đã thành công, consumer phải dedupe.
            report(new RuntimeException('Outbox claim was replaced after publish.'));
            continue;
        }
    } catch (Throwable $exception) {
        $delay = min(300, 2 ** min((int) $row->attempts, 8));

        DB::table('outbox_messages')
            ->where('id', $row->id)
            ->where('claim_token', $token)
            ->whereNull('published_at')
            ->update([
                'available_at' => now()->addSeconds($delay),
                'claimed_until' => null,
                'claim_token' => null,
                'last_error' => $exception::class,
                'updated_at' => now(),
            ]);

        report($exception);
    }
}
```

Import `Throwable`/`RuntimeException`; chuyển đoạn thành method trong publisher và chỉ lưu error đã redact, không lưu payload/credential. Thêm jitter vào backoff khi triển khai nhiều publisher để tránh retry đồng loạt. Sau ngưỡng attempts, đưa row sang trạng thái cần can thiệp/alert; đừng xóa âm thầm. Quyết định rõ retry vô hạn, dead-letter hay operator replay và audit replay.

Khoảng crash **sau broker nhận nhưng trước `published_at`** không thể loại bỏ bằng transaction DB đơn thuần. Row sẽ publish lại sau lease; đó là at-least-once, không phải exactly-once. `event_id` ổn định là khóa dedupe ở consumer.

## 5. Idempotency phía consumer

Nếu effect chỉ nằm trong cùng database, insert inbox receipt và effect nghiệp vụ trong một transaction. Unique constraint phân xử hai delivery đồng thời. `insertOrIgnore` có thể nuốt một số lỗi khác duplicate tùy engine; validate envelope/schema trước, theo dõi lỗi SQL và dùng cú pháp conflict-specific nếu cần phân biệt chính xác.

```php
DB::transaction(function () use ($event): void {
    $inserted = DB::table('inbox_receipts')->insertOrIgnore([
        'event_id' => $event['event_id'],
        'consumer' => 'order-projection-v1',
        'processed_at' => now(),
    ]);

    if ($inserted !== 1) {
        return; // Đã xử lý trước đó.
    }

    DB::table('order_projections')->upsert([[
        'order_id' => $event['payload']['order_id'],
        'status' => 'placed',
        'created_at' => now(),
        'updated_at' => now(),
    ]], ['order_id'], ['status', 'updated_at']);
});
```

Receipt và local effect phải cùng transaction/database; nếu effect lỗi, receipt rollback để retry có thể xử lý lại. Bảng `order_projections` cần unique index trên `order_id` để `upsert` thật sự atomic theo invariant. `last_error` chỉ lưu class; log/monitoring cần redaction phù hợp. Nếu consumer gọi payment/email/HTTP provider, transaction DB không thể hoàn tác dịch vụ ngoài: truyền `event_id` làm provider idempotency key nếu hỗ trợ, lưu attempt/result, rồi reconcile trạng thái không rõ sau timeout.

## 6. Chạy relay và diễn tập failure

Thêm command Artisan `outbox:publish` gọi một batch rồi trả exit code/metrics. Bắt đầu bằng scheduler mỗi phút; với độ trễ thấp, chạy relay liên tục dưới Supervisor/Kubernetes và graceful shutdown. Không mở HTTP endpoint công khai để kích relay.

```php
use Illuminate\Console\Scheduling\Schedule;

Schedule::command('outbox:publish')
    ->everyMinute()
    ->withoutOverlapping();
```

Trước khi chạy, chuẩn bị order fixture, queue worker và dashboard/query đọc `pending count`, tuổi event cũ nhất, attempts, publish latency, error rate, dead-letter count và consumer duplicate rate.

1. Tạo order; kiểm tra order và đúng một outbox row cùng commit.
2. Ném exception trước commit; kiểm tra không có order/outbox row.
3. Chạy hai publisher process cùng lúc; chứng minh một row không bị claim đồng thời trong lease. Lặp trên MySQL/PostgreSQL mục tiêu, không suy ra từ test tuần tự.
4. Inject crash trước publish, sau publish nhưng trước `published_at`, và sau mark; ghi trạng thái DB/broker ở mỗi điểm.
5. Gửi cùng `event_id` hai lần và chạy consumer song song; local projection chỉ có một hiệu ứng.
6. Giữ publisher lâu hơn lease; xác minh stale token không thể mark claim của relay mới và consumer vẫn an toàn khi có duplicate.
7. Giả lập broker outage: kiểm tra exponential backoff, alert, replay/dead-letter và không tăng log vô hạn.

## Giới hạn và lựa chọn thiết kế

- Không có transaction phân tán giữa database và queue/provider; outbox đổi mất message thành khả năng giao lặp có thể phục hồi.
- `afterCommit()` đơn giản hơn khi chấp nhận rủi ro process chết sau commit; outbox cần schema, relay, retention, metrics và vận hành.
- Một bảng outbox lớn cần retention/archive/partition; không xóa event chưa publish hoặc chưa qua replay window.
- Thứ tự toàn cục làm giảm throughput. Nếu order theo aggregate là bắt buộc, claim/partition theo aggregate và kiểm tra `aggregate_version` tại consumer.
- Nếu business DB và outbox nằm ở hai connection/database khác nhau, đây không còn là atomic outbox; thiết kế CDC/distributed workflow riêng.

### Tài liệu liên quan

- [Reliable workflows](../../topics/10-reliable-workflows/README.md) giải thích failure matrix, inbox, ordering, lease/fencing và saga.
- [Database concurrency lab](../database-concurrency/README.md) thực hành transaction/row lock.
- [Queue và cache API](../../api-catalog/03-queues-events/queues-and-cache.md) và [Database query API](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md).
- [Laravel database transactions và locks](https://laravel.com/docs/13.x/database) · [Query Builder pessimistic locking](https://laravel.com/docs/13.x/queries#pessimistic-locking) · [Jobs and database transactions](https://laravel.com/docs/13.x/queues#jobs-and-database-transactions).

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by outbox relay. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với outbox relay, cố ý tạo duplicate relay or poison message. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của outbox relay là unique event ID, lease and reconciliation. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
