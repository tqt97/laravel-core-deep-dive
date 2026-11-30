# HTTP, database và fakes

## Test đúng contract

Feature test nên assert status, response shape, authorization và database invariant. `assertStatus(200)` đơn độc gần như không bảo vệ contract. Với command tạo dữ liệu, assert unique constraint/side effect chứ không chỉ assert JSON.

```php
$response = $this->actingAs($user)->postJson('/api/orders', $payload);

$response->assertCreated()->assertJsonPath('data.status', 'pending');
$this->assertDatabaseHas('orders', ['id' => $response->json('data.id')]);
```

## Fake có ranh giới

`Http::fake`, `Queue::fake`, `Event::fake`, `Notification::fake` và `Mail::fake` giúp cô lập side effect, nhưng không chứng minh provider thật, serialization thật, network timeout hay queue visibility. Ghi rõ test đang chứng minh contract nào.

Time travel, scoped fake và sequence giúp kiểm tra retry; concurrency và lock cần database engine/connection phù hợp, không suy luận từ test tuần tự.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by testing http database fakes. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến two writers read the same version before either commits. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của testing http database fakes là the state transition and correlation evidence for testing http database fakes. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
