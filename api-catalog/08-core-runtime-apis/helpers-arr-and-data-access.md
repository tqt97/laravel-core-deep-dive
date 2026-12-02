# Laravel Helpers, `Arr` và thao tác dữ liệu lồng nhau

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; timing, URL và retry behavior cần kiểm chứng theo runtime.

> [!IMPORTANT]
> Helper chỉ xử lý access/flow ở một boundary. Không mô tả `blank`, `rescue`, `retry`, `defer` hay `Uri` như validation, durability, authorization hoặc SSRF defense.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Đọc và sửa dữ liệu lồng nhau](#doc-va-sua-du-lieu-long-nhau)
- [Arr cho array shape](#arr-cho-array-shape)
- [Presence và fallback](#presence-va-fallback)
- [Fluent flow và memoization](#fluent-flow-va-memoization)
- [Timing, delay và deferred work](#timing-delay-va-deferred-work)
- [Pipeline, benchmark và URI](#pipeline-benchmark-va-uri)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `data_get()` / `data_set()` / `data_fill()` / `data_forget()` | Đọc, ghi, điền và xóa path array/object | Wildcard đổi shape; helper mutate target |
| `Arr::get()` / `Arr::has()` | Đọc/kiểm tra dot path trên array | `has()` khác `isset()` khi value là null |
| `Arr::only()` / `except()` / `pull()` | Allowlist, blocklist hoặc lấy-xóa key | `except` dễ quên field mới; `pull` mutate |
| `Arr::query()` / `wrap()` | Serialize query hoặc chuẩn hóa list | Không phải canonical signer/schema validator |
| `blank()` / `filled()` | Laravel semantic empty/non-empty | Không thay presence/type/business validation |
| `rescue()` / `retry()` | Fallback hoặc retry callback | Có thể che lỗi hoặc lặp side effect |
| `Lottery` | Sampling theo xác suất | Không dùng cho correctness/security |
| `tap()` / `with()` / `once()` | Giữ value, trả callback result, memoize | Nhầm return/lifetime semantics |
| `transform()` / `value()` | Biến đổi có điều kiện hoặc lazy callable | Không thay validation/domain mapping |
| `Sleep` / `Timebox` | Delay hoặc minimum duration | Block process/tăng latency |
| `defer()` | Việc phụ sau response/command/job | Không durable/retry/backpressure |
| `Pipeline` / `Benchmark` / `Uri` | Pipe, đo nhanh, dựng/sửa URI | Transaction, profiler và SSRF cần boundary riêng |

## Đọc và sửa dữ liệu lồng nhau

#### `data_get()`

```php
$payload = ['items' => [['sku' => 'A-10'], ['sku' => 'B-20']]];
$first = data_get($payload, 'items.{first}.sku');
$skus = data_get($payload, 'items.*.sku', []);
// Output: $first = 'A-10'; $skus = ['A-10', 'B-20'].
```

**Bản chất.** `data_get($target, $key, $default)` đọc dot path trên array/object, hỗ trợ wildcard và `{first}`/`{last}`. Default chỉ dành cho path không resolve; value hiện hữu là `null` vẫn có thể trả `null`.

**Khi dùng.** Dùng cho DTO/API payload hoặc object graph. Chọn `Arr::get()` khi target chắc chắn là array và muốn contract hẹp hơn.

> [!WARNING]
> Wildcard có thể trả nested array thay vì scalar. Validate shape trước khi đưa vào domain; path đến từ user phải qua allowlist để tránh field exfiltration.

#### `data_set()` và `data_fill()`

```php
$payload = ['profile' => ['locale' => null]];
data_set($payload, 'profile.timezone', 'Asia/Ho_Chi_Minh');
data_fill($payload, 'profile.locale', 'vi');
// Output: timezone được thêm; locale vẫn null vì data_fill không overwrite path đã có.
```

**Bản chất.** `data_set()` ghi path và có thể overwrite; `data_fill()` chỉ ghi khi path chưa tồn tại. Cả hai mutate target và hỗ trợ wildcard.

**Khi dùng.** Dùng để chuẩn hóa cấu trúc nội bộ sau validation hoặc tạo fixture; không đưa field server-side vừa set thẳng vào mass assignment.

> [!NOTE]
> Test path đã tồn tại, path null và wildcard không match. Quyết định “key có null” là đã có hay chưa phải là business contract.

#### `data_forget()`

```php
$payload = ['profile' => ['name' => 'Linh', 'internal_note' => 'secret']];
data_forget($payload, 'profile.internal_note');
// Output: internal_note bị xóa khỏi payload đã mutate.
```

**Bản chất.** `data_forget()` xóa dot path khỏi array/object, có thể xóa nhiều node với wildcard.

**Khi dùng.** Dùng để làm sạch cấu trúc tạm trước serialization; output public vẫn nên dùng resource/allowlist riêng.

> [!WARNING]
> Với wildcard, assert số node bị xóa và kiểm tra target không còn key nhạy cảm trước serialization. Xóa field không thay authorization hoặc schema allowlist; path không tồn tại cũng phải có outcome được caller chấp nhận.

## Arr cho array shape

#### `Arr::get()` và `Arr::has()`

```php
$filters = ['pagination' => ['limit' => null]];
$limit = Arr::get($filters, 'pagination.limit', 50);
$present = Arr::has($filters, 'pagination.limit');
// Output: limit = null; present = true, vì path tồn tại dù value null.
```

**Bản chất.** `Arr::get()` đọc dot path và default khi thiếu; `Arr::has()` kiểm tra presence. `isset()` không tương đương vì coi null là missing.

**Khi dùng.** Dùng với array config/validated payload; chọn `data_get()` cho object/wildcard.

> [!NOTE]
> Test missing, present-null, empty string và zero riêng biệt; default không phải validation rule.

#### `Arr::only()`, `Arr::except()` và `Arr::pull()`

```php
$input = ['state' => 'open', 'role' => 'admin', 'debug' => true];
$safe = Arr::only($input, ['state']);
$remaining = $input;
$state = Arr::pull($remaining, 'state', 'all');
// Output: only giữ state; pull trả state và xóa state khỏi remaining.
```

**Bản chất.** `only()` là allowlist, `except()` là blocklist, `pull()` là đọc rồi xóa key khỏi array gốc. `only/except` tạo array mới; `pull` mutate.

**Khi dùng.** Ưu tiên `only()` tại security boundary. Dùng `pull()` khi parser cần tách option trước khi truyền phần còn lại.

> [!WARNING]
> `except()` dễ quên field nhạy cảm mới; không đưa kết quả blocklist thẳng vào mass assignment. Copy array trước khi pull nếu caller khác còn cần payload.

#### `Arr::query()` và `Arr::wrap()`

```php
$query = Arr::query(['filter' => ['state' => 'open'], 'page' => 2]);
$ids = Arr::wrap('42');
// Output: query là query-encoded string; ids là ['42'].
```

**Bản chất.** `Arr::query()` serialize array thành query string; `wrap()` chuẩn hóa scalar thành array và giữ array hiện có.

**Khi dùng.** Dùng cho URL nội bộ hoặc tham số nhận một/nhiều giá trị.

> [!WARNING]
> Không dùng `Arr::query()` làm canonical signer nếu chưa quy định thứ tự/encoding. `wrap(null)` thành `[]`, có thể khác contract null.

## Presence và fallback

#### `blank()` và `filled()`

```php
$values = [null, '', '  ', [], 0, false, '0'];
$blank = array_map('blank', $values);
$filledZero = filled(0);
// Output: blank true cho empty/whitespace/[]; 0, false và '0' không blank; filled(0) = true.
```

**Bản chất.** Hai helper dùng Laravel semantic empty/non-empty, không đồng nhất PHP truthiness. Chúng không nói field có được gửi, đúng type hay hợp lệ nghiệp vụ.

**Khi dùng.** Dùng cho display fallback hoặc guard sau validation; dùng `has`/`present` khi presence là invariant.

> [!WARNING]
> Không dùng để quyết định tiền, số lượng hoặc boolean nếu 0/false hợp lệ. Validator vẫn phải chứa `required`, `present`, `nullable`, `integer` và range rules.

#### `rescue()`

```php
$config = rescue(
    fn () => $remoteConfig->fetch(),
    ['mode' => 'safe'],
    report: fn (Throwable $e) => report($e),
);
// Output: config remote nếu thành công; fallback safe nếu callback throw và exception được report.
```

**Bản chất.** `rescue()` bắt exception, optionally report rồi trả fallback. Nó không retry, rollback side effect hay biến fallback thành authoritative data.

**Khi dùng.** Dùng cho degradation có chủ đích như remote config không bắt buộc; fallback phải có semantics rõ.

> [!WARNING]
> Không rescue write chính, payment hoặc authorization. Empty fallback có thể bị hiểu nhầm là “không có dữ liệu”; hãy trả degraded status rõ nếu cần.

#### `retry()`

```php
$profile = retry(
    3,
    fn () => $provider->fetchProfile($userId),
    fn (int $attempt) => $attempt * 100,
    fn (Throwable $e) => $e instanceof TemporaryProviderException,
);
// Output: tối đa 3 lần thử; chỉ retry exception transient với delay tăng dần.
```

**Bản chất.** `retry()` gọi lại callback khi exception thỏa predicate và giữ retry trong call stack; nó không phải queue retry.

**Khi dùng.** Dùng cho operation idempotent/idempotency-key, lỗi transient và deadline tổng rõ.

> [!IMPORTANT]
> Callback gửi email/charge tiền/tạo record có thể lặp side effect. Test attempt count, non-retryable exception, delay và timeout provider.

#### `Lottery::odds()`

```php
Lottery::odds(1, 100)
    ->winner(fn () => reportSlowOperation($traceId))
    ->loser(fn () => null)
    ->choose();
// Output: một callback chạy theo xác suất 1/100; choose() trả kết quả callback.
```

**Bản chất.** `Lottery::odds()` là sampling control, không phải authorization, fairness guarantee hay allocation engine.

**Khi dùng.** Dùng cho telemetry/diagnostic để giảm chi phí log/trace.

> [!NOTE]
> Trong test, dùng `Lottery::fix()`, `alwaysWin()` hoặc `alwaysLose()` và assert callback winner/loser chạy đúng số lần. Production sampling không được làm security gate hoặc correctness condition.

## Fluent flow và memoization

#### `tap()` và `with()`

```php
$invoice = new Invoice($data);
$same = tap($invoice, fn (Invoice $value) => $value->save());
$label = with($invoice, fn (Invoice $value) => $value->number);
// Output: same là invoice; label là callback result.
```

**Bản chất.** `tap()` bỏ qua callback return và trả receiver; `with()` trả callback result hoặc value gốc nếu không có callback.

**Khi dùng.** Chọn `tap()` cho side effect ngắn giữ receiver, `with()` cho expression biến đổi value.

> [!NOTE]
> Nhầm hai return semantics làm chain trả sai kiểu. Cả hai không phải transaction hoặc authorization boundary.

#### `once()`

```php
function requestToken(): string
{
    return once(fn () => createExpensiveToken());
}

$token = requestToken();
$again = requestToken();
// Output: cùng một token trong execution scope vì callback nằm tại cùng call site; không phải cache giữa request.
```

**Bản chất.** `once()` memoize callback result trong execution scope; không có TTL, invalidation hay distributed lock.

**Khi dùng.** Dùng cho computation lặp trong cùng request/job.

> [!WARNING]
> Không dùng cho dữ liệu cần invalidate, chia sẻ giữa worker hoặc side effect phải chạy một lần toàn hệ thống.

#### `transform()` và `value()`

```php
$label = transform($invoice, fn (Invoice $value) => $value->number, 'unknown');
$name = value(fn () => config('app.name'));
// Output: transform dùng default khi value blank; value gọi callable đồng bộ tại thời điểm gọi.
```

**Bản chất.** `transform()` chỉ biến đổi khi value filled; `value()` gọi callable hoặc trả literal. Cả hai không validate và không catch exception.

**Khi dùng.** Dùng cho formatting/default lazy đơn giản; mapping domain phức tạp nên viết method rõ.

> [!NOTE]
> `0`/`false` cần được kiểm tra semantics trước khi coi là thiếu; dùng `once()` nếu computation cần memoize.

## Timing, delay và deferred work

#### `Sleep`

```php
$attempt = 0;
Sleep::for(100)->milliseconds()
    ->while(fn () => $this->isStillPending(++$attempt));
// Output: polling dừng khi predicate false hoặc policy attempt/deadline kết thúc.
```

**Bản chất.** `Sleep` cung cấp delay/polling nhưng sleep thật block process hiện tại.

**Khi dùng.** Dùng cho backoff có deadline; job dài nên chuyển queue/scheduler.

> [!WARNING]
> `Sleep::fake()` chỉ chứng minh sequence/backoff logic, không chứng minh timing production. Đặt attempt/deadline để tránh busy loop.

#### `Timebox`

```php
$result = (new Timebox)->call(
    fn () => $this->verifyCredentials($credentials),
    microseconds: 10_000,
);
// Output: callback mất tối thiểu 10.000 microseconds nếu chạy ngắn hơn; exception vẫn propagate.
```

**Bản chất.** `Timebox` kéo dài callback ngắn đến minimum duration; không cắt callback lâu và không phải constant-time crypto.

**Khi dùng.** Dùng để giảm timing signal sau khi đã có password hashing/rate limiting đúng.

> [!IMPORTANT]
> Có thể tăng latency và không làm hai nhánh hoàn toàn bằng thời gian. Đo duration thật và kiểm tra exception path.

#### `defer()`

```php
defer(fn () => Log::info('order.created', ['order_id' => $order->id]));
return response()->json($order, 201);
// Output: response trả trước; closure chạy sau theo lifecycle nếu process hoàn tất.
```

**Bản chất.** `defer()` chạy việc phụ sau response/command/job theo policy; `always()` thay đổi việc chạy khi execution thất bại.

**Khi dùng.** Dùng cho log/telemetry nhẹ có thể mất.

> [!WARNING]
> Không có durable delivery, retry, backpressure hoặc guarantee sống sót khi process bị kill. Email/payment/sync bắt buộc cần queue/outbox.

## Pipeline, benchmark và URI

#### `Pipeline`

```php
$result = Pipeline::send($command)
    ->withinTransaction()
    ->through([NormalizeOrder::class, ReserveInventory::class, CreateOrder::class])
    ->thenReturn();
// Output: command đi qua pipe theo thứ tự; thenReturn() trả payload cuối.
```

**Bản chất.** Pipe nhận payload và `$next`, có thể gọi tiếp hoặc short-circuit. `withinTransaction()` chỉ bao phủ DB transaction, không rollback email/file/external I/O.

**Khi dùng.** Dùng khi thứ tự bước và trách nhiệm từng pipe là contract tái sử dụng.

> [!IMPORTANT]
> Side effect ngoài DB phải sau commit hoặc qua outbox. Test pipe throw, short-circuit, rollback và payload shape giữa các bước.

#### `Benchmark`

```php
[$count, $milliseconds] = Benchmark::value(fn () => User::query()->count());
// Output: value callback và thời lượng đo trong cùng process.
```

**Bản chất.** `Benchmark::value()` đo nhanh callback; `dd()` tiện so sánh nhưng không phải profiler/load test.

**Khi dùng.** Dùng để định hướng trước khi profiling chính thức.

> [!NOTE]
> Warm cache, data size, JIT, I/O và thứ tự chạy làm lệch kết quả. Dùng nhiều iteration và xác nhận bằng metrics/EXPLAIN.

#### `Uri`

```php
$next = Uri::route('orders.index', ['status' => 'open'])
    ->withQueryIfMissing(['page' => 1])
    ->withoutQuery(['debug']);
// Output: URI giữ status=open, thêm page nếu thiếu và loại debug.
```

**Bản chất.** URI fluent phân biệt merge, add-if-missing, replace và remove query; route name giúp tránh nối URL nội bộ thủ công.

**Khi dùng.** Dùng cho URL nội bộ/signed route transformation.

> [!WARNING]
> Parser không phải redirect allowlist hoặc SSRF defense. External URI cần validate scheme/host/port/IP, redirect chain và network egress.

## Flow tham khảo

```php
$payload = $request->validate([
    'filters' => ['array'],
    'filters.state' => ['nullable', 'string'],
]);

$state = data_get($payload, 'filters.state');
$query = filled($state)
    ? Order::query()->where('state', $state)
    : Order::query();

$orders = rescue(
    fn () => $query->latest()->limit(20)->get(),
    collect(),
    report: fn (Throwable $e) => report($e),
);
// Output: validation trước; blank state không thêm filter; query lỗi trả fallback theo policy và được report.
```

Flow này tách validation, path access, query policy và fallback. Nếu collection rỗng có thể bị hiểu nhầm là không có dữ liệu, không rescue im lặng; trả degraded status rõ hoặc để exception đi lên.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Đọc object/array path có wildcard | `data_get()` | `Arr::get()` contract hẹp hơn |
| Đọc array và phân biệt null/missing | `Arr::has()` + `Arr::get()` | `isset()` coi null là missing |
| Ghi default không overwrite | `data_fill()` | `data_set()` có thể ghi đè |
| Security allowlist field | `Arr::only()` | `except()` dễ quên field mới |
| Fallback sau lỗi không bắt buộc | `rescue()` | Không dùng cho payment/write/authorization chính |
| Retry lỗi transient | `retry()` | Chỉ an toàn khi idempotent và có deadline |
| Memoize trong request | `once()` | Không thay cache/lock phân tán |
| Giữ receiver sau callback | `tap()` | `with()` trả callback result |
| Việc phụ có thể mất | `defer()` | Side effect bắt buộc cần queue/outbox |
| Chuỗi pipe có DB transaction | `Pipeline` | Không rollback external I/O |
| URL nội bộ fluent | `Uri` | External redirect/fetch cần security policy |

## Giới hạn bằng chứng

- **Static evidence:** card, sample, comparison và boundary được đối chiếu với rule, Laravel docs và các bài liên quan trong repo.
- **Chưa có runtime evidence:** chưa chạy app, queue worker, Octane, HTTP client, database workload hoặc browser redirect.
- **Khi tích hợp:** test wildcard shape, mutation, retry side effect, deferred failure, pipeline rollback, timing budget và URI allowlist trên runtime thật.

## Tham khảo

- [Helpers Laravel 13](https://laravel.com/docs/13.x/helpers)
- [Request input presence](https://laravel.com/docs/13.x/requests#input-presence)
- [Laravel API: `Arr`](https://api.laravel.com/docs/13.x/Illuminate/Support/Arr.html)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
