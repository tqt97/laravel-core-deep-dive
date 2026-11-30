# Các API Laravel hữu ích ngoài CRUD cơ bản

API thuộc nhiều object khác nhau. Trước khi dùng, kiểm tra loại object nhận được và tài liệu của Laravel version dự án.

> Tham chiếu Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · API/additions có thể không tồn tại trên Laravel 12; quick reference chưa chạy trên runtime của repo.

Đây là trang quick reference. Tra bài theo nhóm để xem semantics/giới hạn đầy đủ: [Eloquent query/write](01-eloquent-database/eloquent-query-and-write.md) · [Eloquent relationships/state](01-eloquent-database/eloquent-relationships-and-state.md) · [Eloquent casts/scopes/hooks](01-eloquent-database/eloquent-casts-scopes-and-hooks.md) · [Collection/streaming](01-eloquent-database/collections-and-streaming.md) · [Validation/Request](02-http-security/validation-and-requests.md) · [HTTP Client/Response](02-http-security/http-client-and-responses.md) · [HTTP state](11-http-state-and-responses/sessions-cookies-redirects-urls.md) · [Authorization/routing](02-http-security/authorization-and-routing.md) · [Authentication/Session/Crypto](02-http-security/authentication-session-and-crypto.md) · [API tokens/JWT/Passport](02-http-security/api-authentication-tokens-jwt-and-passport.md) · [CSRF/CORS/browser boundaries](02-http-security/csrf-cors-and-browser-boundaries.md) · [Security headers/CSP](02-http-security/security-headers-and-csp.md) · [Redis/cache/rate limiting](12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md) · [Socialite/OAuth](06-first-party-packages/socialite-oauth.md) · [Cashier/billing](06-first-party-packages/cashier-billing.md) · [Pulse/Telescope](06-first-party-packages/pulse-and-telescope.md) · [Reverb](06-first-party-packages/reverb-websocket-operations.md) · [MongoDB](06-first-party-packages/mongodb-laravel-integration.md) · [Laravel Boost](06-first-party-packages/laravel-boost-agent-workflows.md) · [Package Development](06-first-party-packages/package-development.md) · [Macros/contracts/Prompts](13-frontend-and-extensibility/package-macros-contracts-and-prompts.md) · [Octane/Horizon](05-runtime-operations/octane-and-horizon.md) · [Queue/cache](03-queues-events/queues-and-cache.md) · [Events/Notifications/Mail](03-queues-events/events-notifications-mail.md) · [Pagination](01-eloquent-database/pagination-and-query-navigation.md) · [Artisan/testing/concurrency](05-runtime-operations/artisan-testing-and-concurrency.md) · [Context/Process/Scheduling](05-runtime-operations/context-processes-scheduling.md) · [Broadcasting/realtime](03-queues-events/broadcasting-and-realtime.md) · [Configuration/logging](05-runtime-operations/configuration-logging-and-diagnostics.md) · [Localization/string APIs](04-content-presentation/localization-and-string-apis.md) · [Views/Blade/components](04-content-presentation/views-blade-and-components.md) · [Exception reporting/rendering](02-http-security/exception-reporting-and-rendering.md) · [Schema/migrations](01-eloquent-database/schema-migrations-and-database-introspection.md) · [Image manipulation](04-content-presentation/image-manipulation.md) · [Laravel AI SDK](06-first-party-packages/laravel-ai-sdk.md) · [Precognition/Pennant/Scout/Sanctum](06-first-party-packages/precognition-pennant-scout-sanctum.md) · [Laravel 13 APIs ít được chú ý](07-laravel-13-additions/laravel-13-lesser-known-apis.md) · [Resource/Filesystem/DB diagnostics](01-eloquent-database/resources-filesystem-and-db-observability.md) · [Container/providers](08-core-runtime-apis/container-providers-and-resolution.md) · [Helpers/Arr](08-core-runtime-apis/helpers-arr-and-data-access.md).

## Collection

| API | Dùng khi | Lưu ý |
| --- | --- | --- |
| `firstOrFail()` | Collection phải chứa phần tử phù hợp | Không truy vấn DB; exception thuộc collection semantics |
| `sole()` | Collection cần đúng một phần tử khớp | Không bảo vệ uniqueness trong database |
| `partition()` | Chia collection thành hai nhóm theo điều kiện | Trả hai collection; tiện thay vòng lặp + mảng thủ công |
| `keyBy()` | Lập map theo một key | Key trùng có thể ghi đè phần tử trước |
| `mapWithKeys()` | Biến đổi item thành cặp key-value | Hữu ích khi tạo lookup map |
| `lazy()` / `lazyById()` | Xử lý tập dữ liệu lớn theo chunk/lazy stream | Chọn đúng chiến lược khi dữ liệu bị cập nhật trong lúc quét |
| `chunkBy($key)` (Laravel 13) | Chia Collection/LazyCollection thành nhóm giá trị liền kề | Khác `groupBy`: key lặp lại sau nhóm khác tạo chunk mới; không thay SQL aggregate |

## Validation

- `validated()` / `safe()`: chỉ lấy dữ liệu đã qua validation thay vì dùng toàn bộ `$request->all()`.
- `Rule::when(...)`, `Rule::unique(...)->ignore(...)`: biểu đạt rule phức tạp có điều kiện; không bỏ qua authorization và database constraints.
- Với `multiple_of` hoặc `gt/gte/lt/lte` so sánh field numeric, đặt `bail` + bounds trước rule so sánh và dùng Laravel đã vá (`13.44.1` / `12.74.0`); exponent scientific notation cực lớn từng có thể gây CPU/memory exhaustion. Xem [validation note](02-http-security/validation-and-requests.md).
- `after()` validation hook (nếu phù hợp version): kiểm tra điều kiện liên trường; lỗi nghiệp vụ có thể thuộc domain/service hơn là rule validator.
- `exclude*` loại field khỏi payload validated; `prohibited*` từ chối payload có field trong ngữ cảnh cấm. `prepareForValidation()` chỉ canonicalize theo semantics domain, không authorize input.
- `File::types([...])->max('10mb')` xác thực MIME từ nội dung và size; vẫn sinh filename phía server, giữ storage private phù hợp, và chỉ cho SVG qua sanitize policy.
- `input()` có thể gồm payload và query; dùng `query()`/`post()` khi endpoint contract yêu cầu một nguồn cụ thể. Với signed URL, body không được ký nên đọc giá trị bảo vệ bằng `query()`.

## HTTP và response

- `$request->boolean('enabled')`: parse giá trị boolean theo helper framework thay vì cast chuỗi theo truthiness của PHP.
- `Http::pool()` gom kết quả concurrent; `Http::batch()` thêm progress/failure/completion callbacks và concurrency cap. Cả hai không atomic/durable; xem [HTTP Client](02-http-security/http-client-and-responses.md).
- `Http::withUrlParameters()` mở rộng URI template và `withQueryParameters()` thêm query; `Http::macro()`/global middleware chuẩn hóa integration. Chỉ dùng host tin cậy, tránh credential/tenant mutable ở global scope; xem [HTTP Client](02-http-security/http-client-and-responses.md).
- `Http::sequence()` + `Http::recorded()` mô phỏng retry và kiểm tra từng request/response pair; assert số lần gọi, đừng để `whenEmpty()` che retry thừa. Xem [HTTP Client](02-http-security/http-client-and-responses.md).
- Outbound URL không tin cậy cần kiểm tra redirect chain; host đầu tiên allowlist không ngăn `Location` chuyển tới mạng nội bộ. Streaming response lỗi sau khi gửi byte không thể đổi thành JSON error mới.
- `$request->query()` / `input()` / `only()`: lấy đúng vùng input cần dùng.
- `abort_if()` / `abort_unless()`: chuyển điều kiện HTTP rõ ràng thành HTTP exception; tránh lạm dụng trong domain layer.
- `response()->json()`, `download()`, `streamDownload()`: chọn response theo payload và kích thước; stream tránh giữ toàn bộ output lớn trong memory.
- `session()->regenerate()` sau authentication và `invalidate()` khi logout: đổi/hủy session state; test cả session ID, cookie flags và intended redirect. Xem [HTTP state](11-http-state-and-responses/sessions-cookies-redirects-urls.md).
- `response()->streamDownload()` cho export lớn; thêm `ETag`/`Last-Modified` chỉ khi cache scope và representation đã rõ. `304` không thay authorization. Xem [response/streaming](11-http-state-and-responses/responses-streaming-and-conditional-requests.md).

## Authorization

- `$this->authorize(...)` / `Gate::authorize(...)`: fail sớm khi không được phép; authorization phải gắn với user/resource/operation.
- Policy `before()` có thể tạo quyền rộng; review cẩn thận để không vô tình bỏ qua policy.
- `password.confirm` yêu cầu recent password cho thao tác nhạy cảm; `Route::withTrashed()` chỉ bật binding row soft-deleted, vẫn phải authorize `restore`.
- Nested `{parent}/{child}` có thể ép child thuộc parent bằng `scopeBindings()`; login/reset limiter chỉ tin IP khi proxy biên ghi đè forwarded headers.
- Laravel 13 `PreventRequestForgery` kiểm tra `Sec-Fetch-Site` rồi mặc định fallback CSRF token; CORS chỉ kiểm soát browser đọc response. Với Sanctum SPA, rà stateful domains, credentials, `XSRF-TOKEN`, cookie scope và allowlist origin. Xem [bài CSRF/CORS](02-http-security/csrf-cors-and-browser-boundaries.md).
- Laravel Vite `Vite::useCspNonce()`/`cspNonce()` hỗ trợ nonce CSP cho thẻ Vite; triển khai report-only trước, kiểm soát cache per-response và không bật HSTS `includeSubDomains` trước khi kiểm kê host. Xem [security headers/CSP](02-http-security/security-headers-and-csp.md).
- Webhook: verify provider signature trên raw body, unique inbox key cho delivery ID, ACK duplicate an toàn và có recovery cho inbox chưa dispatch/xử lý; CSRF exemption chỉ bỏ CSRF. Xem [CSRF/CORS và webhook](02-http-security/csrf-cors-and-browser-boundaries.md).
- Sanctum PAT lưu hash, cấp abilities tối thiểu và revoke theo relationship của user; Passport dùng OAuth2 clients/grants/scopes và cần revoke cả access/refresh token; JWT cần verify algorithm, `iss`/`aud`/expiry và thiết kế revoke/key rotation. Xem [API auth/token/JWT](02-http-security/api-authentication-tokens-jwt-and-passport.md).
- API bearer quota nên kết hợp principal/client/token record và IP theo rủi ro; không dùng raw token làm cache key và không nhầm abilities với tốc độ quota. Xem [Rate limiter HTTP](02-http-security/authorization-and-routing.md#rate-limiter-http).
- Fortify TOTP nên xác nhận mã trước khi bật; Fortify passkeys cần Relying Party ID/origin allowlist đúng và `user_handle_secret` ổn định. Throttle challenge, xác nhận password khi đổi factor và xử lý recovery codes như credential. Xem [Authentication/Session](02-http-security/authentication-session-and-crypto.md).
- `cache.headers:...;etag` phù hợp response công khai; không bật shared `public` cache cho nội dung theo user/token. Download cần filename ASCII và đường dẫn server-side đã authorize. Xem [HTTP Client/Response](02-http-security/http-client-and-responses.md).

## Queue, event và cache

- `PendingDispatch::afterResponse()` / `afterCommit()`: chọn thời điểm gửi job theo yêu cầu; không xem dispatch là đảm bảo xử lý exactly-once.
- `ShouldBeUnique` / unique job lock: giảm enqueue trùng trong phạm vi cấu hình; không thay idempotency ở handler.
- Căn `queue:work --timeout` thấp hơn `retry_after`/broker visibility timeout; queue ưu tiên `--queue=high,default` có thể làm queue sau đói. Dùng `queue:monitor` + alert và prune `job_batches` theo retention.
- Laravel 13 đổi `QueueBusy::$connectionName` và `JobAttempted::$exception`; listener/telemetry cần cập nhật. Custom queue drivers phải hỗ trợ các method inspection mới.
- `WithoutOverlapping::shared()` chia sẻ lock giữa nhiều class job; `dontRelease()` chỉ phù hợp khi job overlap có thể bỏ; `expireAfter()` cần dài hơn thời gian chạy để tránh overlap sau khi lease hết.
- `SerializesModels` hydrate lại model lúc worker chạy; relation load lại đầy đủ và mất constraints cũ, nên dùng `withoutRelations()`/reconstrain và re-check tenant/quyền. `#[DeleteWhenMissingModels]` âm thầm bỏ job missing model, chỉ dùng khi bỏ việc là hợp lệ. SQS overflow cache phải dùng store bền/chia sẻ; FIFO `onGroup()` tuần tự trong group nhưng consumer vẫn cần idempotency.
- `Cache::remember()`: cache read-through đơn giản; cần thiết kế TTL, invalidation và behavior khi closure fail.
- `RateLimiter::attempt()` / `tooManyAttempts()` / `availableIn()`: quota theo key ổn định; trả `429`/`Retry-After`, tránh check-then-increment rời rạc trong race. Xem [Redis/cache/rate limiting](12-redis-cache-rate-limiting/redis-cache-locks-and-rate-limiting.md).
- `Cache::lock()` có TTL/owner token; phù hợp coordination, không thay unique constraint, transaction hay fencing. Redis/Array/fake có semantics khác nhau khi concurrency.
- `Cache::memo()`: memoize cache hits trong cùng request/job; không chia sẻ giá trị giữa các execution scope.
- `Cache::lock()`: distributed coordination có lease; cân nhắc timeout, ownership token và fencing khi correctness quan trọng.
- `Event::defer()`: hoãn listener tới cuối closure khi tạo nhiều model liên quan; không thay `DB::transaction()`.
- Notification `viaConnections()` / `viaQueues()` phân luồng theo channel; `shouldSend()` re-check trạng thái khi worker chạy nhưng không tự chống duplicate delivery.
- Laravel 13 có `Mail::assertSentOnce()`/`assertQueuedOnce()` và `Notification::assertSentToOnce()`/`assertSentOnDemandOnce()`; assertion một lần chỉ kiểm tra fake/orchestration, không chứng minh provider delivery.
- Laravel Echo có Mercure connector dựa trên `EventSource`; Mercure publish đồng bộ mặc định, `MERCURE_ASYNC=true` mới queue publish. Event stream reconnect không thay durable queue/replay.
- Queued listener có `ShouldQueueAfterCommit`, retry/backoff/max exceptions; `queueable()` closure có `catch()`. `NotificationSending` có thể veto; `NotificationSent`/`afterSending()` ghi telemetry nhưng không chứng minh inbox đã nhận.
- Sanctum SPA private/presence broadcast cần auth route do `withBroadcasting(..., ['middleware' => ['api', 'auth:sanctum']])` đăng ký; nếu thêm prefix `api`, cập nhật Echo `authEndpoint` thành `/api/broadcasting/auth`, đồng thời giữ cookie/CSRF và channel policy đúng.
- `broadcast()->toOthers()` cần event `InteractsWithSockets` và request gửi `X-Socket-ID`; `ShouldRescue` giúp lỗi broadcast best-effort không chặn luồng chính nhưng vẫn cần quan sát/reconcile.

## Artisan và gỡ lỗi

- Laravel Prompts (`text`, `confirm`, `select`, password input): dùng cho CLI UX; command scheduled/CI phải có option non-interactive, secret masking, dry-run và exit code rõ. Xem [Prompts](13-frontend-and-extensibility/prompts-and-cli.md).
- `tap()` / `pipe()` collections: chaining transformations; tránh chain khó đọc.
- `dump()`/`dd()` và `dumpRawSql()` (nếu version hỗ trợ): debug cục bộ; không để lộ secrets/PII trong log hoặc production.
- `Model::preventLazyLoading()` (theo version/config): phát hiện N+1 do lazy loading trong môi trường phát triển/test.
- `Artisan::queue(...)` và `Isolatable`: chạy command nền hoặc dùng atomic cache lock để không chạy trùng; không thay durable job cho domain workflow.
- `Concurrency::run(...)` / `Concurrency::defer(...)`: chạy closures độc lập đồng thời; không phải queue bền vững và không tạo transaction chung.
- `paginate` / `simplePaginate` / `cursorPaginate`: chọn theo nhu cầu total, offset cost và thứ tự ổn định; cap `per_page`, allowlist sort/filter, và nhớ count + page query có thể thấy dữ liệu khác nhau khi ghi đồng thời. Xem [bài pagination chuyên sâu](01-eloquent-database/pagination-and-query-navigation.md).
- `LazyCollection::remember()` cho phép replay bằng cách cache item đã yield nhưng tăng memory theo lượng đã đọc; `Schema::withoutForeignKeyConstraints()` chỉ scope tắt FK chứ không kiểm tra orphan; `php artisan db:monitor` phát `DatabaseBusy` khi vượt ngưỡng connection. Xem các bài [Collection/streaming](01-eloquent-database/collections-and-streaming.md), [Schema](01-eloquent-database/schema-migrations-and-database-introspection.md) và [DB observability](01-eloquent-database/resources-filesystem-and-db-observability.md).
- Soft delete: `restoreOrCreate()` tìm kể cả trashed rồi restore; `createOrRestore()` thử insert trước, cần unique key và không mặc định cập nhật `values` của bản ghi đã có. `withOnly()` thay eager loads mặc định của query. MySQL/MariaDB `upsert()` dùng mọi unique/primary index thực tế, không chỉ `uniqueBy`. `tapEach()` chạy lười khi item được consume. Xem [Eloquent casts/scopes](01-eloquent-database/eloquent-casts-scopes-and-hooks.md), [relationships](01-eloquent-database/eloquent-relationships-and-state.md), [query/write](01-eloquent-database/eloquent-query-and-write.md) và [collections](01-eloquent-database/collections-and-streaming.md).
- `Event::fake`, `Notification::fake`, `Mail::fake`, `Bus::fake`: kiểm tra orchestration; xem [bài events/notifications/mail](03-queues-events/events-notifications-mail.md) và [bài testing/concurrency](05-runtime-operations/artisan-testing-and-concurrency.md).
- `Context::add` / `addHidden`: metadata trace xuyên request/job và log; xem [bài Context/Process/Scheduling](05-runtime-operations/context-processes-scheduling.md) để tránh đưa secret vào logs.
- `Attribute::make`, `#[Scope]`, `withCasts`, `withAttributes`: biến đổi attribute và query composition; xem [bài Eloquent casts/scopes/hooks](01-eloquent-database/eloquent-casts-scopes-and-hooks.md), nhất là rủi ro khi bypass global scope.
- `Auth::attempt`, `Auth::logout`, session `regenerate/invalidate`, `Hash`, `Crypt`: xem [bài Authentication/Session/Crypto](02-http-security/authentication-session-and-crypto.md) để phân biệt web session, API token, password hash và encryption.
- `ShouldBroadcast`, `PrivateChannel`, `PresenceChannel`: xem [bài Broadcasting/realtime](03-queues-events/broadcasting-and-realtime.md); broadcast là UI signal, channel callback là authorization boundary.
- `config()`/`Log::shareContext()`/`DB::whenQueryingForLongerThan()`: xem [bài Configuration/Logging](05-runtime-operations/configuration-logging-and-diagnostics.md) về config cache, context hygiene và query telemetry.
- `withRouting(health: '/up')` + `DiagnosingHealth`: health probe Laravel; phân biệt readiness với liveness và không dùng probe thay theo dõi queue/SLO. Xem [bài Configuration/Logging](05-runtime-operations/configuration-logging-and-diagnostics.md).
- `trans_choice()`/`Number::currency()`/`Number::parse()`: locale điều khiển cách hiểu số; parse không validate range/precision và currency formatting không phải arithmetic. `Str::markdown()` mặc định cho phép raw HTML, nên strip/escape HTML và tắt unsafe links khi xử lý nội dung user.
- `{{ }}`/`{!! !!}`/`@props`/`@aware`/`@fragment`: escaping, nested component data và fragment rendering; fragment không phải authorization/cache boundary. `Blade::render()` chỉ nhận template tin cậy vì string được compile thành Blade.
- `$exceptions->context()/throttle()/shouldRenderJsonWhen()`: xem [bài Exception reporting/rendering](02-http-security/exception-reporting-and-rendering.md); tách observability khỏi HTTP contract.
- `Schema::getIndexes()`, `Blueprint::change()`, `migrate --isolated`: xem [bài Schema/Migrations](01-eloquent-database/schema-migrations-and-database-introspection.md), nhất là DDL locks và rollout nhiều bước.
- `PreventStaleDatabaseReads::for(...)` và `Connection::usingWritePdo(...)`: tránh đọc replica bị trễ sau write; xem thêm [Eloquent query/write](01-eloquent-database/eloquent-query-and-write.md).
- PostgreSQL connection hỗ trợ `pooled => true` cho transaction pooler và `direct` config cho migration/maintenance; pooler không bảo toàn session state. Xem [schema/database](01-eloquent-database/schema-migrations-and-database-introspection.md).
- `AsCollection::nullable()` / `AsArrayObject::nullable()` chọn SQL `NULL` thay cho JSON document `null`; cân nhắc `whereNull` và backfill dữ liệu trước khi đổi cast. Xem [casts/scopes](01-eloquent-database/eloquent-casts-scopes-and-hooks.md).
- `whereAny/whereAll/whereNone` áp cùng predicate trên nhiều cột theo OR/AND/NOT; cột phải allowlist và `NULL` vẫn tuân theo SQL three-valued logic. Xem [Eloquent query/write](01-eloquent-database/eloquent-query-and-write.md).
- `whereLike(..., caseSensitive: true)` cho string matching portable có giới hạn driver; `%term%` không tương đương full-text/indexed prefix search. Xem [Eloquent query/write](01-eloquent-database/eloquent-query-and-write.md).
- `whereJsonContainsKey/whereJsonLength`, `whereValueBetween`/`whereValueNotBetween`, `whereNullSafeEquals` và `whereIntegerInRaw` xử lý JSON/range/null-safe equality/tập integer lớn; kiểm tra SQL engine, NULL semantics và validate integer trước khi dùng.
- `$model->saveOrFail()` / `updateOrFail([...])` / `deleteOrFail()` bọc thao tác một model trong transaction; dùng `DB::transaction()` khi use case ghi nhiều model/connection. Retry deadlock có thể chạy lại closure, vì vậy side effect ngoài DB phải đưa sau commit hoặc thiết kế idempotent.
- `DB::transaction($callback, attempts: 3)` cho tối đa 3 lần chạy tổng cộng (lần đầu + tối đa 2 lần chạy lại) khi deadlock/concurrency error theo driver; closure chỉ atomic trên connection đó. Queue job có thể dùng `->afterCommit()`; không đặt HTTP/email/file I/O trong transaction.
- `firstOrCreate()` Laravel 13 đã phục hồi race insert khi unique constraint trùng bằng cách tìm lại row; unique index phải khớp khóa nghiệp vụ. Conflict từ unique key khác hoặc row bị global scope ẩn vẫn có thể ném exception. Xem [Eloquent query/write](01-eloquent-database/eloquent-query-and-write.md).
- Builder `firstOrNew`/`firstOrCreate`/`updateOrCreate` nhận closure `values` để tính payload trì hoãn; giữ closure thuần vì race insert có thể gọi closure, và `updateOrCreate` có thể đánh giá lại closure để cập nhật row thắng cuộc. `whereNullSafeEquals` so sánh null như bằng null.
- Laravel 13 `saveOrIgnore(uniqueBy: [...])` bỏ qua unique conflict được chỉ định khi lưu model; không cập nhật row hiện hữu như `upsert` và không thay unique index. `DB::afterCommit()`/`afterRollBack()` gắn callback đúng lifecycle; callback sau commit lỗi không thể rollback dữ liệu đã commit.
- Builder `when()` / `unless()` cho filter có điều kiện và `whereKey()` dùng primary key cấu hình của model. `when()` xét truthiness nên hãy truyền `$value !== null` nếu `0`/`'0'` là input hợp lệ.
- `getPrevious()` lấy snapshot attribute trước lần save gần nhất, `discardChanges()` bỏ thay đổi chưa save; rollback database không tự khôi phục state của object PHP. Xem [bài quan hệ và trạng thái model](01-eloquent-database/eloquent-relationships-and-state.md).
- `$model->push()` lưu đệ quy model và relation đang loaded; tự bọc transaction nếu cần atomic. `pushQuietly()` còn tắt event nên cần tự thay thế observer side effects.
- `touchQuietly()` cập nhật timestamp không phát event; `Model::withoutTouchingOn([...], $callback)` chặn touch cho loại model trong callback. Chỉ tắt khi đã đánh giá cache invalidation và consumers của `updated_at`.
- `Arr::only()` lọc theo key, `Arr::onlyValues()` lọc theo value; `Arr::pull()` lấy rồi xóa key; `Arr::whereNotNull()` giữ cả `0`/`false`/`''`. Xem [bài Helpers/Arr](08-core-runtime-apis/helpers-arr-and-data-access.md).
- `AsVector::class` cast vector DB thành array float; khớp column dimension, embedding model và index. Scout `semantic()`/`hybrid()` hỗ trợ Typesense và PostgreSQL `pgvector` theo schema/backend configuration.
- `Storage::disk('src')->copyToDisk('dst', $path, $newPath)` / `moveToDisk(...)`: stream qua disks; move xóa nguồn sau copy thành công nhưng không atomic xuyên adapters, nên thiết kế retry/reconcile.
- `#[Bind]`/`#[BindWhen]`/`#[Scoped]`/contextual attributes rút gọn container configuration; `BindWhen` yêu cầu PHP 8.5+, attributes binding toàn cục không nên phụ thuộc user/request state. Laravel 13 `Container::call()` giữ nullable class default nếu không có binding. Xem [bài Container/providers](08-core-runtime-apis/container-providers-and-resolution.md).
- `defer()` chạy việc phụ sau response thành công mặc định; không durable như Queue/Outbox. `Pipeline::withinTransaction()` rollback các thao tác DB trong pipeline nhưng không rollback I/O ngoài DB. `Benchmark::value()` đo callback nhanh, không thay production profiling.
- `Uri::route()/signedRoute()` tạo URI từ route name; `withQueryIfMissing()` merge chỉ khi key chưa tồn tại, `replaceQuery()` thay toàn bộ query. Không redirect/fetch external URI chưa có allowlist/SSRF policy.
- `Password::sendResetLink()`, `EmailVerificationRequest::fulfill()`: xem [bài Authentication/Session/Crypto](02-http-security/authentication-session-and-crypto.md) về token status, enumeration, signed links và verified middleware.
- `Request::image()`, `Image::fromStorage()`, `cover()`, `optimize()`, `when()` và `Image::transformUsing()`: xem [bài Image manipulation](04-content-presentation/image-manipulation.md) về focal crop, custom pipeline, resource limits, GD/Imagick và private/public storage.
- `Agent::prompt()/stream()/queue()`, `HasStructuredOutput`, tool approvals, provider-native `WebSearch`/`WebFetch`/`FileSearch`, `ToolSearch`, `FileStorage`, `Embeddings`, `Classification`, `Collection::rerank()`: xem [bài Laravel AI SDK](06-first-party-packages/laravel-ai-sdk.md); lưu ý SDK cài riêng, tool/model hỗ trợ khác nhau theo provider, classification experimental, và vector query chỉ hỗ trợ một số driver.
- Laravel MCP `Mcp::web()/local()`, tool/resource/prompt, `Mcp::oauthRoutes()` và `Client::web()`: xem [bài Laravel MCP](06-first-party-packages/laravel-mcp.md); auth route chỉ xác thực danh tính, tool/resource vẫn phải authorize theo actor/tenant, OAuth dynamic registration cần rate limit hoặc tắt.
- Precognition `isPrecognitive()`, Pennant `Feature::for()->active()/load()/loadMissing()`, Sanctum stateful SPA/CSRF + `tokenCan()/abilities`, Scout `searchIndexShouldBeUpdated()`/unique jobs/`semantic()`: xem [bài Precognition/Pennant/Scout/Sanctum](06-first-party-packages/precognition-pennant-scout-sanctum.md); đây là package cài riêng, không mặc định đi kèm framework.
- Socialite `driver()->redirect()/user()/stateless()`: xem [bài OAuth](06-first-party-packages/socialite-oauth.md) để giữ state/identity mapping và không nhầm với Sanctum/Passport.
- Octane `--workers/--max-requests` và Horizon supervisors/`viewHorizon` Gate: xem [bài Octane/Horizon](05-runtime-operations/octane-and-horizon.md); process reuse có thể làm rò state, `autoScalingStrategy` điều khiển cách chia tải, metrics cần `horizon:snapshot`, dashboard production phải authorize.
- `$request->modelOrFail()/models()` và typed accessors với `strict: true`: Laravel 13 có thể resolve model input theo ID với tenant-scoped closure, parse input có fallback; vẫn validate input và authorize model riêng. Xem [Validation/Request](02-http-security/validation-and-requests.md) và [bài API Laravel 13](07-laravel-13-additions/laravel-13-lesser-known-apis.md).
- `Route::query()`: HTTP QUERY route Laravel 13; vẫn áp CSRF ở web stack và cần kiểm tra proxy/client support. `response()->markdown()` + `wantsMarkdown()` hỗ trợ negotiated `text/markdown`; khi cache nhiều representation, vary theo `Accept`.
- `Route::metadata([...])`: metadata có cấu trúc tương thích route cache; route group merge đệ quy và route con override. Metadata không tự authorize hay áp middleware. Xem [Authorization/routing](02-http-security/authorization-and-routing.md).
- `Schedule::alwaysOnOneServer()`, `everySecond()`/`everyTenSeconds()` và `schedule:interrupt`: single-server default, task chạy dưới phút và dừng vòng scheduler cũ sau deploy. Xem [Context/Process/Scheduling](05-runtime-operations/context-processes-scheduling.md).
- `Cache::touch($key, $ttl)`: gia hạn TTL mà không đọc/ghi lại value, không tạo key khi miss; custom store cần hỗ trợ contract mới.
- `JsonApiResource`, `$model->toResource()` / `toResourceCollection()`: Laravel 13 JSON:API document, include và sparse fieldsets; khai báo rõ relationship exposure, depth và authorization.
- `DB::connection()->olap()` / `isVitess()`: OLAP workload switch chỉ cho Vitess/PlanetScale; xem [DB observability](01-eloquent-database/resources-filesystem-and-db-observability.md).

## API nên đối chiếu trên Laravel 13.x

Các tính năng bên dưới được ghi trong tài liệu/release notes Laravel 13. Không copy vào Laravel 12 trước khi xác minh API tồn tại trong patch đang chạy.

| API | Loại / input → output | Side effect và giới hạn |
| --- | --- | --- |
| `#[Middleware('auth')]` | Attribute trên controller/action → gắn middleware | Cú pháp cấu hình; không thay việc kiểm tra middleware/order đã resolve |
| `#[Authorize('update', 'post')]` | Attribute gắn action → gọi authorization cho route param `post` | Ném authorization exception khi cấm; vẫn cần policy đúng scope/tenant |
| `#[Tries(3)]`, `#[Backoff(5)]`, `#[Timeout(60)]` | Queue job metadata → điều khiển worker | Timeout phải tương thích `retry_after`/visibility timeout; retry tạo lần chạy lại |
| `#[DebounceFor(10, maxWait: 120)]` | Queue job hoặc queued listener → giữ lần xử lý mới nhất theo debounce ID | Bỏ các trạng thái trung gian; không dùng cho audit/ledger. Không kết hợp `ShouldBeUnique`; handler vẫn phải idempotent |
| `queue:pause --all` / `queue:resume --all` | Artisan → pause/resume mọi connection và queue | Không dừng job đang chạy, không tự drain producer; chuẩn bị runbook resume |
| `REDIS_COMMAND_RETRIES` (PhpRedis) | Retry lệnh Redis an toàn sau lỗi kết nối transient | Mặc định retry có chọn lọc; không bật rộng cho lệnh ghi không idempotent vì response có thể mất sau khi lệnh đã chạy |
| `Queue::route(Job::class, connection: 'redis', queue: 'emails')` | Queue facade + job class/route → cấu hình default route | Điều phối queue theo class; dispatch cụ thể vẫn có thể chọn queue/connection khác |
| `Cache::touch($key, $ttl)` | Cache facade/store + key/TTL (`int`, `DateInterval`, `DateTimeInterface`) → `bool` | Gia hạn TTL mà không đọc/ghi lại value; `true` nếu thành công, `false` nếu key không tồn tại; custom store cần triển khai contract `touch` |
| `PreventRequestForgery` | Middleware request → tiếp tục hoặc từ chối request | Origin hợp lệ có thể cho request đi tiếp; mặc định nếu origin không xác nhận thì kiểm tra CSRF token. `originOnly` đổi semantics; đánh giá browser/proxy và ngoại lệ cẩn thận |
| `whereVectorSimilarTo()` / `selectVectorDistance()` | Query Builder + vector → similarity/distance filter/order | PostgreSQL + `pgvector` hoặc MariaDB 11.7+; dimension/index/model phải khớp, kết quả không thay authorization |
| `Str::of($text)->toEmbeddings()` | Stringable + input text → embedding result | Cần cấu hình provider/credentials và kiểm soát gửi dữ liệu tới dịch vụ ngoài |
| `DB::connection()->olap($callback)` | MySQL/Vitess connection → callback result | Workload OLAP tạm thời, không phải read replica; ordinary MySQL callback không đổi workload |
| `Route::query($uri, $action)` | Đăng ký HTTP QUERY endpoint | Web middleware vẫn CSRF; kiểm tra proxy/client/OpenAPI support |
| `Schedule::alwaysOnOneServer()` | Set default single-server behavior | Chỉ task có identity ổn định; không thay overlap lock/idempotency |
| `$request->modelOrFail($key, $class, $scope)` | Form Request input ID → Eloquent model | Scope query/tenant; vẫn cần policy |
| `$model->toResource()` | Eloquent Model → resource class được phát hiện theo convention | Cần resource đúng namespace/naming; không trả model thô hay thay authorization |
| Laravel JSON:API Resources | Model/resource data → JSON:API document | Chuẩn hóa attributes, relationships, includes, sparse fieldsets và links; cần thiết kế API schema tương thích |
| Cashier `subscribed()` / `onGracePeriod()` / `ended()` | Billing model + subscription name → trạng thái entitlement | Định nghĩa rõ quyền trong trial/grace/past-due; checkout redirect không chứng minh payment hoàn tất. Xem [Cashier billing](06-first-party-packages/cashier-billing.md) |
| Cashier webhook middleware | Provider webhook → signature-verified request | Dùng secret theo package; receipt cần unique delivery ID, xử lý idempotent và reconciliation event đến trễ |
| Pulse Redis ingest / `pulse:work` | High-volume telemetry → Redis stream + worker | Sampling làm metric xấp xỉ; tách topology khỏi queue khi cần, kiểm soát retention và `viewPulse` Gate. Xem [Pulse/Telescope](06-first-party-packages/pulse-and-telescope.md) |
| Telescope `filter()` / `filterBatch()` | Entry/batch telemetry → quyết định lưu | Filter giảm volume, không thay redaction; khóa `viewTelescope` và rà watcher/payload nhạy cảm |
| Reverb `allowed_origins` / channel callback | WebSocket handshake / subscription → lọc origin và authorize actor | Origin allowlist không phải auth; private channel cần ownership/tenant policy. Xem [Reverb vận hành](06-first-party-packages/reverb-websocket-operations.md) |
| `REVERB_SERVER_HOST/PORT` và `REVERB_HOST/PORT` | Bind địa chỉ server vs endpoint publish/client | Production thường bind port private sau TLS proxy; proxy cần chuyển tiếp WebSocket Upgrade |
| `REVERB_SCALING_ENABLED=true` | Nhiều Reverb node ↔ Redis Pub/Sub | Pub/Sub không replay message bị lỡ; client reconnect cần tải snapshot qua API |
| MongoDB `embedsMany()` / `hasMany()` | Document modeling → embedded child hoặc tham chiếu | Chọn theo bounded growth/read pattern; embedded relation không có đầy đủ semantics SQL relation. Xem [MongoDB integration](06-first-party-packages/mongodb-laravel-integration.md) |
| `DB::connection('mongodb')->transaction(...)` | MongoDB multi-document write → commit/rollback | Cần replica set/sharded cluster; standalone, nested transaction và parallel operation trong transaction không hỗ trợ |
| `MongoDB\Laravel\Schema\Blueprint` | Migration → collection/index MongoDB | Chỉ subset Schema Builder; kiểm tra feature compatibility của package version |
| `php artisan boost:update --no-discover` | Refresh guideline/skill hiện có | Không discover package mới; inspect generated diff trước commit |
| `php artisan boost:mcp` | Boost MCP server cho coding agent | Có thể expose DB/schema/log/query/Tinker tools; chỉ dùng workspace tin cậy với dữ liệu không nhạy cảm. Xem [Boost agent workflow](06-first-party-packages/laravel-boost-agent-workflows.md) |
| `ServiceProvider::publishesMigrations()` | Package migrations → timestamped app migrations | Không migrate âm thầm khi application boot; test upgrade/publish trên consumer workbench |
| `loadRoutesFrom()` / `loadViewsFrom()` | Package provider → đăng ký routes/views có namespace | Routes cần middleware authorization; kiểm tra route cache, override và tên route ổn định. Xem [Package Development](06-first-party-packages/package-development.md) |
| `ServiceProvider::optimizes()` / `reloads()` | Package command → tích hợp `optimize`/`reload` lifecycle | Chỉ đăng ký khi package có cache riêng hoặc daemon thực sự cần lifecycle hook |

```php
use App\Jobs\BuildOrderSummary;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Cache;

// Nội dung method boot() trong service provider:
Queue::route(BuildOrderSummary::class, connection: 'redis', queue: 'low');

// Gia hạn TTL ở nơi cần dùng:
Cache::touch('report:42', now()->addMinutes(10));
```

Đối chiếu signature, cache store return value, queue precedence, vector driver và provider setup trong source/docs đúng minor release. API mới không đảm bảo production store hỗ trợ feature chỉ vì facade có method.

### Thay đổi upgrade cần kiểm tra

- Laravel 13 thêm `cache.serializable_classes`, mặc định `false`; nếu app cache PHP objects, hãy khai báo allowlist class cần thiết hoặc chuyển payload sang scalar/array an toàn.
- Default naming prefix của cache/Redis/session cookie thay đổi so với Laravel 12. Khi upgrade, cache key cũ có thể không được nhìn thấy và cookie/session đang tồn tại có thể mất continuity; cấu hình `CACHE_PREFIX`, `REDIS_PREFIX`, `SESSION_COOKIE` tường minh nếu cần giữ tương thích.
- Custom cache store phải triển khai method `touch` theo Cache Store contract mới.

Nguồn: [Laravel 13 release notes](https://laravel.com/docs/13.x/releases), [upgrade guide](https://laravel.com/docs/13.x/upgrade), [Queue routing](https://laravel.com/docs/13.x/queues), [Cache](https://laravel.com/docs/13.x/cache), [Query Builder](https://laravel.com/docs/13.x/queries), [API Resources](https://laravel.com/docs/13.x/eloquent-resources), [AI SDK](https://laravel.com/docs/13.x/ai-sdk).
