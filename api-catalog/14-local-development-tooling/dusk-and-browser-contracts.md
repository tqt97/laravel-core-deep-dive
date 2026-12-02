# Laravel Dusk và browser contracts

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; browser driver, asset build và async backend cần kiểm chứng runtime.

> [!IMPORTANT]
> Browser assertion chứng minh user-visible contract trong một browser matrix cụ thể. Nó không thay feature/API/queue test và không tự chứng minh DB hoặc provider completion.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Navigation và visible state](#navigation-va-visible-state)
- [Synchronization và evidence](#synchronization-va-evidence)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `visit()` | Điều hướng browser session tới URL | Không chờ AJAX/Livewire/Inertia hoàn tất |
| `assertSee()` | Assert text user-visible | Không thay server authorization/API contract |
| `waitFor()` | Chờ selector/condition xuất hiện | Selector pass chưa chứng minh backend commit |
| `waitUntilMissing()` | Chờ selector biến mất | Spinner biến mất có thể là lỗi |
| `screenshot()` | Lưu browser evidence artifact | Không phải assertion; có PII/token risk |

## Navigation và visible state

#### `visit()`

```php
$browser->visit('/orders');
// Output: browser session điều hướng tới route; cookie/session/redirect được xử lý theo driver.
```

**Bản chất.** `visit()` hoàn tất navigation tới URL nhưng không chờ async UI render, queue, DB commit hoặc hydration sau navigation.

**Khi dùng.** Dùng để mở điểm bắt đầu journey bằng URL tương đối và fixture session riêng.

> [!WARNING]
> Test `visit()` không được chứa credential production. Sau navigation, chờ condition UI cụ thể; không dùng `pause()` cố định để che race.

#### `assertSee()`

```php
$browser->assertSee('Orders');
// Output: assertion pass khi text xuất hiện trong DOM/visible browser state mà Dusk đọc được.
```

**Bản chất.** `assertSee()` kiểm tra text user-visible, không kiểm tra hidden source, policy hoặc API response.

**Khi dùng.** Dùng để assert label/state cuối journey sau khi đã synchronize. Dùng feature test cho branch authorization/server contract.

> [!NOTE]
> Test negative case user không quyền và empty state riêng. Text xuất hiện không chứng minh data đúng tenant hoặc mutation đã commit.

## Synchronization và evidence

#### `waitFor()`

```php
$browser->waitFor('@orders-updated', 5);
// Output: test tiếp tục khi selector xuất hiện; timeout sau 5 giây nếu condition không đạt.
```

**Bản chất.** `waitFor()` đồng bộ theo selector/condition với timeout. Nó chỉ chứng minh condition đó xuất hiện, không tự chứng minh queue/DB/provider hoàn tất.

**Khi dùng.** Dùng với selector ổn định phản ánh state UI có ý nghĩa; timeout phải dựa trên latency budget CI.

> [!IMPORTANT]
> Khi timeout, thu screenshot/console/network để phân biệt app failure với browser/asset drift. Không kéo timeout vô hạn để làm test “ổn định”.

#### `waitUntilMissing()`

```php
$browser->waitUntilMissing('@loading', 5)
    ->assertSee('Orders ready');
// Output: loading biến mất và state cuối có text success; spinner biến mất một mình chưa đủ.
```

**Bản chất.** API chờ selector biến mất. Đây là UI state, không phải acknowledgement backend success.

**Khi dùng.** Dùng khi loading overlay thực sự là một phần journey, luôn kết hợp assertion state cuối hoặc error state.

> [!WARNING]
> App có thể hide spinner khi request fail. Test `waitUntilMissing()` không kèm success/error tiêu chí kiểm chứng có thể pass giả.

#### `screenshot()`

```php
$browser->screenshot('orders-after-refresh');
// Output: ảnh browser state được lưu làm artifact debug/evidence.
```

**Bản chất.** `screenshot()` tạo artifact quan sát; không phải assertion và không xác định root cause.

**Khi dùng.** Gọi sau khi synchronize state hoặc trong failure hook; tên artifact nên gắn với test/state.

> [!WARNING]
> Screenshot có thể chứa PII, token hoặc dữ liệu theo session. Thiết lập retention/access/redaction; không upload artifact nhạy cảm không kiểm soát.

## Flow tham khảo

```php
$browser->visit('/orders')
    ->assertSee('Orders')
    ->click('@refresh')
    ->waitFor('@orders-updated', 5)
    ->assertSee('Orders ready')
    ->screenshot('orders-ready');
// Output: journey được đồng bộ theo UI condition; screenshot là evidence, không phải pass tiêu chí kiểm chứng duy nhất.
```

Browser test chứng minh navigation, DOM, JS và cookie/session behavior trong driver cụ thể. Feature/HTTP test vẫn cần thiết cho authorization, response schema và branch server-only.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Mở điểm bắt đầu journey | `visit()` | Không chờ async application state |
| Text visible contract | `assertSee()` | Không kiểm tra hidden DOM/authorization |
| Chờ element xuất hiện | `waitFor()` | Selector không chứng minh DB/queue completion |
| Chờ loading biến mất | `waitUntilMissing()` | Phải kèm success/error tiêu chí kiểm chứng |
| Debug browser failure | `screenshot()` | Không phải pass/fail assertion |
| Server-only branch | Feature/HTTP test | Nhanh hơn, không cần browser driver |

## Giới hạn bằng chứng

- **Static evidence:** browser card, selector tiêu chí kiểm chứng, timeout và artifact boundary được đối chiếu với rule.
- **Chưa có runtime evidence:** chưa chạy Chrome/driver matrix, asset build, queue-backed UI, browser reconnect hoặc proxy timing.
- **Khi tích hợp:** test fixture reset, selector stability, async success/error, screenshot redaction, browser version và CI resource contention.

## Tham khảo

- [Laravel Dusk](https://laravel.com/docs/13.x/dusk)
- [HTTP Tests](https://laravel.com/docs/13.x/http-tests)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
