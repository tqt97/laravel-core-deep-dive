# Review chất lượng API Catalog

## Kết luận

API Catalog hiện đã đạt quality gate editorial/static theo template “mỗi API là một đơn vị kiến thức”. Review này vẫn phân biệt rõ mức bằng chứng nội dung với runtime proof:

- `api-level-wave-2`: đã review thủ công theo API, có sample, output, bản chất, boundary, trade-off và cảnh báo riêng.
- `api-card-wave-1`: trạng thái trung gian dành cho bài còn card generic hoặc thiếu edge case/trade-off.
- `needs-api-level-upgrade`: backlog chưa được review thủ công; không được xem là đạt chỉ vì có heading.

## Tiêu chí review

Một API chỉ được xem là đạt khi có đủ: tên API rõ ràng; code sample dùng đúng API; output hoặc side effect cụ thể; giải thích input/output/lifecycle; khi nào dùng và không dùng; API tương đồng và khác biệt; failure mode; cảnh báo bằng Markdown alert; và ví dụ không lặp lại nội dung chung của bài.

Rule chuẩn hóa cho các vòng review sau: [API_CATALOG_REVIEW_RULE.md](API_CATALOG_REVIEW_RULE.md). Đây là nguồn sự thật về template card, coverage, expected outcome, security/lifecycle boundary, bằng chứng static/runtime và quality gate; không đánh dấu đạt chỉ vì bài có nhiều heading hoặc code sample.

## Phát hiện toàn repo

- 68 bài đã có mục lục, bảng overview và phần tham khảo ở cuối.
- Không còn lỗi link nội bộ, code fence lệch hoặc `API chi tiết` bị dồn xuống cuối bài.
- Audit tĩnh hiện tại trên 68 bài không còn generic marker bị rule cấm; mọi bài đều có overview, TOC, references, sample/output cho code block và API card đạt các trường bắt buộc.
- `api-level-wave-2` chỉ xác nhận editorial contract và static evidence. Các bài ngắn vẫn cần được đánh giá theo độ phức tạp domain, không dùng word count làm bằng chứng chuyên môn.
- Các rủi ro còn lại thuộc runtime/provider/browser/database topology và phải được kiểm chứng bằng integration/staging test tương ứng, không suy diễn từ Markdown.

### Baseline audit theo rule

Audit tĩnh hiện tại quét 68 article Markdown trong `api-catalog`: code fence lệch `0`, heading đánh số `0`, generic marker `0`, duplicate output `0`, malformed alert `0`, và metadata matrix/scorecard lệch `0`. Đây là bằng chứng editorial/static; runtime behavior vẫn là lớp xác minh độc lập.

Nhóm `api-catalog/04-content-presentation` đã vượt quality gate của rule: `FINAL_STATIC_AUDIT []`, không có heading đánh số, và cả 66 API card đều có sample, output, `Bản chất`, `Khi dùng` và alert. Các giới hạn runtime/native driver/browser/production đã được ghi rõ ở section riêng của nhóm này.

## Wave đã nâng cấp thủ công

| Bài | Trọng tâm đã bổ sung |
| --- | --- |
| `eloquent-casts-scopes-and-hooks.md` | Cast, scope, global scope, soft delete, mass assignment và query hook |
| `webhook-signatures-replay-and-reconciliation.md` | Raw body, HMAC, replay window, inbox unique key, after-commit, retry và reconciliation |
| `transactions-and-read-replicas.md` | Transaction scope, deadlock retry, row lock, writer read, replica lag và outbox |
| `responses-streaming-and-conditional-requests.md` | JSON, redirect, download, streaming, lazy source, ETag và cache scope |
| `model-events-observers-and-dispatch.md` | Model lifecycle, observer, quiet save, after-commit, domain event và queued listener |
| `vite-blade-and-frontend-adapters.md` | Manifest, `Vite::asset()`, `@vite`, cache-busting và rolling deploy |
| `dusk-and-browser-contracts.md` | Navigation, visible assertion, wait condition, timeout và flaky test evidence |
| `scout-indexing-and-consistency.md` | Search projection, engine filter, queue lag, stale document và authorization |
| `upgrade-and-compatibility-checklist.md` | Platform gate, config artifact, worker restart và backward-compatible rollout |
| `fortify-and-passport-lifecycle.md` | Password broker, OAuth scope, test identity và policy boundary |
| `mail-and-notifications.md` | Channel routing, notification fake và delivery contract |
| `config-cache-and-secret-lifecycle.md` | `env()`, `config()`, config cache và runtime secret lifecycle |

## Review riêng nhóm `api-catalog/01-eloquent-database`

| Bài | Kết quả review |
| --- | --- |
| `eloquent-casts-scopes-and-hooks.md` | Đạt wave chuyên sâu; từng API có sample, output, boundary và cảnh báo riêng. |
| `collections-and-streaming.md` | Đã review API-level: sample riêng cho eager/lazy, cursor, batch, `chunkBy`, lookup và windowing; note tập trung vào memory, replay, duplicate và cursor drift. Runtime proof vẫn chưa chạy. |
| `eloquent-query-and-write.md` | Đã review API-level: bổ sung card cho counter, vector predicate, range/raw integer, null-safe equality và `whereLike`; sửa toàn bộ bản chất/note bị copy hoặc lệch API. Runtime proof vẫn chưa chạy. |
| `eloquent-relationships-and-state.md` | Đã review API-level: bổ sung card cho relation inference, `chaperone`, automatic eager loading và one-of-many; phân biệt graph hydration, bulk update và lifecycle. Runtime proof vẫn chưa chạy. |
| `pagination-and-query-navigation.md` | Đã review API-level: từng paginator/helper có sample, output, semantics và failure mode riêng; phân biệt count, offset drift, cursor order và URL state. Runtime query-plan proof vẫn chưa chạy. |
| `resources-filesystem-and-db-observability.md` | Đã review API-level: contract riêng cho resource serialization, stream ownership, signed URL và query telemetry; runtime audit storage/driver vẫn chưa chạy. |
| `schema-migrations-and-database-introspection.md` | Đã review API-level: sample riêng cho DDL, foreign key, `change`, FK guard và introspection; khác biệt metadata MySQL/PostgreSQL vẫn cần runtime verification. |

Quality gate bổ sung cho `/01`: loại toàn bộ heading đánh số, chuẩn hóa API heading về `####`, đổi mọi code output cũ từ `Kết quả` sang `Output`, bổ sung output marker cho các sample tổng hợp và loại card/prose trùng của `createOrFirst()`/`DB::pretend()`. Sửa thêm contract sai của `createOrFirst()` để phân biệt create-first với fallback/cardinality. Pass review thứ hai thay các note transaction/`save()` bị lặp bằng tiêu chí kiểm chứng theo đúng ngữ cảnh: replay deadlock không được tạo duplicate side effect, save nhiều model phải có transaction boundary, transaction telemetry phải gắn lock/query span, graph save phải phân biệt instance state với all-or-nothing, `partition()` phải phân biệt memory với DB filtering, stream API phải nêu checkpoint/mutation semantics, `firstOrNew()` phải nêu race/exists và storage key phải có idempotency tiêu chí kiểm chứng. Pass review thứ ba bổ sung tiêu chí kiểm chứng cho paginator count/page consistency, cursor token invalidation, enum cast dữ liệu cũ, migration check-then-create race, cross-driver index metadata, signed URL revoke và upload finalization. Các vòng sau loại comparison placeholder, viết lại decision matrix, thêm comparison cho casts/scopes/hooks, thay prose “Ví dụ trọng tâm” chung bằng workflow có output và bỏ giải thích scalar bị lặp. Đã hoàn tất coverage còn thiếu trong quan hệ/state: `chaperone()`, automatic eager loading, one-of-many và các `*Quietly()` trở thành API card độc lập; đồng thời loại prose lặp quanh `withOnly()`, `replicate()`, `push()`, `toQuery()` và thêm card cho `saveOrFail()`/`saveOrIgnore()`. Vòng trước chuyển các note ngắn còn mang tính khẩu hiệu ở `pipeThrough()`, `Collection::lazy()`, `all()`, `withCasts()`, `DB::pretend()`, `putFile()` và `getForeignKeys()` thành expected outcome/failure tiêu chí kiểm chứng cụ thể. Vòng tiếp theo audit fidelity của sample và phát hiện API không có bằng chứng nguồn là `refreshForUpdate()`, đã loại khỏi catalog và thay bằng workflow `lockForUpdate()` thực tế; gộp correction của `create()`/`createOrFail()`, làm rõ `saveOrIgnore()` có thể trả `false` vì event/observer, đổi heading vector/range thành tên API thực tế, và sửa `fresh()` để không gợi ý nó là clone để insert. Audit tĩnh hiện trả `FINAL_STATIC_AUDIT []`: 7 bài có 150 API card, 170 code/output blocks và không còn generic marker trong nhóm.

Vòng review bổ sung sau đó đã tách các nhóm có failure mode khác nhau trong casts/scopes: `AsCollection`/`AsEnumCollection`, `withTrashed()`/`onlyTrashed()`/`restore()`/`forceDelete()` và `fill()`/`forceFill()`/`shouldBeStrict()`. Mỗi API hiện có sample, output và cảnh báo riêng cho dữ liệu legacy, destructive lifecycle và mass-assignment. Audit tĩnh mới: 7 bài, 156 API cards, 176 code/output blocks, 186 alerts; không còn generic marker trong nhóm.

Vòng tiếp theo tách thêm `restoreOrCreate()`/`createOrRestore()` và `incrementOrCreate()`/`incrementEach()` vì khác read/create order, race semantics và lifecycle bulk. Audit tĩnh mới: 7 bài, 158 API cards, 178 code/output blocks, 188 alerts; mọi card vẫn đạt sample/output/`Bản chất`/`Khi dùng`/alert riêng.

## Review riêng nhóm `api-catalog/02-http-security`

| Bài | Kết quả review |
| --- | --- |
| `api-authentication-tokens-jwt-and-passport.md` | Đã thay contract sketch của `Auth::viaRequest()` và `Auth::extend()` bằng guard callback/factory thực tế; sửa sample `createToken()` bị thiếu đóng mảng, tách card `tokenCan()`/Passport scopes/JWT claims và bổ sung lifecycle expiry/revoke/device với failure mode riêng. |
| `authentication-session-and-crypto.md` | Đã viết lại `Auth`, `Hash` và `Crypt` theo đúng lifecycle, output và key/password boundary; tách card cho logout/invalidate, `logoutOtherDevices()` và email verification, loại sample verification lặp, bổ sung output cho Basic Auth/Fortify 2FA. |
| `authorization-and-routing.md` | Đã review lại từng card Gate/Policy, middleware, signed URL, binding và rate limit; sửa sample để thực sự gọi `denyAsNotFound()`/`whereNumber()`/`whereUuid()`, tách card `RateLimiter::for()` và `$user->can()`/`cannot()`, mở rộng failure mode/tiêu chí kiểm chứng cho route binding và signed-action boundary. |
| `csrf-cors-and-browser-boundaries.md` | Đã review API-level cho CSRF/CORS/Sanctum và webhook; bổ sung contract riêng cho raw-signature inbox, credentialed origin allowlist, output cho webhook samples và checklist browser flow có tiêu chí kiểm chứng. |
| `exception-reporting-and-rendering.md` | Đã thay sample placeholder của `report()`, `abort()` và `respond()` bằng flow exception/response cụ thể; tách thêm card độc lập cho `render()`, `dontReport()`, `dontReportDuplicates()` và `throttle()` với semantics sampling/dedup riêng. |
| `http-client-and-responses.md` | Đã loại card lặp, sửa code fence `Http::fake()`/response sequence bị mở dang dở, tách card `Http::fake()`/stray requests, `cache.headers`, `retry()`, `throw()`, `pool()`, `batch()`, `Response::header()`, response headers và `wantsMarkdown()`; mở rộng status predicates, retry ambiguity, deferred call, response 204 và cache/ETag boundary. |
| `security-headers-and-csp.md` | Đã sửa overview table, tách card `Content-Security-Policy`/`Strict-Transport-Security`, viết sample riêng cho `withHeaders()`/`header()` và sửa hai code block nonce bị cắt giữa `implode()`; làm rõ cache scope, proxy precedence và CSP/HSTS rollout. |
| `validation-and-requests.md` | Đã sửa overview table hỏng, tách card nhóm `sometimes`/`nullable`/`present`/`prohibited`, thay sample lặp bằng ví dụ đúng ngữ cảnh cho enum/conditional/nested rules, unique/exists và `after`, đồng thời làm rõ Form Request, attributes và numeric/tenant hardening. |

### Fidelity audit lần cuối

Rà lại từng card theo nguyên tắc tiêu đề phải gọi đúng API được nêu. Đã sửa ba lệch nội dung: `hasValidSignatureWhileIgnoring()` giờ kiểm tra request signature với danh sách tracking key; `after()` minh họa hook thêm lỗi liên trường thực tế; `attributes()` minh họa đúng method đổi tên field thay vì code upload file. Các sample rule lặp (`enum`, `when`, `forEach`, `unique`, `exists`) cũng được thay bằng ví dụ riêng theo từng API.

Rà thêm chất lượng note: thay các cảnh báo ngắn nhưng dễ hiểu sai ở `Response` predicates, `json()`, `response()->json()`, `Request`, `Validator::make()`, `rules()` và `attributes()` bằng failure mode/test tiêu chí kiểm chứng cụ thể. Không tăng nội dung chỉ để tăng độ dài; mỗi note mới phải gắn với contract hoặc rủi ro riêng của API.

Review sâu thêm các card session/password broker, middleware bootstrap, `abort()` và `PendingRequest`/`baseUrl()`: note hiện đã chỉ rõ boundary kiểm thử, thứ tự lifecycle, side effect và khác biệt giữa cấu hình builder với bằng chứng ở terminal/integration call.

Vòng quality gate tiếp tục làm cụ thể note của hashing/encryption, raw `all()`, `asJson()`, `clientError()`, `wantsMarkdown()` và `validated()`: mỗi note hiện có test input/response hoặc invariant bảo mật tương ứng, thay vì chỉ khuyến cáo chung.

Đợt threat-model audit tiếp theo đã làm sâu `Auth::viaRequest()`/`extend()`, `preventRequestForgery()`, `HandleCors` và response header merge: phân biệt public challenge với nguyên nhân nội bộ, thêm test session/origin/preflight/edge response, và nêu rõ các lớp authorization vẫn phải chạy sau authentication/browser boundary.

Quality gate tiếp tục loại note chỉ mang tính khẩu hiệu ở token lifecycle, email verification, signed URL, `denyIf()`, webhook raw body, reporting, HTTP macro/cache, CSP nonce và validation shortcut. Các note này hiện có expected outcome hoặc failure case cụ thể; phần metadata/version dùng chung vẫn được giữ nguyên có chủ đích.

Đồng thời loại nội dung lặp không tạo thêm kiến thức: phần giải thích JWT trùng giữa các section được giữ tại đúng boundary JWT; cảnh báo upload `allowSvg` được giữ ở section file thay vì lặp trong card `attributes()`.

Navigation audit: đồng bộ lại toàn bộ TOC với anchor thực tế của heading text, sửa slug tiếng Việt bị thiếu ký tự và slug của heading có ký tự đặc biệt như `/`, `:` và namespace PHP. Kiểm tra lại cho thấy tất cả TOC link trong 8 bài đều có target tồn tại.

Heading style audit: bỏ toàn bộ số thứ tự khỏi heading trong nhóm 02 theo yêu cầu; TOC đã được trả về anchor thuần text tương ứng, không giữ prefix số trong label hoặc target.

Card acceptance audit: bổ sung expected input/output và failure mode cho `acceptJson()`, `connectTimeout()`, HTTP boot/macro, streaming, CSP header, typed request accessor, conditional rules và Form Request context. Những note không đủ thông tin để viết test hoặc quyết định kiến trúc đã được thay bằng cảnh báo cụ thể.

Các bài `/02` hiện không còn `Contract sketch`, `API này thuộc section`, `Đây là card tra cứu` hoặc `Kết quả mong đợi` placeholder. Sau vòng pass này, cả 8 bài đều đã được kiểm tra lại theo rule ở mức editorial/static; runtime/provider/browser proof vẫn là lớp kiểm chứng riêng.

Quality gate bổ sung cho `/02`: chuẩn hóa các API card `preventRequestForgery`, `HandleCors`, `statefulApi`, `Webhook::constructEvent` và `Auth::onceBasic` về heading/sample đúng template; bổ sung `Output:` cho code block tổng hợp; sửa sample signed URL, request input và validation flow bị lệch API; loại output/comment trùng. Audit tĩnh hiện trả `FINAL_STATIC_AUDIT []`: 8 bài có 112 API card, 167 code/output blocks và không còn generic marker trong nhóm.

## Review riêng nhóm `api-catalog/03-queues-events`

| Bài | Kết quả review |
| --- | --- |
| `broadcasting-and-realtime.md` | Đã sửa `toOthers()`, `Event::fake()`/`Broadcast::fake()`, output marker và code fence Mercure; tách riêng `broadcastWith`, `broadcastAs`, `broadcastWhen`, `broadcastQueue`, `ShouldRescue`, queue/connection attributes, channel types, `withBroadcasting()`, Echo `private().listen()` và Mercure connector; mọi code block có output comment; bảng so sánh đã chuyển thành decision matrix theo delivery trade-off. |
| `events-notifications-mail.md` | Đã sửa card event/model suppression bị copy lặp, thêm output và semantics riêng; tách riêng static/facade event dispatch, `Event::listen`, `queueable`, `ShouldQueue`, after-commit contracts, `assertDispatched`, routing/locale/veto, `NotificationSending`, `NotificationSent`, `afterSending`, mail assertions và Mail APIs; mọi assertion một lần có boundary riêng, note tập trung vào fan-out, bulk update không phát event, provider timeout, delivery key, consent và state drift. |
| `queues-and-cache.md` | Đã thay placeholder lặp bằng sample đúng từng API; bổ sung card `ShouldBeUnique`, `ShouldBeUniqueUntilProcessing`, `ThrottlesExceptions`, retry attributes, batch pruning/replay, `Cache::increment`, `Cache::decrement` cùng các card dispatch/cache/lock/worker trước đó; bổ sung output cho code tổng hợp, loại nội dung trùng, sửa code fence middleware, phân biệt `remember()` với `memo()`, làm sạch heading, thay bảng so sánh generic bằng decision matrix và viết lại note cache/queue theo expected behavior cụ thể thay vì checklist “hãy test”. |

Quality gate bổ sung cho `/03`: chuẩn hóa metadata boundary của broadcasting, event/notification/mail và queue/cache; thay note chung ở realtime delivery và connection routing bằng queue age, reconnect, provider failure, lock/driver và authorization tiêu chí kiểm chứng cụ thể. Audit tĩnh hiện trả `FINAL_STATIC_AUDIT []`: 3 bài có 105 API card, 123 code/output blocks và không còn generic marker trong nhóm. Runtime delivery, broker, provider, browser reconnect và cache driver vẫn chưa được kiểm chứng.

Kết quả tĩnh của `/03`: cả 3 bài đều có TOC, overview table, references cuối bài, code fence cân bằng, không còn placeholder `Contract sketch`/`API này thuộc section`, không có heading đánh số và không có link nội bộ hỏng. Sau vòng editorial review toàn bộ API card, cả 3 bài được nâng lên `api-level-wave-2` ở mức hợp đồng nội dung: sample, output, bản chất, khi dùng, trade-off và cảnh báo đã gắn với từng API. Queue backend, provider delivery, cache driver, browser realtime và runtime failure vẫn cần integration/staging test riêng; không suy diễn các kiểm chứng đó từ Markdown audit.

## Review riêng nhóm `api-catalog/04-content-presentation`

| Bài | Kết quả review |
| --- | --- |
| `image-manipulation.md` | Đã sửa card bị hỏng và note lặp; tách semantics riêng cho `fromStorage`/`fromUrl`/`read`, resize/scale/cover/contain/crop/orient/when/unless, `toWebp`, `quality`, `storePublicly`, `toBytes`, `store`, format encoders, `mimeType`, `extension` và custom transformation; bổ sung bounds, SSRF, decompression bomb, driver variance, storage orphan và queue idempotency. |
| `localization-and-string-apis.md` | Đã sửa card `Str::of()` bị cắt, loại sample trùng và thay note generic; tách riêng `Str::random`/`Str::password`/`Str::limit`, bổ sung scoped Number locale/currency, `__`, locale scope trong worker, Number parse/format, Carbon timezone, slug collision, Markdown XSS policy và heuristic label. |
| `views-blade-and-components.md` | Đã sửa output/card contract của view resolution/fallback/render, `View::share/composer/creator/with`, Blade escaping/directives, component props/aware/attribute bag, layout stacks, `@once`/`@pushOnce`, fragments, view assertions và `Js::from()`; bổ sung expected output cho escaping, cache compile, component boundary, query budget và authorization separation. |

Kết quả tĩnh của `/04`: cả 3 bài đều có TOC, overview table, references cuối bài, code fence cân bằng, heading không đánh số, mỗi API card có sample/output/bản chất/khi dùng/cảnh báo và không còn placeholder generic. Vòng re-review bổ sung card cho scoped Number locale/currency, `Str::limit`, `View::with` và `@once`/`@pushOnce`; các sample tổng hợp trùng với card riêng tiếp tục được giữ ở mức workflow ngắn. Matrix giữ cả nhóm ở `api-level-wave-2` với coverage được cập nhật. Image driver/native codec, browser XSS/rendering, Intl/locale data và production cache vẫn cần runtime/integration verification riêng; không suy diễn các kiểm chứng đó từ Markdown audit.

## Review riêng nhóm `api-catalog/05-runtime-operations`

| Bài | Kết quả review |
| --- | --- |
| `artisan-testing-and-concurrency.md` | Đã bỏ heading đánh số và thay toàn bộ fake card lặp bằng sample riêng cho `Bus`, `Queue`, `Event`, `Notification`, `Mail` và `Http`; làm rõ producer-vs-worker, provider boundary, stray request, sync dispatch, concurrency và deferred lifecycle. |
| `configuration-logging-and-diagnostics.md` | Đã bổ sung card cho `Log::withContext/shareContext`, `withExceptions` và `DB::whenQueryingForLongerThan`; sửa health route, config cache và mọi output marker để phân biệt liveness/readiness, cumulative DB budget, redaction và worker state. |
| `context-processes-scheduling.md` | Đã tách card cho Context hydration, `Process::start/pool`, `withoutOverlapping`, `runInBackground`, `when/skip`; thay sample placeholder bằng tiêu chí kiểm chứng về shared lock, serialization, timeout, process crash và scheduler lifecycle. |
| `octane-and-horizon.md` | Đã nâng từ 3 lên 7 API cards: start/reload/stop, Horizon balance, dashboard auth và Octane tick/flush state; làm rõ worker recycle, scoped state, graceful deploy, capacity budget, PII và queue supervision. |

Kết quả tĩnh của `/05`: cả 4 bài đều có TOC, overview table, references cuối bài, heading không đánh số, code fence cân bằng, mọi code block có `Output:`, mọi API card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng. Các comparison table đã trả lời quyết định chọn API thay vì placeholder. Matrix chuyển cả 4 bài lên `api-level-wave-2`; runtime behavior trên queue broker, shared cache, process manager, Octane driver và external provider vẫn cần integration/staging verification riêng.

## Review riêng nhóm `api-catalog/06-first-party-packages`

| Bài | Kết quả review |
| --- | --- |
| `cashier-billing.md` | Bổ sung card riêng cho `newSubscription()->create()`, `invoice()/invoices()` và `WebhookController`; làm rõ payment timeout, proration, provider source of truth, duplicate/out-of-order webhook và entitlement projection. |
| `laravel-ai-sdk.md` | Sửa card rerank bị copy từ classification; thêm use case/contract cho classification và reranking, giữ boundary token/cost, partial output, queue state và tool approval. |
| `laravel-boost-agent-workflows.md` | Bổ sung `boost:validate`, đổi các card install/update/MCP/rule thành sample và tiêu chí kiểm chứng riêng; loại placeholder về version/driver, nhấn mạnh generated artifact, permission và approval boundary. |
| `laravel-mcp.md` | Bổ sung card `Mcp::registerClient()` và `Server::resource()/prompt()`, làm rõ URL allowlist, tenant credential, SSRF, resource provenance và tool authorization. |
| `mongodb-laravel-integration.md` | Chuẩn hóa card `where`, `aggregate`, embedded relations; bổ sung output/failure/security về BSON type, pipeline allowlist, document size, transaction topology và explain/index. |
| `package-development.md` | Khôi phục và nâng cấp card `register/boot`, config/resource publishing, routes, translations, migrations, commands và console lifecycle; mỗi card có boundary publish, cache, rolling deploy và Testbench tiêu chí kiểm chứng riêng. |
| `precognition-pennant-scout-sanctum.md` | Bổ sung card cho precognitive request, feature variant/when/unless, Sanctum token ability và Scout search; tách UX validation, feature rollout, auth policy và stale search projection. |
| `pulse-and-telescope.md` | Sửa filter/filterBatch semantics, bổ sung use case riêng và giữ sampling/tag/storage distinction; dashboard authorization và PII redaction không còn bị gộp chung. |
| `reverb-websocket-operations.md` | Bổ sung card cho `reverb:start`, public/server host và Redis scaling; làm rõ process manager, TLS/proxy, reconnect/replay, pub/sub và connection draining. |
| `socialite-oauth.md` | Bổ sung card `redirect()/user()`, tách `asBotUser()` khỏi token lookup; làm rõ state/PKCE, account linking, bot principal, token ownership và provider failure. |

Kết quả tĩnh của `/06`: cả 10 bài đều có TOC, overview table, references cuối bài, heading không đánh số, code fence cân bằng, mọi code block có `Output:`, mọi card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng. Comparison table đã được thay bằng quyết định chọn API thực tế. Matrix chuyển cả nhóm lên `api-level-wave-2`; package/provider behavior, migration/config state, external service, WebSocket topology và AI model output vẫn cần integration/staging verification riêng.

## Review riêng nhóm `api-catalog/07-laravel-13-additions`

| Bài | Kết quả review |
| --- | --- |
| `laravel-13-lesser-known-apis.md` | Đã review lại toàn bài theo rule: tách 19 card độc lập cho model lookup, typed request accessors, QUERY, Markdown negotiation/response, JSON:API discovery, cache TTL, scheduler coordination và Vitess OLAP. Mỗi card có sample ngay sau heading, output tiêu chí kiểm chứng, bản chất, điều kiện dùng và alert riêng; note generic được thay bằng negative case, tenant/security boundary, N+1, lock/TTL hoặc topology caveat. |

Kết quả tĩnh của `/07`: bài có TOC, overview table, 19 API headings, 20 code blocks đều có `Output:`, 21 Markdown alerts, code fence cân bằng, heading không đánh số và TOC resolve được. Matrix chuyển bài lên `api-level-wave-2` ở mức editorial contract; runtime behavior vẫn chưa được chứng minh trên framework patch version, cache driver production, scheduler topology, gateway QUERY hoặc Vitess/PlanetScale.

## Review riêng nhóm `api-catalog/08-core-runtime-apis`

| Bài | Kết quả review |
| --- | --- |
| `container-providers-and-resolution.md` | Đã review lại toàn bài theo rule và tách 18 card cho auto-resolution, binding/lifetime, contextual attributes, tag/extend, resolve/invoke hooks và provider lifecycle. Mỗi card có sample/output/bản chất/khi dùng/alert riêng; note được thay bằng lifetime leak, provider order, named-argument, side effect và worker-scope tiêu chí kiểm chứng. |
| `helpers-arr-and-data-access.md` | Đã tách 19 card cho nested access/mutation, `Arr` allowlist/presence, fallback/retry/sampling, fluent helpers, timing/deferred work, pipeline, benchmark và URI. Các note generic được thay bằng mutation, wildcard shape, idempotency, durability, timing và SSRF boundary cụ thể. |

Kết quả tĩnh của `/08`: cả hai bài có TOC, overview table, heading không đánh số, code fence cân bằng, mọi code block có `Output:`, mọi API card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng; TOC resolve được và không còn placeholder generic. Matrix chuyển cả hai lên `api-level-wave-2` ở mức editorial contract. Chưa có runtime evidence trên Octane/queue worker, provider cache, timing thật, external I/O, database workload hoặc browser redirect.

## Review riêng nhóm `api-catalog/09-storage-communication`

| Bài | Kết quả review |
| --- | --- |
| `filesystem-and-temporary-urls.md` | Đã review lại toàn bài và tách 8 card cho disk selection, `put`, `putFile`, `putFileAs`, `download`, `temporaryUrl`, `exists` và `delete`. Nội dung mới làm rõ authorization trước access, filename/path safety, stream/memory, capability URL, object/DB non-atomicity và reconciliation failure. |
| `mail-and-notifications.md` | Đã review lại toàn bài và tách 10 card cho Notification/Mailable selection, `via`, từng channel serializer, `queue`, `ShouldQueue`, fake và on-demand route. Note generic được thay bằng intent/provider acceptance, serialization, retry duplicate, channel authorization, locale và delivery reconciliation. |

Kết quả tĩnh của `/09`: cả hai bài có TOC, overview table, heading không đánh số, code fence cân bằng, mọi code block có `Output:`, mọi card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng; TOC resolve được và không còn placeholder generic. Matrix chuyển filesystem lên `api-level-wave-2`; đây là mức editorial contract, chưa phải runtime proof trên S3-compatible driver, signed URL, cleanup retry, mail provider, queue broker, broadcast client hoặc inbox delivery.

## Review riêng nhóm `api-catalog/10-testing-developer-tools`

| Bài | Kết quả review |
| --- | --- |
| `testing-http-database-fakes.md` | Đã review lại toàn bài và tách 8 card cho HTTP status/JSON, DB persistence, outbound HTTP, queue, event, notification và mail fake. Mỗi card có tiêu chí kiểm chứng riêng; nội dung làm rõ fake chỉ chứng minh intent, không chứng minh serialization, worker, provider, network hoặc delivery. |
| `console-scheduling-process.md` | Đã review lại toàn bài và tách 6 card cho scheduled command, overlap lock, single-server dispatch, process timeout/run, exit status và stdout/stderr. Bổ sung checkpoint, idempotency, stale lock, signal/descendant cleanup, secret redaction và output cap. |

Kết quả tĩnh của `/10`: cả hai bài có TOC, overview table, heading không đánh số, code fence cân bằng, mọi code block có `Output:`, mọi card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng; TOC resolve được và không còn placeholder generic. Matrix chuyển cả hai lên `api-level-wave-2` ở mức editorial contract. Chưa có runtime evidence trên queue worker/broker, database engine, shared scheduler lock, OS signal/descendant process, HTTP provider, mail renderer hoặc network thật.

## Review riêng nhóm `api-catalog/11-http-state-and-responses`

| Bài | Kết quả review |
| --- | --- |
| `responses-streaming-and-conditional-requests.md` | Đã review lại toàn bài và tách 6 card cho JSON, redirect, download, stream, stream download và 304/ETag. Mỗi card có tiêu chí kiểm chứng status/header/body riêng; nội dung làm rõ authorization, lazy source, query/memory, proxy buffering, disconnect và private cache scope. |
| `sessions-cookies-redirects-urls.md` | Đã review lại toàn bài và tách 8 card cho session read/write, flash, session rotation/invalidation, cookie, redirect, URL generation và signed URL. Bổ sung session fixation, concurrent driver behavior, Set-Cookie flags, proxy scheme/host, open redirect, replay và authorization boundary. |

Kết quả tĩnh của `/11`: cả hai bài có TOC, overview table, heading không đánh số, code fence cân bằng, mọi code block có `Output:`, mọi card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng; TOC resolve được và không còn placeholder generic. Matrix giữ responses và chuyển sessions lên `api-level-wave-2` ở mức editorial contract. Chưa có runtime evidence trên proxy/browser, session driver concurrency, CDN cache, large streaming, signed URL replay, mail hoặc external client behavior.

## Review riêng nhóm `api-catalog/12-redis-cache-rate-limiting`

| Bài | Kết quả review |
| --- | --- |
| `redis-cache-locks-and-rate-limiting.md` | Đã review lại toàn bài và tách 9 card cho cache store/read-through, distributed lock, lock wait, limiter admission, quota state, retry hint, manual increment và clear. Note được thay bằng tiêu chí kiểm chứng cụ thể về stampede, owner token, stale lock, fencing/idempotency, check-then-act race, double-count, key collision và outage behavior. |

Kết quả tĩnh của `/12`: bài có TOC, overview table, heading không đánh số, 9 API cards, 10 code blocks đều có `Output:`, 11 Markdown alerts, code fence cân bằng, TOC resolve được và không còn placeholder generic. Matrix chuyển bài lên `api-level-wave-2` ở mức editorial contract; Redis concurrency, TTL precision, lock failover, limiter atomicity và outage behavior vẫn cần integration test trên driver production.

## Review riêng nhóm `api-catalog/13-frontend-and-extensibility`

| Bài | Kết quả review |
| --- | --- |
| `package-macros-contracts-and-prompts.md` | Đã review lại toàn bài và tách 4 card cho `macro`, `mixin`, contract interface và prompt input. Nội dung làm rõ global runtime surface, collision/load order, replace/reflection policy, non-functional contract, TTY và secret redaction. |
| `prompts-and-cli.md` | Đã review lại toàn bài và tách 6 card cho `confirm`, text/ask, secret, select, multiselect và search. Note được thay bằng non-TTY tiêu chí kiểm chứng, default safety, exit code, authorization option list, empty/invalid selection và dataset size boundary. |
| `vite-blade-and-frontend-adapters.md` | Đã review lại toàn bài và tách 4 card cho `Vite::asset`, `@vite`, `Vite::content` và `Js::from`; bổ sung frontend adapter boundary. Làm rõ manifest/chunk compatibility, dev server/HMR, inline memory/CSP, props allowlist và browser hydration. |

Kết quả tĩnh của `/13`: cả ba bài có TOC, overview table, heading không đánh số, code fence cân bằng, mọi code block có `Output:`, mọi card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng; TOC resolve được và không còn placeholder generic. Matrix chuyển cả ba lên `api-level-wave-2` ở mức editorial contract. Chưa có runtime/browser evidence trên provider boot order, TTY/CI, manifest rolling deploy, HMR, CSP hoặc frontend hydration.

## Review riêng nhóm `api-catalog/14-local-development-tooling`

| Bài | Kết quả review |
| --- | --- |
| `dusk-and-browser-contracts.md` | Đã review lại toàn bài và tách 5 card cho `visit`, `assertSee`, `waitFor`, `waitUntilMissing` và `screenshot`. Mỗi card có tiêu chí kiểm chứng UI riêng; bổ sung async state, timeout budget, false-positive spinner, browser matrix và PII trong artifact. |
| `sail-pint-tinker-and-envoy.md` | Đã review lại toàn bài và tách 5 card cho Sail, `Process::run`, Pint, Tinker và Envoy task/story. Nội dung làm rõ host/container context, exit code, output/secret, local-vs-production boundary, idempotency, release lock và rollback. |
| `tinker-and-data-inspection.md` | Đã review lại toàn bài và tách 4 card cho environment, database connection, Eloquent query và transaction. Bổ sung explicit environment guard, tenant/PII scope, connection/replica evidence, limited inspection và rollback/external-side-effect boundary. |

Kết quả tĩnh của `/14`: cả 3 bài có TOC, overview table, heading không đánh số, comparison table, references cuối bài, mọi code block có `Output:`, mọi API card có sample ngay sau heading, `Bản chất`, `Khi dùng` và alert riêng; TOC resolve được và không còn generic marker. Matrix chuyển cả ba lên `api-level-wave-2` ở mức editorial contract. Chưa có runtime evidence trên Docker image/driver, SSH/Envoy, Tinker database, browser matrix, asset build hoặc CI resource contention.

## Review riêng nhóm `api-catalog/15-search-indexing`

| Bài | Kết quả review |
| --- | --- |
| `scout-indexing-and-consistency.md` | Đã review lại toàn bài theo lifecycle canonical DB → index projection → search/filter → hydrate/authorize → rebuild/reconciliation. Tách 9 card cho index naming, document projection/admission, search/filter, import/remove, sync suppression, update gate và soft-delete query; note được thay bằng schema migration, PII/N+1, stale authorization, queue ordering, delete resurrection, stampede/drift và privacy erasure tiêu chí kiểm chứng. |

Kết quả tĩnh của `/15`: bài có TOC, overview table, heading không đánh số, comparison table, references cuối bài, 9 API cards, 11 code blocks đều có `Output:`, 12 Markdown alerts, code fence cân bằng, TOC resolve được và không còn placeholder generic. Giữ `api-level-wave-2` ở mức editorial contract; ranking, analyzer, filter semantics, queue ordering, latency và eventual consistency vẫn cần kiểm chứng trên engine/driver production cụ thể.

## Review riêng nhóm `api-catalog/16-external-resilience`

| Bài | Kết quả review |
| --- | --- |
| `http-resilience-timeouts-retries.md` | Đã viết lại từ các card lặp thành 8 API/contract riêng: `connectTimeout()`, `timeout()`, `retry()`, retry callback, `throw()`, `onError()`, `withToken()` và `Http::pool()`. Bổ sung deadline budget, retry classification, idempotency, unknown outcome, partial failure, logging redaction và phân biệt HTTP Client primitive với circuit breaker/bulkhead/compensation. |
| `webhook-signatures-replay-and-reconciliation.md` | Đã tách riêng raw body, HMAC, constant-time compare, transaction, unique inbox key, `afterCommit()`, `ShouldQueue` và reconciliation. Bổ sung signature/timestamp boundary, duplicate-vs-conflict, state transition, queue at-least-once, provider ACK policy và recovery khi side effect mơ hồ. |

Kết quả tĩnh của `/16`: cả 2 bài có TOC, overview table, comparison table, references cuối bài, 8 API cards/bài, 10 code blocks/bài đều có `Output:`, 13 Markdown alerts/bài, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ mô tả chung sang tiêu chí kiểm chứng cụ thể: timeout phase, retry budget, unknown outcome, pool partial failure, raw-byte canonicalization, duplicate-vs-conflict, queue durability và reconciliation idempotency. Cả hai đạt `api-level-wave-2` ở mức editorial contract; timeout thực tế, retry ordering, provider idempotency, queue delivery, signature format và reconciliation vẫn cần runtime/provider integration test trước khi khẳng định production behavior.

## Review riêng nhóm `api-catalog/17-api-representations`

| Bài | Kết quả review |
| --- | --- |
| `resources-json-api-and-contracts.md` | Đã viết lại theo flow model/domain → Resource representation → response envelope → consumer compatibility. Tách riêng 10 API gồm `JsonResource::make()`, `Resource::collection()`, `toArray()`, `when()`, `whenLoaded()`, `whenCounted()`, `mergeWhen()`, `additional()`, `with()` và `response()`; bổ sung relationship loading, N+1 boundary, pagination, metadata, conditional fields, cache headers và breaking-change analysis. |

Kết quả tĩnh của `/17`: bài có TOC, overview table, comparison table, references cuối bài, 10 API cards, 12 code blocks đều có `Output:`, 17 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng cụ thể: allowlist field, khác biệt envelope giữa resource/collection/paginator, lazy-loading guard, aggregate scope, metadata collision và ETag theo authorization/cache scope. Bài đạt `api-level-wave-2` ở mức editorial contract; vẫn cần browser/consumer contract test để kiểm chứng client compatibility, cache behavior và pagination thực tế.

## Review riêng nhóm `api-catalog/18-first-party-auth-frontend`

| Bài | Kết quả review |
| --- | --- |
| `first-party-auth-and-frontend-adapters.md` | Đã tái cấu trúc thành bài chọn stack và phân boundary giữa `Auth::user()`, `Auth::guard()`, `auth` middleware, Inertia props, Livewire action, `wire:model`, Sanctum và Passport. Bổ sung authentication-vs-authorization, tenant scope, public representation và test boundary. |
| `folio-inertia-livewire.md` | Đã tách lifecycle của Folio discovery/`middleware()`, `Inertia::render()`, partial reload, Livewire `mount()`, action, `wire:model` và `dispatch()`. Bổ sung stale state, N+1/query planning, route policy, hydration, double-submit và durable event boundary. |
| `fortify-and-passport-lifecycle.md` | Đã tách `Fortify::authenticateUsing()`, `RateLimiter::for()`, `Password::broker()`, `Password::reset()`, `Passport::actingAs()`, `tokenCan()`, access token và refresh token. Bổ sung password reset/MFA boundary, OAuth delegated trust model, scope-vs-policy, key/expiry/revoke và test limitations. |

Kết quả tĩnh của `/18`: cả 3 bài có TOC, overview table, comparison table, references cuối bài, sample/output riêng cho từng API, code fence cân bằng và không còn placeholder generic. Bài auth/adapters có 9 API cards, 11 code blocks và 15 alerts; bài lifecycle có 8 cards, 10 code blocks và 14 alerts; bài Fortify/Passport có 8 cards, 9 code blocks và 14 alerts. Các note đã chuyển thành tiêu chí kiểm chứng về guard conflict, CSRF/stateful cookie, token revoke, stale hydration, double-submit, account enumeration, refresh-token rotation và scope-vs-policy. Cả ba đạt `api-level-wave-2` ở mức editorial contract; session cookie, CSRF, browser hydration, Livewire concurrency, OAuth key rotation và real client compatibility vẫn cần runtime/browser/provider integration test.

## Review riêng nhóm `api-catalog/19-advanced-database`

| Bài | Kết quả review |
| --- | --- |
| `advanced-query-builder-and-connections.md` | Đã viết lại từ placeholder thành 8 API riêng: `DB::table()`, `selectRaw()`, `whereExists()`, `DB::select()`, `DB::statement()`, `DB::connection()`, `Model::on()` và `useWritePdo()`. Bổ sung phân biệt Eloquent/Query Builder/raw SQL, bindings-vs-identifiers, correlated subquery, driver capability và connection ownership. |
| `transactions-and-read-replicas.md` | Đã tách `DB::transaction()`, manual transaction, `lockForUpdate()`, transaction `attempts`, `useWritePdo()`, `afterCommit()` và outbox. Bổ sung database atomicity, read-after-write, deadlock repeat-safety, queue durability, replica lag và external side-effect boundary. |

Kết quả tĩnh của `/19`: cả 2 bài có TOC, overview table, comparison table, references cuối bài, sample/output riêng cho từng API, code fence cân bằng và không còn placeholder generic. Bài Query Builder có 8 cards, 9 code blocks và 13 alerts; bài transaction/replica có 9 cards, 11 code blocks và 16 alerts. Đã bổ sung tiêu chí kiểm chứng về row shape, identifier allowlist, correlated predicate/index, connection ownership, commit/rollback side effect, deadlock retry, lock scope, replica routing và outbox dedupe. Cả hai đạt `api-level-wave-2` ở mức editorial contract; query plan, lock/isolation, replica lag, driver-specific SQL và queue/outbox failure vẫn cần integration test trên topology production cụ thể.

## Review riêng nhóm `api-catalog/20-configuration-secrets`

| Bài | Kết quả review |
| --- | --- |
| `config-cache-and-secret-lifecycle.md` | Đã viết lại theo lifecycle release: process env/secret manager → `config/*.php` → cache artifact → application boot → long-lived process → runtime read → rotation/restart. Tách `env()`, `config()` đọc/ghi, `configurationIsCached()`, `config:cache`, `config:clear`, worker restart, `Crypt::encryptString()` và dual-read rotation; bổ sung rollback, overlap window, redaction và key-specific semantics. |

Kết quả tĩnh của `/20`: bài có TOC, overview table, comparison table, references cuối bài, 9 API/command cards, 11 code blocks đều có `Output:`, 17 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng về cache build timing, process-local mutation, old/new worker coexistence, artifact version, APP_KEY decrypt window, dual-read usage metric và revoke gate. Giữ `api-level-wave-2` ở mức editorial contract; secret manager injection, cache artifact handling, worker restart, APP_KEY migration và rotation trên production vẫn cần deployment/integration verification.

## Review riêng nhóm `api-catalog/21-performance-capacity`

| Bài | Kết quả review |
| --- | --- |
| `profiling-query-telemetry-and-capacity.md` | Đã viết lại theo flow hypothesis → instrument → evidence → query/worker diagnosis → capacity model → re-measure. Tách `DB::listen()`, `DB::whenQueryingForLongerThan()`, `Benchmark::value()`, `Benchmark::dd()`, `queue:monitor`, `horizon:snapshot`, `EXPLAIN` và percentile/Little’s Law; bổ sung instrumentation overhead, redaction, query plan, queue capacity, retry amplification và SLO boundary. |

Kết quả tĩnh của `/21`: bài có TOC, overview table, comparison table, references cuối bài, 8 API/command/concept cards, 10 code blocks đều có `Output:`, 14 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng về listener overhead, cumulative-vs-single-query budget, benchmark isolation, queue age, snapshot interval, EXPLAIN/cardinality, p95/p99 tail và saturation. Bài đạt `api-level-wave-2` ở mức editorial contract; p95/p99, EXPLAIN ANALYZE, lock wait, queue throughput và capacity limit vẫn cần load/integration test trên workload và topology production.

## Review riêng nhóm `api-catalog/22-data-lifecycle`

| Bài | Kết quả review |
| --- | --- |
| `retention-pruning-and-maintenance.md` | Đã viết lại theo flow retention policy → candidate query → dry-run → claim/batch → archive/delete → external cleanup → verify/reconcile. Tách `prunable()`, `model:prune`, `--pretend`, `Prunable`, `MassPrunable`, `chunkById()`, `eachById()`, `forceDelete()`, `withoutEvents()` và scheduler overlap control; bổ sung legal hold, recovery, event semantics, checkpoint, idempotency và destructive-operation guardrails. |

Kết quả tĩnh của `/22`: bài có TOC, overview table, comparison table, references cuối bài, 10 API/command/concept cards, 12 code blocks đều có `Output:`, 16 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng về legal-hold predicate, run ID/partial progress, pretend race, event-vs-bulk semantics, keyset checkpoint, item-level retry, hard-delete recovery, event replacement và scheduler lock expiry. Bài đạt `api-level-wave-2` ở mức editorial contract; destructive run, backup restore, legal hold, object/search cleanup và partial failure vẫn cần integration/runbook verification trước production.

## Review riêng nhóm `api-catalog/23-upgrade-compatibility`

| Bài | Kết quả review |
| --- | --- |
| `upgrade-and-compatibility-checklist.md` | Đã viết lại theo chiến lược expand → deploy tolerant reader → backfill/verify → dual-read/dual-write → drain → contract cleanup. Tách `composer check-platform-reqs`, `composer validate --strict`, `migrate --pretend`, `Schema::table()`, `config:cache`, `route:cache`, `queue:restart`, backward-compatible queued job và expand/contract; bổ sung old/new process coexistence, schema rollback boundary, artifact timing và canary evidence. |

Kết quả tĩnh của `/23`: bài có TOC, overview table, comparison table, references cuối bài, 9 API/command/strategy cards, 11 code blocks đều có `Output:`, 15 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng về runtime gate, lock/DDL limitation, old/new schema, config/route artifact, worker restart, queued payload replay và expand/contract mismatch. Giữ `api-level-wave-2` ở mức editorial contract; migration lock, queue payload replay, config artifact, browser asset cache, provider compatibility và rollback thực tế vẫn cần staging/production-like verification.

## Review riêng nhóm `api-catalog/24-security-abuse-controls`

| Bài | Kết quả review |
| --- | --- |
| `threat-model-and-abuse-controls.md` | Đã viết lại theo ma trận threat → actor/path → asset → control → evidence. Tách `$this->authorize()`, `$request->validate()`, `URL::temporarySignedRoute()`, `$request->hasValidSignature()`, `RateLimiter::for()`, `Limit::perMinute()`, `Http::timeout()` và `Http::preventStrayRequests()`; bổ sung IDOR, cross-tenant, replay, SSRF, resource exhaustion, log leakage và test evidence. |

Kết quả tĩnh của `/24`: bài có TOC, overview table, threat matrix, comparison table, references cuối bài, 10 API/control cards, 11 code blocks đều có `Output:`, 16 Markdown alerts, code fence cân bằng và không còn placeholder generic. Đã bổ sung card cho request/body/file caps và redaction/audit evidence; các note chuyển thành tiêu chí kiểm chứng về cross-tenant denial, replay/nonce, quota fairness, fixed-window burst, SSRF redirect/private-IP, payload expansion và secret leakage. Bài đạt `api-level-wave-2` ở mức editorial contract; egress firewall, cache-backed limiter behavior, signed-link replay, upload/body limits và incident telemetry vẫn cần security/integration test trên topology thật.

## Review riêng nhóm `api-catalog/25-application-bootstrap`

| Bài | Kết quả review |
| --- | --- |
| `bootstrap-providers-and-starter-kit-boundaries.md` | Đã viết lại theo composition root → provider lifecycle → request pipeline → deferred loading → starter-kit verification. Tách `Application::configure()`, `withProviders()`, `withMiddleware()`, `withExceptions()`, `register()`, `boot()`, `DeferrableProvider::provides()`, `singleton()`/`scoped()` và starter-kit generated code; bổ sung provider order, CLI/queue/Octane boundary, middleware/exception contract và state leakage. |

Kết quả tĩnh của `/25`: bài có TOC, overview table, comparison table, references cuối bài, 9 API/contract cards, 11 code blocks đều có `Output:`, 14 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng về composition graph, duplicate provider discovery, middleware order, exception/reporting contract, side-effect-free registration, deferred binding index, worker state leakage và generated-code verification. Bài đạt `api-level-wave-2` ở mức editorial contract; provider discovery/order, middleware priority, config/route cache, Octane/queue lifecycle và generated auth flow vẫn cần runtime/smoke/integration verification.

## Review riêng nhóm `api-catalog/26-queue-orchestration`

| Bài | Kết quả review |
| --- | --- |
| `chains-batches-and-workflow-state.md` | Đã viết lại theo hai execution model chain tuần tự và batch fan-out. Tách `Bus::chain()`, chain `catch()`, `Bus::batch()`, `allowFailures()`, `then()`, batch `catch()/finally()`, `cancel()/cancelled()`, `add()`, progress/failed metrics và `SkipIfBatchCancelled`; bổ sung at-least-once delivery, partial failure, cancellation race, dynamic fan-out, callback idempotency và persisted workflow state. |

Kết quả tĩnh của `/26`: bài có TOC, overview table, comparison table, references cuối bài, 11 API/contract cards, 12 code blocks đều có `Output:`, 16 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng về chain ordering, callback dedupe, batch partial state, queue-vs-business completion, cancellation race, dynamic fan-out quota, progress semantics và skip/compensation boundary. Bài đạt `api-level-wave-2` ở mức editorial contract; worker crash, callback retry, cancellation race, queue visibility, dynamic fan-out và external side-effect reconciliation vẫn cần queue integration/load test.

## Review riêng nhóm `api-catalog/27-events-observers`

| Bài | Kết quả review |
| --- | --- |
| `model-events-observers-and-dispatch.md` | Đã tách riêng `creating`, `created`, `updating`, `updated`, `Model::observe()`, `saveQuietly()`, `withoutEvents()`, `ShouldHandleEventsAfterCommit`, domain `event()` và `dispatchAfterResponse()`. Bổ sung bulk-write gap, dirty/changed semantics, observer registration, rollback boundary, after-commit, at-least-once listener, outbox và external side-effect safety. |

Kết quả tĩnh của `/27`: bài có TOC, overview table, comparison table, references cuối bài, 10 API/contract cards, 12 code blocks đều có `Output:`, 16 Markdown alerts, code fence cân bằng và không còn placeholder generic. Các card đã chuyển từ note chung sang tiêu chí kiểm chứng về rollback sau model event, bulk/raw write gap, dirty/changed snapshot, duplicate observer registration, quiet-mode replacement path, after-commit retry, event payload version và lost work sau response. Bài đạt `api-level-wave-2` ở mức editorial contract; bulk/raw write paths, nested transaction, worker retry, observer recursion và provider failure vẫn cần integration/runtime test.

## Backlog ưu tiên

1. Các bài security/integration: authentication, CSRF/CORS, threat model, Scout consistency và package OAuth.
2. Các bài runtime/data: query-write, relationships, queues/cache, testing fakes và configuration lifecycle.
3. Các bài package/tooling/frontend: AI SDK, Reverb, Octane/Horizon, Dusk, Vite, Fortify/Passport và Prompts.

Mỗi batch tiếp theo chỉ được chuyển sang `api-level-wave-2` sau khi review thủ công từng API, không đánh dấu theo số lượng heading hoặc số dòng.

## Giới hạn bằng chứng

Ví dụ trong catalog chưa chạy trong ứng dụng của repo. Review hiện kiểm tra tĩnh về cấu trúc, contract được mô tả trong tài liệu và tính nhất quán nội dung; chưa khẳng định behavior runtime, DB driver, queue worker, browser, proxy hay provider production.
