# Chiến lược kiểm thử Laravel: từ hợp đồng HTTP đến xử lý cạnh tranh

> Laravel 13.44.1 · PHP 8.3+ · Đối chiếu tài liệu 13.x ngày 29-11-2026 · Các ví dụ là hướng dẫn, chưa được chạy trong ứng dụng của repo.

> **Phạm vi bài học:** chọn test boundary và mức bằng chứng để bảo vệ invariant, quyền và concurrency. Tra cú pháp fake/assertion Laravel trong [API Catalog · Testing](../../api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md); xem [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Mục tiêu: tạo bằng chứng cho rủi ro nào?

Một test tốt nói rõ contract mà nó bảo vệ. Đừng bắt đầu bằng câu hỏi “nên viết unit hay feature test”; hãy hỏi lỗi nào sẽ gây thiệt hại, nơi nào có thể phát hiện lỗi đó với ít giả định nhất, và test đang thay thế những dependency nào.

| Mức | Phạm vi | Bằng chứng tốt cho | Không chứng minh được |
|---|---|---|---|
| Unit | Một object/value rule, không boot app | Quy tắc thuần, nhánh biên, phép tính | Wiring Laravel, SQL thực, middleware |
| Feature | Một HTTP request/use case với framework boot | Authorization, validation, response, transaction flow | Network thật, race đa process nếu test chạy một luồng |
| Integration | Laravel với DB/cache/queue driver thật | Constraint, SQL dialect, lock, serialization | Hành vi production khi topology khác |
| Contract | Adapter giao tiếp theo giao kèo của provider | Mapping payload/status/retry semantics | Availability/quota provider thật |
| End-to-end | Client qua hệ thống triển khai | Luồng tích hợp và cấu hình deploy | Dễ cô lập nguyên nhân; thường chậm và dễ dao động |

Phần lớn bộ test ứng dụng nên dùng feature tests để kiểm tra hành vi xuyên nhiều lớp; giữ unit tests cho logic thuần có ranh giới rõ. Cần integration test cho các giả định phụ thuộc DB engine, cache atomic lock, queue backend hoặc serialization.

## Test theo ranh giới hành vi

Với một lệnh tạo order, các ranh giới quan trọng có thể là:

1. HTTP boundary: payload sai → 422; chưa đăng nhập → 401/redirect theo contract; không có quyền → 403/404 theo chính sách che giấu resource.
2. Application boundary: giá do server quyết định; idempotency key cùng payload replay; key cùng operation nhưng payload khác trả conflict.
3. Persistence boundary: unique constraint, foreign key, rollback và concurrency trên DB mục tiêu.
4. Async boundary: job chỉ được dispatch sau commit; worker có thể chạy lặp; side effect ngoài có retry có kiểm soát.
5. Presentation boundary: resource chỉ xuất field được phép; không rò internal model attributes.

Mỗi assertion nên khóa behavior ổn định, không khóa implementation chi tiết như số lần helper nội bộ được gọi nếu điều đó không phải contract.

## Kiểm thử HTTP: kiểm tra response và tác động phụ

```php
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('tạo order cho người dùng có quyền và chỉ trả public fields', function () {
    Queue::fake();
    $buyer = User::factory()->create();

    $response = $this->actingAs($buyer)->postJson('/api/orders', [
        'items' => [['product_id' => 15, 'quantity' => 2]],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonMissingPath('data.internal_cost');

    $this->assertDatabaseHas('orders', [
        'user_id' => $buyer->id,
        'status' => 'pending',
    ]);

    Queue::assertPushed(\App\Jobs\SendOrderReceipt::class);
});
```

Đây là minh họa contract, không phải mã copy thẳng: route, resource shape, schema và thời điểm dispatch phải khớp ứng dụng. Nếu dispatch sau commit được kiểm tra, phân biệt “đã dispatch” với “được phép chạy trước commit”; dùng DB integration/queue thật cho phần semantics mà fake không mô phỏng.

### Tổ chức test theo arrange–act–assert

- **Arrange**: tạo actor, quyền, trạng thái dữ liệu tối thiểu bằng factory/state.
- **Act**: thực hiện một request hoặc gọi một use case công khai.
- **Assert**: response, DB state và side effect observable.
- **Teardown**: transaction/refresh database, cleanup file, cache key hay fake global state.

Một test thất bại nên chỉ ra invariant nào sai. Tránh fixture khổng lồ và assertion trên mọi cột nếu contract chỉ liên quan vài thuộc tính.

## Kiểm thử authorization và tenant isolation

`actingAs()` chứng minh route nhận principal đó; nó không tự chứng minh policy có đúng. Viết ma trận actor–resource–action:

| Actor | Resource | Kỳ vọng |
|---|---|---|
| Owner trong tenant | Bản ghi của mình | Được phép theo policy |
| Thành viên cùng tenant | Bản ghi không thuộc họ | Theo role/policy cụ thể |
| User tenant khác | ID hợp lệ nhưng ngoài scope | Bị từ chối; không rò qua list/show/update/delete |
| Guest | Endpoint cần đăng nhập | 401 hoặc redirect theo guard |
| Admin/support | Quyền ngoại lệ | Chỉ được phép nếu policy định nghĩa rõ |

Test cả query collection lẫn binding theo ID. Chỉ kiểm tra một route show có thể bỏ sót IDOR trong endpoint export, download, nested resource hoặc bulk action. Xác minh dữ liệu nhạy cảm không hiện trong response lỗi.

## Kiểm thử database: transaction test không chứng minh an toàn cạnh tranh

`RefreshDatabase` thuận tiện để cô lập dữ liệu, nhưng nhiều cấu hình giữ test trong transaction. Cùng connection/transaction không tái tạo hai request cạnh tranh độc lập; một test tuần tự pass cũng không chứng minh `lockForUpdate()` ngăn oversell.

### Những gì nên kiểm tra

- Schema invariant bằng unique/foreign key/check constraint nếu driver hỗ trợ.
- Rollback khi một bước giữa use case ném exception.
- Lost update/oversell qua hai connection/process trên engine thật.
- Behavior deadlock/retry trên driver và isolation level mục tiêu.
- Bulk APIs có side effects/model events đúng kỳ vọng hay không.

### Phác thảo kiểm tra cạnh tranh

1. Dùng MySQL/PostgreSQL mà ứng dụng triển khai, không dùng SQLite trong-memory để kết luận về row lock.
2. Seed một hàng tồn kho có quantity nhỏ và commit trước khi bắt đầu hai worker.
3. Dùng barrier test-only để hai process cùng vào điểm “đọc trước ghi” gần như đồng thời.
4. Mỗi process dùng connection riêng và transaction riêng; không để test harness bao ngoài transaction không nhìn thấy nhau.
5. Sau khi cả hai kết thúc, assert tổng reservation không vượt stock và hàng còn invariant hợp lệ.
6. Ghi SQL engine/version, isolation, index, số lần retry và kết quả loser (409/422 theo contract).

Đây là integration test có chi phí và có thể flaky nếu barrier/timing thiết kế kém. Có thể dùng lặp stress có seed cố định, nhưng không thay bằng `sleep()` tùy tiện rồi gọi đó là chứng minh correctness.

## Fakes và kiểm soát chúng

`Queue::fake`, `Event::fake`, `Mail::fake`, `Notification::fake`, `Http::fake` làm test nhanh, nhưng chúng chặn behavior thật. Hãy assert loại side effect, payload/recipient/route liên quan; sau đó có ít nhất một integration/contract test cho serialization, retry, HTTP status mapping hoặc provider adapter thật.

Assertion convenience của từng fake chỉ chứng minh lời gọi/đối tượng được phát ra, không chạy worker hay chứng minh provider delivery. Tra cú pháp và assertion count trong [Testing API catalog](../../api-catalog/05-runtime-operations/artisan-testing-and-concurrency.md); chọn integration evidence riêng nếu rủi ro nằm ở serialization, retry hoặc external adapter.

Lưu ý thứ tự fake: fake `Event` quá rộng có thể ngăn event framework mà test cần; nếu kiểm tra listener, dùng `Event::assertListening`/test listener riêng hoặc không fake event đó. Fake HTTP cần match host/path cụ thể và assert request count để phát hiện call ngoài dự kiến.

## Kiểm thử retry, idempotency và after-commit

- Replay cùng idempotency key + canonical payload: cùng order/response, không tăng side effect.
- Tái dùng key với payload khác: conflict, state không đổi.
- Cùng key ở hai user/operation khác nhau: không collision nếu contract scope tách.
- Job được enqueue trong transaction rồi rollback: không xử lý intent đã rollback.
- Worker xử lý cùng event hai lần: unique inbox/business key chặn side effect lặp.
- Lỗi transient: retry/backoff; lỗi permanent: không retry vô hạn, ghi trạng thái để vận hành xử lý.

Không chỉ assert `Queue::assertPushed`; verify database state sau request và sau xử lý job. Idempotency cần test cạnh tranh với hai client nếu bảo đảm phụ thuộc unique constraint.

## Kiểm thử property, fuzz và mutation

Với parser, tiền, quyền truy cập hoặc trạng thái workflow, bổ sung invariant cho nhiều đầu vào: quantity không âm, tổng dòng bằng tổng order, transition chỉ đi trên cạnh hợp lệ, không actor nào đọc tenant khác. Fuzz/property testing hữu ích cho input phức tạp; mutation testing giúp phát hiện assertion yếu nhưng tăng thời gian chạy. Chọn theo rủi ro và chi phí, không biến coverage phần trăm thành mục tiêu nghiệp vụ.

## Determinism: clock, randomness và concurrency

Flaky test thường dựa vào thời gian thật, thứ tự không được đảm bảo hoặc sleep để chờ race. Inject `Clock`/dùng time travel của test framework cho expiry và schedule; seed randomness; assert theo contract thay vì thứ tự SQL không có `orderBy`. Với retry/backoff, điều khiển clock và số lần gọi adapter để kiểm tra lần thành công/thất bại.

```php
Carbon::setTestNow('2026-11-29 10:00:00');
try {
    $token = $service->issue(expiresAt: now()->addMinutes(5));
    $this->travel(6)->minutes();
    $this->assertFalse($token->isValidAt(now()));
} finally {
    Carbon::setTestNow();
}
```

Không dùng `sleep()` để “tạo concurrency”; dùng barrier/process riêng và database thật như phần concurrency ở trên. Dọn global time/facade/container state trong teardown để test kế tiếp không phụ thuộc thứ tự.

### Mức bằng chứng của test

| Mức | Bằng chứng tốt cho | Không chứng minh |
|---|---|---|
| Unit với fake | Quy tắc thuần và lựa chọn nhánh | SQL, serialization, framework wiring |
| Feature với test DB | HTTP contract và behavior tích hợp | Lock/isolation của engine production |
| Integration với engine/broker thật | Driver, constraint, serialization, retry trong topology đó | Mọi failure production hoặc tải cực đại |
| Staging/chaos/load | Rollout, saturation, failover trong môi trường gần thực | Correctness nếu assertion chỉ nhìn health 200 |

Chọn assertion theo failure mode: status/body cho contract, affected rows/constraint cho concurrency, event ID/state cho retry, metric/log đã redact cho vận hành. Coverage cao vẫn có thể bỏ sót invariant quan trọng.

## Bản đồ mã nguồn và công cụ

| Cần hiểu | Nơi bắt đầu |
|---|---|
| HTTP response assertions | `Illuminate\Testing\TestResponse`, `MakesHttpRequests` |
| Database isolation | `Illuminate\Foundation\Testing\RefreshDatabase` và traits liên quan |
| Fakes | Facade fake trong `Illuminate\Support\Testing\Fakes` |
| Factory states/relationships | `Illuminate\Database\Eloquent\Factories` |
| Test command | `Illuminate\Foundation\Console\TestCommand` / runner project |

Đọc implementation và test của framework đúng `vendor`/tag; helper behavior có thể khác giữa Laravel/Pest/PHPUnit version.

## Danh sách rà soát trước khi tin một bộ test

- Test mới có thất bại nếu invariant bị phá thật không?
- Dùng driver tương ứng với behavior cần chứng minh chưa?
- Fake có che mất serialization/network/transaction boundary không?
- Test tenant access ở cả detail và collection/bulk route chưa?
- Side effect có thể chạy lại, timeout hoặc dispatch trước commit chưa?
- Test có độc lập khi chạy riêng, theo thứ tự khác và chạy song song không?
- Failure output có đủ actor, state, driver và correlation để debug không?

## Tài liệu tham khảo

- [Testing](https://laravel.com/docs/13.x/testing) · [HTTP Tests](https://laravel.com/docs/13.x/http-tests) · [Database Testing](https://laravel.com/docs/13.x/database-testing)
- [Factories](https://laravel.com/docs/13.x/eloquent-factories) · [Mocking](https://laravel.com/docs/13.x/mocking) · [Queues](https://laravel.com/docs/13.x/queues)
- [Authorization](https://laravel.com/docs/13.x/authorization) · [Resources](https://laravel.com/docs/13.x/eloquent-resources)
