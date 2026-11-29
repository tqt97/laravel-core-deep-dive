# Laravel Helpers, `Arr` và thao tác dữ liệu lồng nhau

> Laravel 13.x · Đối chiếu tài liệu Helpers chính thức ngày 29-11-2026. Helper rút gọn thao tác nhưng không thay input validation, authorization, schema hay error policy.

## 1. `data_get`: đọc path trên array/object

```php
$payload = [
    'items' => [
        ['sku' => 'A-10', 'price' => 120],
        ['sku' => 'B-20', 'price' => 250],
    ],
];

$firstSku = data_get($payload, 'items.{first}.sku');
$prices = data_get($payload, 'items.*.price', []); // [120, 250]
$region = data_get($payload, 'shipping.region', 'VN');
```

`data_get($target, $key, $default)` hỗ trợ dot path, array/object và wildcard `*`; `{first}`/`{last}` chọn phần tử đầu/cuối. So với `Arr::get`, helper dùng được với object graph, phù hợp đọc DTO/API payload/array cấu hình.

- Default chỉ dùng khi path thiếu; nếu giá trị tồn tại nhưng là `null`, kết quả vẫn là `null`. Với array, dùng `Arr::has` để phân biệt “không có key” với “key có null”; với object, kiểm tra theo contract/property access của object đó.
- Path lấy từ dữ liệu không tin cậy không nên được dùng để chọn field nhạy cảm tùy ý; allowlist field trước.
- Wildcard có thể trả nested array/shape khác nếu có path lồng nhau; kiểm tra type/shape trước khi truyền vào domain logic.

## 2. `data_set`, `data_fill` và `data_forget`

```php
$payload = ['profile' => ['name' => 'Linh']];

data_fill($payload, 'profile.locale', 'vi');       // chỉ thêm nếu chưa có
data_set($payload, 'items.*.visible', true);       // gán cho mọi phần tử khớp wildcard
data_forget($payload, 'profile.internal_note');    // xóa path
```

`data_set($target, $path, $value, overwrite: false)` chỉ ghi khi chưa có giá trị; `data_fill` là dạng tiện ích cho trường hợp đó. Với nested object/array, helper mutate target thay vì tạo immutable copy. Không áp dụng trực tiếp vào request payload đã validate nếu việc ghi thêm field có thể vô tình đưa dữ liệu server-side vào mass assignment; tách DTO/allowlist rõ ràng.

## 3. `Arr` cho cấu trúc array cụ thể

```php
use Illuminate\Support\Arr;

$options = Arr::only($validated, ['currency', 'locale']);
$hasExplicitLimit = Arr::has($options, 'limit');
$limit = Arr::get($options, 'limit', 50);

$query = Arr::query(['filter' => ['state' => 'open'], 'page' => 2]);
```

| API | Semantics | Mẹo/giới hạn |
| --- | --- | --- |
| `Arr::get` / `Arr::set` / `Arr::forget` | Truy cập dot path trong array | `Arr::has` hữu ích khi null khác với missing |
| `Arr::add` | Dùng `Arr::get` trên path; nếu kết quả là `null` thì ghi giá trị mới | Chú ý: key hiện có với giá trị `null` cũng bị thay thế |
| `Arr::only` / `Arr::except` | Allowlist/blocklist keys cấp array | Ưu tiên `only` cho security-sensitive input; `except` dễ quên field mới |
| `Arr::has` / `hasAll` / `hasAny` | Kiểm tra dot path đơn/nhiều | `hasAll` yêu cầu mọi path, `hasAny` yêu cầu ít nhất một |
| `Arr::exists` | Kiểm tra key cấp array | Không xử lý dot path; dùng `has` cho key lồng nhau |
| `Arr::dot` / `Arr::undot` | Flatten/unflatten cấu trúc | Có thể collision nếu key thật chứa dấu chấm |
| `Arr::query` | Serialize array thành query string | Không dùng để ký URL nhạy cảm nếu chưa kiểm tra thứ tự/canonicalization |
| `Arr::first` / `last` / `sole` | Tìm theo predicate | `sole` ném exception nếu không có đúng một phần tử; cân nhắc fallback |
| `Arr::array` / `boolean` / `integer` / `float` / `string` | Typed getter: trả đúng type hoặc ném `InvalidArgumentException` | Không ép kiểu/coerce như Request accessor và không thay validation |
| `Arr::select` / `pluck` / `keyBy` | Chọn/chiết/đổi key collection dữ liệu | Xác định duplicate key policy; keyBy có thể ghi đè item trước |
| `Arr::onlyValues` / `exceptValues` | Lọc theo **giá trị**, giữ lại key gốc | Có `strict: true` để phân biệt `1` với `'1'`; khác `only`/`except` lọc theo key |
| `Arr::pull` | Lấy một key rồi xóa key đó khỏi array gốc | Mutate array truyền theo reference; cẩn trọng khi payload còn dùng ở nơi khác |
| `Arr::isList` / `isAssoc` | Phân biệt list tuần tự với map | Hữu ích validate shape JSON; không thay schema validation |
| `Arr::partition` / `whereNotNull` | Chia array theo predicate / bỏ giá trị null | Không nhầm `whereNotNull` với lọc mọi giá trị falsey như `0` hoặc `''` |
| `Arr::wrap` | Chuẩn hóa scalar thành array, giữ nguyên array | Dùng cho tham số nhận một hoặc nhiều giá trị; `null` thành `[]` |

`Arr::has` kiểm tra sự tồn tại path, còn `Arr::get` trả giá trị/default. Đừng dùng `isset($array['x'])` nếu `null` là một giá trị hiện diện hợp lệ vì PHP `isset` trả false cho null. `Arr::query()` flatten nested input theo quy tắc query string; nó không phải canonical JSON/signature encoder.

### Key filter và value filter là hai thao tác khác nhau

```php
$filters = ['state' => 'open', 'owner' => null, 'limit' => 0];

$publicFilters = Arr::only($filters, ['state', 'limit']); // allowlist key
$withoutNulls = Arr::whereNotNull($filters);             // giữ limit = 0
$remaining = $filters;
$state = Arr::pull($remaining, 'state', 'draft');         // lấy rồi xóa key khỏi $remaining
```

Khi cấu trúc có key tùy ý từ bên ngoài, lọc theo key allowlist trước; lọc theo value không giới hạn field nào được phép đi tiếp. Chọn `onlyValues`/`exceptValues` khi chủ đích là tập value (ví dụ loại enum/status), không phải tên field.

## 4. `blank()` và `filled()` không phải PHP truthiness

| Giá trị | `blank($value)` | `filled($value)` |
| --- | ---: | ---: |
| `null`, `''`, chuỗi chỉ có whitespace | true | false |
| `[]`, empty Collection | true | false |
| `0`, `'0'`, `false`, `true` | false | true |

```php
if (filled($request->input('retry_limit'))) {
    // Giá trị 0 vẫn được coi là đã cung cấp.
}
```

Đây là khác biệt quan trọng so với `empty()`/`if ($value)`. Với request field cần phân biệt absent/null/empty string/zero, dùng validation presence rules (`present`, `nullable`, `sometimes`, `required`) thay vì chỉ `filled()`.

## 5. Helpers điều khiển luồng và fallback

```php
$configuration = rescue(
    fn () => $remoteConfig->fetch(),
    ['mode' => 'safe'],
);

$profile = retry(
    3,
    fn () => $provider->fetchProfile($userId),
    fn (int $attempt, Throwable $exception) => $attempt * 100,
    fn (Throwable $exception) => $exception instanceof TemporaryProviderException,
);
```

- `rescue($callback, $fallback, $report = null)`: bắt exception, report theo mặc định và trả fallback; không dùng để nuốt mọi lỗi khiến app tiếp tục với state không hợp lệ. Giới hạn exception và gắn metric/context nếu degrade là chính sách có chủ đích.
- `retry($times, $callback, $sleep, $when)`: retry callback khi throw, có thể định nghĩa delay tuyến tính hoặc array delay và predicate exception. Retry có thể chạy side effect nhiều lần; chỉ dùng cho operation idempotent/transient, đặt deadline tổng.
- `optional($value)->property` tiện khi object thực sự optional; tránh lồng optional nhiều tầng vì che null ở ranh giới cần validate.
- `throw_if`/`throw_unless` gọn cho guard đơn; với domain rule phức tạp, `if` tường minh thường dễ đọc hơn.
- `report($exception)` gửi lỗi qua exception handler/log policy; không đồng nghĩa với trả response hoặc phục hồi lỗi.

Laravel HTTP Client/Queue có retry APIs riêng với semantics riêng. Không coi helper `retry()` và queue retry là cùng một lớp: helper giữ retry trong call stack và chiếm worker/request cho đến khi xong.

## 6. `Lottery`: lấy mẫu có trọng số cho telemetry

```php
use Illuminate\Support\Lottery;

Lottery::odds(1, 100)
    ->winner(fn () => reportSlowOperation($traceId))
    ->loser(fn () => null)
    ->choose();
```

`Lottery::odds($wins, $outOf)->winner(...)->loser(...)->choose()` chọn một nhánh theo xác suất; hữu ích lấy mẫu log/diagnostic để giảm chi phí. Không dùng lottery làm authorization, billing, allocation công bằng hay quyết định correctness. Test có thể ép kết quả bằng `Lottery::alwaysWin()`, `alwaysLose()` hoặc chuỗi `Lottery::fix([true, false])`; gọi `determineResultsNormally()` để trả về behavior xác suất thật sau đó. Đừng phụ thuộc xác suất ngẫu nhiên trong assertion.

## 7. `tap`, `once`, `transform` và helper tạo fluent flow

| Helper | Kết quả | Dùng có chủ đích |
| --- | --- | --- |
| `tap($value, $callback)` | Luôn trả `$value`; bỏ qua return của callback | Quan sát/chỉnh sửa object trong fluent flow; callback nên ngắn |
| `tap($value)->method()` | Gọi method nhưng vẫn trả receiver | Cẩn thận: method có thể trả bool/int nhưng kết quả bị bỏ |
| `once($callback)` | Memoize kết quả trong request execution scope | Tính một giá trị lặp ở cùng call site; không phải Cache/lock giữa request |
| `transform($value, $callback, $default)` | Chỉ biến đổi khi value “filled”, nếu không trả default | `0`/`false` vẫn filled theo helper semantics; xem docs nếu null/empty có ý nghĩa domain |
| `value($value)` | Nếu đối số là Closure thì gọi và trả kết quả, nếu không trả nguyên value | Lazy default/config đơn giản; không nhầm với `Arr::get` |
| `with($value, $callback)` | Không callback thì trả value; có callback thì trả kết quả callback | Khác `tap`, nơi callback return bị bỏ |

### So sánh `tap`, `with` và `optional`

```php
$saved = tap(new Invoice($data), fn (Invoice $invoice) => $invoice->save());
$label = with($invoice, fn (Invoice $invoice) => $invoice->number);
$name = optional($user)->name;
```

`tap` giữ object đầu vào, `with` giữ kết quả callback, `optional` trả null khi receiver null. Đừng dùng chúng để giấu exception hoặc làm authorization; các helper này chỉ điều khiển cách biểu đạt code.

## 8. `Sleep`: chờ có thể kiểm thử

```php
use Illuminate\Support\Sleep;

$attempt = 0;
Sleep::for(100)->milliseconds()->while(fn () => $this->isStillPending(++$attempt));
```

`Sleep::for(...)->seconds()/milliseconds()/microseconds()` là wrapper cho sleep; `until()`, `while()`, `when()`, `unless()` và `then()` hỗ trợ polling có điều kiện. Chờ vẫn block process hiện tại, nên đặt deadline/attempt cap và tránh busy loop. `Sleep` còn được Laravel dùng trong retry helper.

Trong test, `Sleep::fake()` bỏ thời gian chờ thật; `assertSleptTimes`, `assertSequence`, `assertNeverSlept` kiểm tra backoff/polling. `Sleep::fake(syncWithCarbon: true)` đồng bộ clock với Carbon; nếu không, sleep giả không tự làm `now()` tiến lên.

## 9. `Timebox`: giảm timing signal trên nhánh nhạy cảm

`Illuminate\Support\Timebox` bảo đảm callback mất tối thiểu một khoảng microseconds nếu callback hoàn tất sớm; exception vẫn được ném lại sau khi hết khoảng đó:

```php
use Illuminate\Support\Timebox;

$result = (new Timebox)->call(function () use ($credentials) {
    return $this->verifyCredentials($credentials);
}, microseconds: 10_000);
```

Hữu ích khi các nhánh xác thực có thể tiết lộ khác biệt “user không tồn tại”/“password sai” qua thời gian. Chọn duration đủ dài cho nhánh bình thường; nếu callback tự chạy lâu hơn thì Timebox không rút ngắn nó. Đây không phải constant-time crypto guarantee, không thay password hashing/rate limiting và có thể tăng latency; đo trên runtime thật trước khi áp dụng rộng.

## 10. `defer()`: việc phụ sau khi gửi response

```php
use Illuminate\Support\Facades\Log;
use function Illuminate\Support\defer;

defer(fn () => Log::info('order.created', ['order_id' => $order->id]));
return response()->json($order, 201);
```

Laravel chạy closure sau khi response HTTP đã gửi; helper cũng hỗ trợ Artisan command và queued job. Mặc định closure chỉ chạy nếu response/command/job hoàn tất thành công, nên request 4xx/5xx sẽ bỏ qua; `->always()` đổi chính sách. Có thể đặt tên closure rồi hủy trước khi chạy bằng `defer()->forget('name')`. Với Swoole import tường minh `use function Illuminate\Support\defer;` để tránh trùng global function.

`defer()` giảm latency quan sát được nhưng vẫn là công việc trong vòng đời process hiện tại: không cung cấp durable delivery, retry, backpressure hay bảo đảm sống sót khi process bị kill. Dùng Queue/Outbox cho email, thanh toán, đồng bộ bắt buộc hoặc side effect cần phục hồi. Không defer thao tác cần hoàn tất trước khi trả response như quyết định authorization hay commit dữ liệu chính.

## 11. `Pipeline`: ghép các bước xử lý có thể tái sử dụng

```php
use Illuminate\Support\Facades\Pipeline;

$result = Pipeline::send($command)
    ->withinTransaction()
    ->through([
        NormalizeOrder::class,
        ReserveInventory::class,
        CreateOrder::class,
    ])
    ->thenReturn();
```

Mỗi pipe nhận payload và `$next`; gọi `$next($payload)` để tiếp tục, hoặc trả sớm để short-circuit. Class invokable được resolve qua container nên constructor injection vẫn dùng được. `thenReturn()` trả payload đã biến đổi; `then($callback)` cho phép đổi kiểu output. `withinTransaction()` gom các bước DB vào một transaction trên connection Laravel chọn, nhưng không rollback HTTP/email/file I/O hay transaction ở connection độc lập. Giữ các pipe có side effect ngoài DB ở sau commit hoặc chuyển thành job/outbox.

Chọn Pipeline khi có thứ tự bước có ý nghĩa và mỗi bước có trách nhiệm riêng; với vài phép biến đổi đơn giản, gọi method tường minh dễ đọc hơn. Tránh pipe phụ thuộc ngầm vào mutable global state hoặc sửa payload shape không được khai báo.

## 12. `Benchmark`: đo nhanh và so sánh có kiểm soát

```php
use Illuminate\Support\Benchmark;

[$count, $milliseconds] = Benchmark::value(fn () => User::query()->count());

Benchmark::dd([
    'aggregate' => fn () => User::query()->count(),
    'hydrate-all' => fn () => User::query()->get()->count(),
], iterations: 10);
```

`Benchmark::value()` trả `[giá trị callback, thời lượng millisecond]`; `Benchmark::dd()` in kết quả tiện cho chẩn đoán. Mặc định mỗi callback chạy một lần; truyền `iterations` để so sánh trung bình. Đây là công cụ đo nhanh trong cùng process, không phải benchmark production: warm cache, query data size, concurrency, JIT, I/O và thứ tự chạy có thể làm lệch kết quả. Đo trên dữ liệu đại diện, dùng nhiều lần và xác nhận bằng profiler/metrics trước khi tối ưu.

## 13. `Uri`: tạo và biến đổi URL theo kiểu fluent

```php
use Illuminate\Support\Uri;

$next = Uri::route('orders.index', ['status' => 'open'])
    ->withQueryIfMissing(['page' => 1])
    ->withoutQuery(['debug']);
```

`Uri::route()`, `signedRoute()`, `temporarySignedRoute()`, `action()` và `$request->uri()` tạo object URI; các method như `withQuery()`, `withQueryIfMissing()`, `replaceQuery()` và `withoutQuery()` phân biệt rõ merge, thêm khi thiếu, thay toàn bộ và xóa query. Signed URL vẫn chỉ ký theo contract của Laravel; không tự ký request body.

`Uri::of($externalInput)->redirect()` có thể tạo open redirect nếu host không được allowlist. Đừng coi parser là validator/SSRF defense; với outbound fetch, kiểm tra scheme/host/port/IP, DNS và redirect chain ở lớp network policy. Dùng route name thay URL hard-code khi URL nội bộ.

## Chọn nhanh

| Nhu cầu | Chọn |
| --- | --- |
| Đọc nested array/object với wildcard | `data_get` |
| Đọc/write cấu trúc array theo dot path | `Arr::*` |
| Phân biệt null với key vắng mặt | `Arr::has` rồi đọc value |
| Chỉ cần allowlist dữ liệu | `Arr::only` hoặc `$request->safe()->only()` |
| Kiểm tra input theo luật nghiệp vụ | Validator/Form Request, không chỉ `filled()` |
| Tạm fallback cho dependency lỗi | `rescue()` có policy/report rõ |
| Retry lỗi transient | `retry()` chỉ khi idempotent/deadline phù hợp |
| Chạy một lần trong request | `once()`; không dùng thay distributed cache/lock |
| Việc phụ sau response, mất được nếu process dừng | `defer()`; việc bắt buộc phải giao Queue/Outbox |
| Chuỗi bước có thứ tự, pipe dùng lại được | `Pipeline`; dùng `withinTransaction()` chỉ cho DB atomicity |
| So sánh nhanh các callback | `Benchmark`; kết quả không thay production profiling |
| Tạo/sửa URI nội bộ hoặc signed route | `Uri`; external redirect/fetch cần policy riêng |

## Nguồn chính thức

- [Helpers Laravel 13](https://laravel.com/docs/13.x/helpers)
- [Service Container Laravel 13](https://laravel.com/docs/13.x/container)
- [Service Providers Laravel 13](https://laravel.com/docs/13.x/providers)
- [Laravel 13 upgrade guide](https://laravel.com/docs/13.x/upgrade#container)
- [Request input presence và typed accessors](https://laravel.com/docs/13.x/requests#input-presence)
- [Laravel API: `Arr`](https://api.laravel.com/docs/13.x/Illuminate/Support/Arr.html)
