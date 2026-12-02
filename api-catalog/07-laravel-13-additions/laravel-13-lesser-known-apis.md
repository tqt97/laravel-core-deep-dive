# Các API Laravel 13 ít được chú ý

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; kết quả runtime phụ thuộc PHP, driver, cache store và topology triển khai.

> [!IMPORTANT]
> Trước khi dùng, đối chiếu `composer.lock`, middleware, database driver và package version. Bài phân biệt static evidence với runtime evidence chưa được kiểm chứng trong repo.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Resolve model và parse input trong Form Request](#resolve-model-va-parse-input-trong-form-request)
- [HTTP QUERY và Markdown negotiation](#http-query-va-markdown-negotiation)
- [JSON:API resources và discovery](#jsonapi-resources-va-discovery)
- [Cache TTL và scheduler coordination](#cache-ttl-va-scheduler-coordination)
- [Vitess OLAP](#vitess-olap)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract chính | Rủi ro cần kiểm soát |
| --- | --- | --- |
| `model()` | Resolve một identifier thành model hoặc `null` | Không phân biệt missing input với record ngoài tenant nếu chưa validate trước |
| `modelOrFail()` | Resolve model bắt buộc, fail khi không tìm thấy | Scope tenant phải nằm trong query trước khi exception được tạo |
| `models()` | Batch resolve thành Eloquent collection | Có thể partial; phải quyết định completeness và thứ tự |
| `integer()` | Parse input thành integer hoặc default | Không thay validation range, required hoặc authorization |
| `boolean()` | Parse input thành boolean hoặc default | Truthy input không phải lúc nào cũng là lựa chọn hợp lệ |
| `enum()` / `enums()` | Parse một enum hoặc danh sách enum | Khác single value/list và failure khi có phần tử sai |
| `uuid()` / `ulid()` | Parse identifier theo format | Không kiểm tra record tồn tại hoặc quyền truy cập |
| `Route::query()` | Route cho HTTP `QUERY` | Proxy, client, cache và CSRF stack có thể không hỗ trợ đồng nhất |
| `wantsMarkdown()` / `acceptsMarkdown()` | Đọc `Accept` cho `text/markdown` | Capability khác preferred representation; cần `Vary: Accept` |
| `response()->markdown()` | Response có media type Markdown | Không parse, render HTML hoặc sanitize Markdown |
| `make:resource --json-api` | Scaffold resource JSON:API | Tạo file không tự tạo route, policy hay include contract |
| `JsonApiResource` | Serialize resource object JSON:API | Attributes/relationships phải là public allowlist |
| `toResource()` / `toResourceCollection()` | Discovery/serialize model hoặc collection | Convention không ổn định và không tự chữa N+1 |
| `#[UseResource(...)]` | Khai báo resource discovery trên model | Explicit mapping vẫn cần khi một model có nhiều public representation |
| `maxRelationshipDepth()` | Giới hạn include graph | Không thay authorization, query budget hoặc policy |
| `Cache::touch()` | Gia hạn TTL value hiện hữu | Không tạo key khi miss; semantics phụ thuộc store |
| `alwaysOnOneServer()` | Default single-server cho scheduled tasks phía sau | Cần shared lock và identity ổn định |
| `withoutOverlapping()` | Ngăn cùng scheduled task chạy chồng | Lock expiry không phải exactly-once hoặc idempotency |
| `isVitess()` | Nhận diện connection Vitess | Capability check không phải health/execution-plan proof |
| `olap()` | Chạy callback dưới OLAP workload context | Không phải read-replica switch hay query optimizer |

## Resolve model và parse input trong Form Request

#### `model()`

```php
$project = $request->model(
    'project_id',
    Project::class,
    fn (Builder $query) => $query->where('tenant_id', $request->user()->tenant_id),
);

return $project
    ? response()->json(['id' => $project->getKey()])
    : response()->json(['data' => null]);
// Output: Project nếu identifier tồn tại trong tenant; null nếu lookup không resolve được.
```

**Bản chất.** `model()` lấy identifier từ input, dựng query cho class model và trả một model hoặc `null`. Closure đưa tenant scope hoặc điều kiện lookup vào cùng query. Đây là nullable lookup, không phải assertion rằng input bắt buộc tồn tại.

**Khi dùng.** Dùng cho filter tùy chọn, relation có thể vắng mặt hoặc endpoint muốn tự chọn response khi resource không tồn tại. Validate format trước nếu `project_id` phải là integer/UUID.

> [!WARNING]
> `null` có thể do thiếu input, identifier sai hoặc record nằm ngoài tenant. Nếu các trường hợp phải trả 422 và 404 khác nhau, hãy validate trước rồi dùng scope tenant trong resolver; đừng resolve toàn cục rồi mới kiểm tra tenant.

#### `modelOrFail()`

```php
$project = $request->modelOrFail(
    'project_id',
    Project::class,
    fn (Builder $query) => $query->where('tenant_id', $request->user()->tenant_id),
);

$this->authorize('view', $project);
// Output: Project hợp lệ; lookup không thành công ném ModelNotFoundException, thường được map thành HTTP 404.
```

**Bản chất.** `modelOrFail()` có pipeline lookup và scope như `model()`, nhưng biến miss thành exception. Nó giúp controller không phải mở nhánh `null` khi resource là bắt buộc.

**Khi dùng.** Dùng sau validation format và trước policy hoặc nghiệp vụ cần model chắc chắn tồn tại. Không dùng để thay validation: input sai kiểu mà cần HTTP 422 phải bị chặn ở Form Request.

> [!IMPORTANT]
> Đặt tenant constraint trong closure. Lookup model trước rồi mới kiểm tra tenant có thể làm lộ record ngoài tenant qua response, timing hoặc log.

#### `models()`

```php
$projects = $request->models(
    'project_ids',
    Project::class,
    fn (Builder $query) => $query->where('tenant_id', $request->user()->tenant_id),
);

$foundIds = $projects->modelKeys();
// Input [10, 12, 99], trong đó 99 ngoài tenant.
// Output: Eloquent Collection chứa model resolve được; không tự báo lỗi partial result.
```

**Bản chất.** `models()` là batch lookup cho nhiều identifier và trả collection model. Tập kết quả không mặc nhiên giữ thứ tự input và không phải phép assert mọi identifier đều tồn tại.

**Khi dùng.** Dùng cho bulk read hoặc command cần tải nhiều model cùng loại. Validate array, giới hạn kích thước, loại duplicate và định nghĩa rõ partial success trước khi gọi.

> [!NOTE]
> Nếu mọi ID bắt buộc, so sánh tập input với `modelKeys()` rồi trả lỗi cụ thể; nếu cần giữ thứ tự client, reorder theo input sau lookup. Policy vẫn phải áp dụng cho từng model hoặc tập model theo nghiệp vụ.

#### `integer()`

```php
$perPage = $request->integer('per_page', 20, strict: true);

// Input per_page="abc" với strict=true.
// Output: 20; chuỗi sai kiểu không được coi là integer hợp lệ.
```

**Bản chất.** `integer()` đọc input và trả integer đã parse hoặc default khi strict mode không chấp nhận giá trị. Nó chỉ xử lý kiểu tại request boundary, không chạy rule range, required, authorization hay business validation.

**Khi dùng.** Dùng để chuẩn hóa option tùy chọn trước khi truyền vào query/paginator. Dùng Validator/Form Request cho `per_page` phải nằm trong 1–100 hoặc field bắt buộc phải xuất hiện.

> [!WARNING]
> `integer()` không chống input xấu: `0`, số âm và giá trị quá lớn vẫn có thể là integer hợp lệ về mặt kiểu. Test riêng type error, boundary range và missing field.

#### `boolean()`

```php
$archived = $request->boolean('archived', default: false, strict: true);

// Input archived="unknown" với strict=true.
// Output: false; giá trị không hợp lệ không được coi là lựa chọn bật cờ.
```

**Bản chất.** `boolean()` chuẩn hóa input thành true/false theo các giá trị boolean mà accessor hỗ trợ, hoặc trả default. Nó không chứng minh field đã xuất hiện và không thay validation của domain.

**Khi dùng.** Dùng cho option như filter/toggle tùy chọn sau khi đã quyết định rõ semantics của missing, false và invalid. Với flag bắt buộc, dùng validation để phân biệt thiếu field với giá trị false.

> [!NOTE]
> Test riêng `false`, `0`, `off`, chuỗi không hợp lệ và missing input theo contract ứng dụng. Không dùng truthiness của PHP để thay semantics parse của accessor.

#### `enum()`

```php
$sort = $request->enum('sort', SortOrder::class, SortOrder::Newest);

// Input sort="oldest".
// Output: một SortOrder enum; giá trị không thuộc enum dùng default đã khai báo.
```

**Bản chất.** `enum()` parse một input thành một case của backed enum và có thể trả default khi không resolve được. Nó không kiểm tra quyền, trạng thái nghiệp vụ hoặc record liên quan.

**Khi dùng.** Dùng cho một lựa chọn hữu hạn như sort direction hoặc workflow mode. Nếu giá trị bắt buộc phải hợp lệ, validate trước hoặc reject default để không biến input sai thành hành vi mặc định.

> [!WARNING]
> Khi kiểm tra, enum case hợp lệ tạo đúng case; input sai, missing và default phải có outcome được phân biệt. Không dùng default để che lỗi client ở endpoint yêu cầu lựa chọn bắt buộc.

#### `enums()`

```php
$statuses = $request->enums('status', OrderStatus::class, default: []);

// Input status=["paid", "pending"];
// Output: danh sách OrderStatus đã parse; một phần tử sai phải theo policy reject/partial rõ ràng.
```

**Bản chất.** `enums()` parse một danh sách input thành nhiều enum case. Đây là list boundary nên cần kiểm soát kiểu array, số phần tử, duplicate và semantics khi một phần tử không hợp lệ.

**Khi dùng.** Dùng cho filter nhiều trạng thái hoặc bulk command có allowlist enum. Không dùng default `[]` nếu thiếu hoặc sai input phải trả validation error.

> [!NOTE]
> Test list rỗng, duplicate, phần tử malformed và input không phải array. Với filter public, nên reject toàn bộ request bằng lỗi validation khi một phần tử sai; không âm thầm bỏ phần tử lỗi vì caller sẽ tưởng mọi trạng thái đã được áp dụng.

#### `uuid()`

```php
$requestId = $request->uuid('request_id');

// Input request_id="not-a-uuid".
// Output: null/default theo accessor; parse thành công vẫn không cấp quyền truy cập resource.
```

**Bản chất.** `uuid()` parse input theo định dạng UUID và trả value đã chuẩn hóa hoặc fallback. Nó chỉ xác nhận shape/format ở request boundary, không kiểm tra UUID có tồn tại hay thuộc tenant nào.

**Khi dùng.** Dùng khi downstream cần UUID object/string có contract rõ. Kết hợp validation và tenant-scoped lookup trước khi dùng làm khóa resource.

> [!WARNING]
> UUID hợp lệ nhưng không thuộc tenant vẫn phải bị reject ở lookup/authorization. Không coi parse thành công là bằng chứng resource tồn tại hoặc caller có quyền.

#### `ulid()`

```php
$jobId = $request->ulid('job_id');

// Input job_id có format ULID hợp lệ.
// Output: ULID đã parse; thứ tự/độ tồn tại của job vẫn do storage và policy quyết định.
```

**Bản chất.** `ulid()` parse identifier theo format ULID, tách validation shape khỏi việc resolve model. Đặc tính sortable của ULID không tự tạo ordering query đúng hoặc authorization.

**Khi dùng.** Dùng cho public identifier hoặc job/resource key khi domain đã chọn ULID. Luôn áp dụng lookup có scope và kiểm tra quyền sau parse.

> [!NOTE]
> Test malformed value, casing/normalization theo contract và ULID hợp lệ nhưng không tồn tại. Không dùng tính sortable của ULID thay cho `ORDER BY` hoặc consistency policy.

## HTTP QUERY và Markdown negotiation

#### `Route::query()`

```php
Route::query('/catalog/search', SearchCatalogController::class)
    ->middleware(['auth', 'throttle:search']);

// Output: HTTP QUERY /catalog/search được dispatch; GET cùng URI không match route này.
```

**Bản chất.** `Route::query()` đăng ký route cho HTTP method `QUERY`, hữu ích khi tiêu chí đọc cần truyền trong request body. Nó không biến request thành POST và không tự thay đổi auth, throttle, CSRF hay authorization.

**Khi dùng.** Chỉ dùng khi gateway, proxy, client SDK, OpenAPI tooling và observability hiểu method này. Với public API cần tương thích rộng, GET query string hoặc POST search body thường ít rủi ro hơn.

> [!WARNING]
> `Route::any()` hoặc route fallback có thể bắt `QUERY` trước route chuyên biệt. Test qua HTTP client và gateway thật, đồng thời kiểm tra web middleware; đừng chỉ assert router unit test.

#### `wantsMarkdown()`

```php
$response = $request->wantsMarkdown()
    ? response()->markdown($article->markdown, headers: ['Vary' => 'Accept'])
    : response()->view('articles.show', ['article' => $article]);

// Accept: text/markdown, text/html => Output: Content-Type text/markdown.
// Accept: text/html => Output: fallback Content-Type text/html.
```

**Bản chất.** `wantsMarkdown()` đọc thứ tự ưu tiên trong `Accept` và trả `true` khi Markdown là representation được ưu tiên. Nó không parse Markdown, không kiểm tra quyền và không quyết định client render an toàn.

**Khi dùng.** Dùng để chọn representation chính khi endpoint công bố Markdown cùng fallback HTML/JSON. Response thay đổi theo `Accept` phải có `Vary: Accept` nếu đi qua shared cache.

> [!NOTE]
> Khi kiểm tra, phải kiểm tra cả `Content-Type` lẫn body với header có nhiều media type/q-value. `wantsMarkdown() === true` chỉ có ý nghĩa sau khi authorization đã pass.

#### `acceptsMarkdown()`

```php
if ($request->acceptsMarkdown() && $article->hasMarkdownExport()) {
    return response()->markdown($article->markdown, headers: ['Vary' => 'Accept']);
}

return response()->json(['message' => 'Markdown representation is unavailable']);
// Output: true chỉ nghĩa là client chấp nhận text/markdown; không nghĩa Markdown là format ưu tiên.
```

**Bản chất.** `acceptsMarkdown()` kiểm tra capability của client trong `Accept`; khác `wantsMarkdown()`, nó không trả lời format nào được ưu tiên nhất. Đây là negotiation input, không phải permission.

**Khi dùng.** Dùng khi Markdown là capability phụ, ví dụ export hoặc link download, và server còn quyết định schema/fallback theo policy. Nếu cần chọn một representation theo q-value, chọn `wantsMarkdown()`.

> [!WARNING]
> Với `Accept: text/html, text/markdown;q=0.5`, `acceptsMarkdown()` có thể true nhưng không nên được chọn Markdown làm format chính. Đây là negative case bắt buộc trong test negotiation.

#### `response()->markdown()`

```php
return response()->markdown(
    content: $article->markdown,
    status: 200,
    headers: ['Vary' => 'Accept'],
);
// Output: HTTP 200 với Content-Type text/markdown; charset=UTF-8 và body là chuỗi Markdown.
```

**Bản chất.** Response factory đóng gói Markdown với status và headers tùy chọn. Nó không chuyển Markdown thành HTML, không escape link/image và không sanitize HTML có thể được nhúng.

**Khi dùng.** Dùng khi contract public công bố media type `text/markdown`. Không dùng nó như security boundary cho nội dung người dùng; bước render sang HTML phải có sanitizer phù hợp.

> [!IMPORTANT]
> Test phải kiểm tra `Content-Type`, status và cache variation. Nếu Markdown do user authoring, sanitize ở renderer/consumer boundary; negotiation không thay thế CSP, escaping hoặc authorization.

## JSON:API resources và discovery

#### `make:resource --json-api`

```shell
php artisan make:resource PostResource --json-api
# Output: tạo scaffold resource JSON:API theo namespace/convention của ứng dụng.
```

**Bản chất.** Flag chọn scaffold JSON:API thay vì resource JSON thông thường. Đây là generator lúc development; nó không tự đăng ký route, policy, filter, include hoặc authorization.

**Khi dùng.** Dùng khi project đã chọn JSON:API document contract và muốn resource mới bắt đầu từ đúng base class. Sau khi generate vẫn phải review type, id, attributes, relationships và versioning.

> [!NOTE]
> Assertion có giá trị là file generated kế thừa đúng base class và response runtime có media type/schema JSON:API. Artisan exit code 0 chỉ chứng minh scaffold được tạo.

#### `JsonApiResource`

```php
final class PostResource extends JsonApiResource
{
    public $attributes = ['title', 'created_at'];

    public $relationships = [
        'author' => UserResource::class,
    ];
}
// Output: resource object chỉ công khai attributes/relationships được khai báo.
```

**Bản chất.** `JsonApiResource` là representation layer biến model thành resource object JSON:API. `attributes` và `relationships` là public allowlist; chúng không tự query authorization hoặc policy.

**Khi dùng.** Dùng khi client cần `type`, `id`, attributes và relationship theo JSON:API thay vì mảng model tự do. Tách resource khỏi model để schema public không tự đổi khi database thêm cột.

> [!WARNING]
> `include=author,comments` phải qua allowlist, authorization và eager loading. Relationship không kiểm soát có thể gây N+1, payload phình hoặc lộ dữ liệu; resource không tự authorize field.

#### `toResource()`

```php
$resource = $post->toResource(PostResource::class);
// Output: PostResource gắn với một Post; resource object chỉ được serialize khi response được gửi.
```

**Bản chất.** `toResource()` tạo resource cho một model. Class có thể truyền tường minh hoặc discovery theo convention/metadata như `#[UseResource]`; method không tự eager-load quan hệ và không tự authorize model.

**Khi dùng.** Dùng cho single-resource response với mapping model → representation tập trung. Truyền class tường minh ở public boundary nếu một model có nhiều schema hoặc convention không ổn định.

> [!NOTE]
> Test nên assert resource class và field allowlist, sau đó mới assert JSON. Discovery đúng tên không chứng minh policy đã chạy; authorize model trước khi serialize.

#### `#[UseResource(...)]`

```php
#[UseResource(PostResource::class)]
final class Post extends Model
{
    // Model luôn discover được resource mặc định khi gọi toResource().
}

$resource = $post->toResource();
// Output: discovery chọn PostResource theo mapping attribute; không cần truyền class tại call site.
```

**Bản chất.** `#[UseResource(...)]` gắn mapping model → resource vào metadata của model để `toResource()`/discovery có thể chọn resource mặc định. Attribute này quyết định representation mapping, không authorize model, eager-load relationship hoặc kiểm soát field public.

**Khi dùng.** Dùng khi một model có một representation mặc định ổn định trên toàn application. Nếu cùng model phục vụ admin, public API và internal export với schema khác nhau, truyền resource class tường minh thay vì để discovery che khuất quyết định tại endpoint.

> [!WARNING]
> Khi kiểm tra, mapping attribute phải chọn đúng resource và endpoint vẫn giữ allowlist/authorization riêng; refactor namespace hoặc đổi mapping là thay đổi response contract. Không serialize relationship chỉ vì resource đã được discover thành công.

#### `toResourceCollection()`

```php
$resources = Post::query()
    ->latest()
    ->paginate()
    ->toResourceCollection(PostResource::class);
// Output: resource collection giữ items của paginator và metadata/links phân trang.
```

**Bản chất.** `toResourceCollection()` serialize collection hoặc paginator bằng resource class. Nó giữ semantics collection; không nên thay bằng map thủ công nếu endpoint cần pagination links/meta.

**Khi dùng.** Dùng cho list response có representation contract thống nhất. Eager-load relation trước khi serialize và giới hạn include theo request; resource collection không chữa N+1.

> [!WARNING]
> Đo query count và payload khi list nhiều item. Pagination không tạo snapshot nhất quán giữa các query; endpoint vẫn cần ordering/cursor phù hợp khi dữ liệu thay đổi.

#### `JsonApiResource::maxRelationshipDepth()`

```php
JsonApiResource::maxRelationshipDepth(3);
// Output: include relationship sâu hơn 3 cấp bị từ chối theo depth policy.
```

**Bản chất.** API đặt trần traversal cho relationship include lồng nhau. Đây là guard cho graph depth và payload/query budget, không phải query timeout hay authorization.

**Khi dùng.** Đặt giới hạn theo payload budget và graph domain trước khi mở include cho client. Parse, allowlist, authorize và eager-load relationship sau khi biết include hợp lệ.

> [!IMPORTANT]
> Negative case phải gửi include vượt depth và relationship không allowlist. Expected result là lỗi contract rõ ràng, không âm thầm serialize toàn graph; depth limit không thay policy hoặc giới hạn số record.

## Cache TTL và scheduler coordination

#### `Cache::touch()`

```php
$refreshed = Cache::touch('report:42', now()->addMinutes(10));

if (! $refreshed) {
    // Key không tồn tại hoặc store không gia hạn được TTL.
}
// Output: true khi entry hiện hữu được gia hạn; false khi không thể touch.
```

**Bản chất.** `touch()` gia hạn expiration nhưng giữ nguyên value, nhận TTL dạng giây, `DateInterval` hoặc `DateTimeInterface` tùy contract. Khác `get()` + `put()`, payload không phải đi qua application; khác `remember()`, miss không làm callback tính lại value.

**Khi dùng.** Dùng cho lease-like cache hoặc session hint cần kéo dài khi còn hoạt động. Cache không phải source of truth; cần behavior khi `false`, store timeout hoặc key bị eviction.

> [!WARNING]
> Integration test phải chứng minh ba case trên driver production: key tồn tại thì value không đổi và expiry được kéo dài, key thiếu/đã hết hạn không bị tạo lại, còn store không hỗ trợ phải trả failure theo contract. Fake trả `true` không chứng minh TTL thật đã được cập nhật.

#### `Schedule::alwaysOnOneServer()`

```php
Schedule::alwaysOnOneServer();

Schedule::command('billing:reconcile')->everyFiveMinutes();
// Output: task đủ điều kiện định nghĩa sau đó mặc định dùng single-server lock.
```

**Bản chất.** `alwaysOnOneServer()` đặt default để scheduled task chạy trên một node trong cluster scheduler. Việc chọn node dựa vào shared lock store và identity event; nó không biến task thành exactly-once.

**Khi dùng.** Dùng khi nhiều scheduler node cùng tick và task không nên được mỗi node dispatch một lần. Gọi trước các task cần default; bảo đảm lock store dùng chung và identity ổn định.

> [!IMPORTANT]
> Nếu lock store không shared, mỗi node có thể tưởng mình là node duy nhất. Task vẫn phải idempotent vì process có thể chết sau side effect nhưng trước khi lock state được quan sát đầy đủ.

#### `withoutOverlapping()`

```php
Schedule::command('reports:build')
    ->everyMinute()
    ->withoutOverlapping(10);
// Output: lần chạy mới bị bỏ qua khi lock của task còn hiệu lực; TTL lock tối đa 10 phút.
```

**Bản chất.** `withoutOverlapping()` tạo mutex cho cùng scheduled event, ngăn lần chạy mới bắt đầu khi lần trước còn lock. Tham số phút là thời gian lock tối đa, không phải timeout để process hiện tại bị kill.

**Khi dùng.** Dùng khi cùng command không thể chạy song song do tranh chấp tài nguyên hoặc side effect. Chọn TTL lớn hơn runtime bình thường nhưng có recovery cho job chết; kết hợp idempotency và unique business key.

> [!WARNING]
> TTL quá ngắn cho phép overlap khi task vẫn chạy; TTL quá dài có thể block task sau crash. API không bảo đảm retry, delivery hay exactly-once, và không thay `alwaysOnOneServer()` trong cluster.

## Vitess OLAP

#### `Connection::isVitess()`

```php
$usesVitess = DB::connection('mysql')->isVitess();
// Output: bool cho biết connection nhận diện được topology/driver Vitess.
```

**Bản chất.** `isVitess()` là capability check trên connection. Nó không phải health check, không chứng minh query dùng replica nào và không đo execution plan.

**Khi dùng.** Dùng để chọn nhánh hỗ trợ riêng cho Vitess như `olap()` hoặc guard feature theo topology. Không dùng bool này để suy luận query luôn nhanh, consistent hoặc rẻ.

> [!NOTE]
> Test cần connection/driver mục tiêu và assert behavior của nhánh Vitess. Mock trả `true` chỉ kiểm tra branch; không chứng minh routing, transaction semantics hay schema compatibility.

#### `Connection::olap()`

```php
$totals = DB::connection('mysql')->olap(
    fn ($connection) => $connection->table('orders')
        ->selectRaw('customer_id, SUM(total) AS total')
        ->groupBy('customer_id')
        ->get(),
);
// Output: collection aggregate; workload context được khôi phục sau callback, kể cả khi callback throw.
```

**Bản chất.** `olap()` chạy callback dưới OLAP workload context của connection hỗ trợ Vitess/PlanetScale rồi khôi phục context OLTP. Callback vẫn trả dữ liệu theo query builder; API không tự rewrite SQL hoặc tối ưu aggregate.

**Khi dùng.** Dùng cho báo cáo/aggregate thực sự cần semantics OLAP của topology. Tách khỏi request latency-sensitive khi có thể, giới hạn scan và đo execution plan trên topology production.

> [!IMPORTANT]
> `olap()` không phải read-replica switch. Verify engine hỗ trợ, transaction/read-after-write expectation và chi phí scan; trên connection không hỗ trợ, behavior phải được kiểm tra thay vì suy luận từ sample.

## Flow tham khảo

```php
$data = $request->validate([
    'project_id' => ['required', 'integer'],
]);

$project = $request->modelOrFail(
    'project_id',
    Project::class,
    fn (Builder $query) => $query->where('tenant_id', $request->user()->tenant_id),
);

$this->authorize('view', $project);

return $request->wantsMarkdown()
    ? response()->markdown($project->description, headers: ['Vary' => 'Accept'])
    : response()->json(['data' => $project->toResource(ProjectResource::class)]);
// Output: input sai kiểu -> 422; thiếu/ngoài tenant -> 404; bị cấm -> 403;
// input hợp lệ -> representation phù hợp với Accept sau authorization.
```

Flow này tách validation, tenant-scoped lookup, authorization và representation. Không API nào trong chuỗi tự cấp guarantee cho boundary còn lại.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API còn lại |
| --- | --- | --- |
| Relation tùy chọn | `model()` | `modelOrFail()` tạo 404 dù nghiệp vụ muốn fallback |
| Resource bắt buộc | `modelOrFail()` | `model()` buộc caller tự xử lý `null` |
| Tải nhiều ID | `models()` | Single resolver không diễn đạt partial/completeness của batch |
| Cần parse primitive | `integer()`/`boolean()` | Cast không thay validation range hoặc required |
| Markdown là format ưu tiên | `wantsMarkdown()` | `acceptsMarkdown()` chỉ nói client có capability |
| Markdown là capability phụ | `acceptsMarkdown()` | `wantsMarkdown()` có thể chọn sai khi format khác có q-value cao hơn |
| Chỉ gia hạn cache value | `Cache::touch()` | `get()` + `put()` tạo payload round-trip và race window |
| Nhiều scheduler node | `alwaysOnOneServer()` | `withoutOverlapping()` chỉ bảo vệ một event khỏi chạy chồng |
| Một event không được overlap | `withoutOverlapping()` | Single-server default không ngăn cùng event chạy lại |
| Single model representation | `toResource()` | Collection API giữ semantics list/pagination |
| List/paginator representation | `toResourceCollection()` | `toResource()` không diễn đạt collection metadata |
| Kiểm tra topology | `isVitess()` | Không dùng `olap()` chỉ để hỏi connection có phải Vitess |
| Chạy aggregate theo workload | `olap()` | `isVitess()` không thay đổi workload context |

## Giới hạn bằng chứng

- **Static evidence:** nội dung và ví dụ được đối chiếu với contract/tài liệu Laravel 13 và các bài liên quan trong repo.
- **Chưa có runtime evidence:** ví dụ chưa chạy trong ứng dụng của repo; chưa chứng minh behavior trên PHP patch version, cache driver production, scheduler cluster, gateway QUERY hoặc Vitess/PlanetScale topology.
- **Khi tích hợp:** viết integration test cho status/header, exception mapping, tenant boundary, query count, TTL thực tế, distributed lock và execution plan trước khi dùng production.

## Tham khảo

- [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)
- [Requests](https://laravel.com/docs/13.x/requests)
- [Routing](https://laravel.com/docs/13.x/routing)
- [CSRF protection](https://laravel.com/docs/13.x/csrf)
- [Responses](https://laravel.com/docs/13.x/responses)
- [JSON:API Resources](https://laravel.com/docs/13.x/eloquent-resources)
- [Cache](https://laravel.com/docs/13.x/cache)
- [Database: Vitess OLAP](https://laravel.com/docs/13.x/database#running-analytical-queries-on-vitess)
- [Task Scheduling](https://laravel.com/docs/13.x/scheduling)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
