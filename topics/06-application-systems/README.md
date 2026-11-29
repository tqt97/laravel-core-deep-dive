# Hệ thống ứng dụng Laravel 13

> Ưu tiên Laravel 13.44.1 · PHP 8.3+ · Docs/source đối chiếu ngày 29-11-2026. Nhánh `13.x` là rolling; pin với `composer.lock` của ứng dụng trước khi kết luận. Laravel 12 được ghi chú nơi semantics tương đồng.

> **Phạm vi bài học:** ghép auth, events, queues, cache và storage thành luồng nghiệp vụ có failure/retry rõ ràng. Bảng API/attributes và cấu hình từng package thuộc [API Catalog · Queue/Events](../../api-catalog/03-queues-events/queues-and-cache.md) và các bài first-party; xem [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Bức tranh tổng thể

Auth, event, queue, cache, filesystem, mail, scheduler và logging là các subsystem có hợp đồng riêng nhưng thường được ghép trong cùng một luồng nghiệp vụ. Hãy phân loại rõ: dữ liệu nào là nguồn sự thật, thao tác nào đồng bộ, thao tác nào bất đồng bộ, retry tạo side effect gì, và ai chịu trách nhiệm quan sát lỗi.

```mermaid
sequenceDiagram
    participant H as HTTP / Controller
    participant P as Policy
    participant DB as Database transaction
    participant Q as Queue
    participant W as Worker
    participant M as Mail / external service
    H->>P: authorize(user, order, action)
    P-->>H: allowed
    H->>DB: update order + insert outbox/job intent
    DB-->>H: commit
    H->>Q: dispatch after commit
    Q-->>W: reserve job
    W->>DB: reload current state / idempotency check
    W->>M: perform side effect
    M-->>W: success or transient failure
    W-->>Q: acknowledge / release / fail
```

Outbox row và queue dispatch không tự đồng nghĩa: outbox ghi ý định gửi cùng transaction; publisher chuyển nó sang queue. Nếu chỉ dispatch `afterCommit`, job không đọc uncommitted data nhưng vẫn có khoảng hở giữa commit và enqueue nếu tiến trình dừng đột ngột.

## Xác thực và phân quyền

**Authentication** xác định principal; **authorization** quyết định principal có thể làm hành động nào trên resource nào. Guard chọn cách xác thực request (ví dụ session/token); provider lấy user từ nơi lưu trữ. Guard không tự là policy.

Với cookie/session web, xem CSRF, session fixation, logout/session invalidation và rate limit cho credential endpoints. Với API token, quản lý ability, expiry/revocation và rò token. Không tự viết password hashing; dùng Hash facade/framework auth. Chỉ tin user identity sau khi middleware/guard đã xác thực.

Laravel 13 chuẩn hóa middleware `PreventRequestForgery`: request nguồn gốc hợp lệ có thể được chấp nhận; nếu kiểm tra origin không xác nhận request, chế độ mặc định tiếp tục so CSRF token. Tùy chọn origin-only đổi semantics và có thể trả 403 khi origin không đạt. Đối chiếu middleware trong skeleton/app và client web trước khi cấu hình ngoại lệ; không tắt bảo vệ toàn cục để chữa lỗi một webhook/API cụ thể.

Policy gom quyền theo model/resource; Gate phù hợp quyền không gắn trực tiếp với một model cụ thể. Controller gọi `$this->authorize('update', $order)` hoặc `Gate::authorize(...)`; exception thành 403 ở HTTP boundary. Authentication failure thường là 401 hoặc redirect theo guard/request negotiation. Luôn kiểm tra tenant/owner scope trong query và policy; ID khó đoán không phải authorization.

### Chọn session, Sanctum hay Passport

| Nhu cầu | Lựa chọn thường phù hợp | Mô hình credential |
|---|---|---|
| Browser app cùng hệ thống / first-party SPA | Session cookie; Sanctum stateful SPA khi frontend tách subdomain nhưng cùng top-level domain | Cookie session + CSRF; SPA không phát bearer token |
| Personal access token cho mobile, CLI hoặc tích hợp đơn giản | Sanctum API tokens | Bearer token lưu dưới dạng hash, abilities giới hạn scope, expiry/revoke theo policy |
| Ứng dụng cần OAuth 2.0 grants/client ecosystem | Passport | OAuth authorization/token flow; client credentials phù hợp machine-to-machine |

Sanctum abilities là scope coarse-grained, không thay Policy/Gate kiểm tra quyền trên record và tenant. Request first-party SPA được Sanctum xem như có mọi ability; vẫn phải authorize thao tác theo user/resource. Không dùng personal access token cho SPA first-party khi cookie session/CSRF phù hợp hơn. Chọn Passport khi thật sự cần OAuth2; password grant không được khuyến nghị. Bearer token là secret có thể bị replay: chỉ gửi qua TLS, không ghi log, cấp expiry tối thiểu cần thiết và hỗ trợ revoke/rotate.

## Event: thông báo trong ứng dụng, không phải transaction

Event mô tả điều đã xảy ra; listener phản ứng với event. Listener đồng bộ chạy trong call path, tăng latency và có thể làm request lỗi. Listener queued rời khỏi call path nhưng thêm eventual consistency, retry và vận hành worker. Event dispatch trước transaction commit có thể khiến listener không đọc thấy dữ liệu mới hoặc gửi thông báo cho thao tác sau đó rollback. Dùng after-commit behavior khi phù hợp.

Tránh phát event cho mọi thay đổi persistence nếu điều đó làm domain behavior bị ẩn. Domain event cần tên rõ, payload nhỏ/versionable, không đóng gói object request/service lớn. Xác định listener có thể chạy nhiều lần không.

## Queue: nhận việc → xử lý → xác nhận/nhả/thất bại

Job payload cần serialize được và nên mang định danh, không snapshot nhạy cảm/khổng lồ. Khi xử lý, nạp lại state cần thiết và kiểm tra trạng thái hiện hành. Worker có thể xử lý lại job sau timeout/crash; thiết kế handler idempotent. Đừng hứa exactly-once dựa trên `ShouldBeUnique`: unique lock giảm enqueue trùng theo key/lifetime/cache driver, còn side effect handler vẫn cần idempotency.

| Câu hỏi thiết kế | Quyết định cần đưa ra | Failure cần tính đến |
| --- | --- | --- |
| Có thể xử lý cùng thông điệp lần nữa không? | Idempotency key/invariant và nơi lưu kết quả đã xử lý | Worker chết sau side effect nhưng trước ACK |
| Khi nào retry dừng? | Deadline nghiệp vụ, retry budget và phân loại lỗi transient/permanent | Retry vô hạn, quota cạn hoặc lặp lỗi vĩnh viễn |
| Hai worker có thể chạm cùng aggregate không? | Partition/ordering hoặc coordination có lease | Lease hết hạn trong khi worker cũ vẫn chạy |
| Mất message có chấp nhận được không? | Queue thường hay transactional outbox | Commit DB thành công nhưng publish bị mất |
| Payload có được lưu lâu/dễ đọc không? | Chỉ gửi ID/version tối thiểu; xác định retention/secret policy | Dữ liệu nhạy cảm tồn tại trong broker/failed-job store |

`afterCommit` ngăn job chạy trước khi transaction mở được commit. Nếu phải đảm bảo intent không mất giữa DB và broker, dùng transactional outbox; publisher và consumer cần chịu được gửi/nhận lặp.

Timeout là một ngân sách phối hợp, không phải một con số độc lập: đặt timeout của HTTP client/provider thấp hơn timeout job; timeout worker thấp hơn `retry_after`/visibility timeout đủ vài giây để worker cũ dừng trước khi broker giao lại. Nếu `retry_after` ngắn hơn thời gian job còn chạy, hai worker có thể xử lý cùng payload đồng thời. Dù cấu hình đúng vẫn cần idempotency vì process có thể chết sau side effect trước ACK.

```text
provider request timeout < job timeout < queue retry_after / visibility timeout
```

SQS quản lý visibility timeout phía queue, không dùng `retry_after` như các connection thông thường; đối chiếu driver và dashboard. Với job có nhiều lần gọi downstream, cộng cả retry/backoff vào deadline nghiệp vụ để job không tiếp tục tạo tác động sau khi reservation hoặc authorization đã hết hạn.

Laravel có API để định tuyến, giới hạn retry, timeout, debounce và tính worker crash; các attribute/precedence thay đổi theo release. Tra chữ ký cùng caveat tại [Queue và cache catalog](../../api-catalog/03-queues-events/queues-and-cache.md). Về mặt thiết kế, các API này chỉ điều khiển scheduling/attempt; chúng không cung cấp exactly-once cho side effect.

## Cache: tăng tốc, lock và làm mất hiệu lực

`Cache::remember` phù hợp dữ liệu có thể tái tạo, TTL rõ và chiến lược invalidation. Cache không phải nguồn dữ liệu chính cho invariant tiền/tồn kho nếu mất cache làm sai nghiệp vụ. Key cần tenant/version/context phù hợp; tránh chứa PII hoặc secrets.

`Cache::lock` là distributed coordination dựa trên khả năng atomic lock của driver. Dùng timeout hữu hạn, token ownership, release an toàn và xử lý process chết/lease hết hạn. Lock cache không thay unique constraint hay transaction DB. Cache stampede có thể giảm bằng lock hoặc stale-while-revalidate theo API version, nhưng phải đo latency/availability thực tế.

## Filesystem và mail

Storage facade trừu tượng disk local/cloud. Validate kích thước/MIME/nội dung upload; tên file do server tạo; private disk mặc định cho dữ liệu riêng; URL tạm thời có hạn sử dụng và không thay authorization ở mọi bước. Stream file lớn thay vì tải toàn bộ vào RAM. Xóa file và ghi DB là hai hệ thống riêng: cần cleanup/retry/orphan policy. Xem [secure file upload lab](../../examples/labs/secure-file-uploads/README.md) cho quarantine/scan/download.

Mail có thể gửi đồng bộ hoặc queue. Render/validate dữ liệu trước khi xếp job; không gửi trước khi giao dịch chứa dữ liệu liên quan commit. Không log toàn bộ nội dung mail, token reset hoặc dữ liệu cá nhân. Sandbox/fake mail trong test; production cần provider credentials, retry/quota và bounce/delivery observability.

Chuyển file giữa storage disks và migration kiểu read-through đều là workflow nhiều bước, không cùng transaction với database. Lập kế hoạch xử lý duplicate/orphan, retry, key bất biến và kiểm kê cutover; chi tiết driver, stream và promotion options nằm trong [Resources/Filesystem catalog](../../api-catalog/01-eloquent-database/resources-filesystem-and-db-observability.md).

### Mercure trong Laravel Echo

Realtime notification là tín hiệu để client refresh state, không phải event log bền vững. Browser có thể offline, reconnect hoặc bỏ lỡ message; giữ nguồn dữ liệu chuẩn ở server và cung cấp API reconciliation. Mercure/Echo channel setup, auth và sync/async publish được tra tại [Broadcasting catalog](../../api-catalog/03-queues-events/broadcasting-and-realtime.md).

## Laravel AI SDK: provider theo cấu hình runtime

Ứng dụng nhiều tenant cần chọn provider/model từ cấu hình server được allowlist; không đưa credentials vào request-controlled config, queue payload, log hay prompt. Queued agent phải tái tạo quyền truy cập secret trong worker và áp quota/budget theo tenant. API runtime provider, failover và tool safety nằm trong [Laravel AI SDK catalog](../../api-catalog/06-first-party-packages/laravel-ai-sdk.md).

## Scheduler

Laravel scheduler thường cần một cron của hệ thống gọi `php artisan schedule:run` mỗi phút. `withoutOverlapping()` dùng cache lock với TTL; `onOneServer()` cần cache driver hỗ trợ và các node dùng chung cache. Mỗi task cần timeout, logging, idempotency/catch-up strategy. Timezone/DST có thể làm task chạy hai lần hoặc bỏ lỡ; ưu tiên UTC nếu yêu cầu cho phép, nếu không ghi rõ timezone và test DST.

## Ghi log và khả năng quan sát

Log event có cấu trúc và correlation/request/job ID; không ghi password, access token, session cookie hay dữ liệu nhạy cảm. Metric cần phân biệt request latency/error, queue wait/processing/failures, DB latency/query count, scheduler missed/overlap và external provider failures. Alert theo user impact/SLO thay vì mọi exception.

Log không thay metrics/traces, và metric không thay event audit. Audit record cần retention/tamper policy riêng; log application thường có thể bị rotate/xóa. Production `APP_DEBUG=false`; secrets qua secret manager/environment injection, config cache không được đóng gói secret vào public artifact.

## Bản đồ mã nguồn Laravel 13

| Subsystem | Điểm bắt đầu | Trace tiếp |
| --- | --- | --- |
| Auth | `Illuminate\Auth\AuthManager`, guard/provider contracts | Middleware, session/token guard, user provider |
| Authorization | `Illuminate\Auth\Access\Gate` | Policy discovery, response/exception mapping |
| Events | `Illuminate\Events\Dispatcher` | Listener resolution, queued listener path |
| Queue dispatch | `Illuminate\Bus\Dispatcher`, queue contracts | Connection/driver push, payload creation |
| Worker | `Illuminate\Queue\Worker` | Reserve, timeout, attempts, ack/release/fail |
| Cache | `Illuminate\Cache\Repository`, lock contracts | Store/driver atomic operations |
| Filesystem | `Illuminate\Filesystem\FilesystemManager` | Disk adapter and Flysystem driver |
| Mail | `Illuminate\Mail\Mailer`, mail manager | Transport, queued mail path |
| Scheduler | `Illuminate\Console\Scheduling\ScheduleRunCommand` | Due events, mutex, execution/output |
| Logging | `Illuminate\Log\LogManager` | Channel configuration and Monolog handlers |

Các symbol là điểm vào, không khẳng định toàn bộ call graph hoặc API nội bộ ổn định. Theo source 13.x và test tương ứng tại `vendor` đúng patch release.

## Lab

[Queue sau commit, job idempotent và kiểm soát lỗi](../../examples/labs/production-systems/README.md) thực hành queued job có `ShouldBeUnique`, retry, failed job và test fake; hướng dẫn so sánh dispatch trước/sau commit. Lab không cấu hình hạ tầng production.

## Tự kiểm tra

1. Một request đã xác thực nhưng không sở hữu order được phép đọc không? Chỉ ra policy/query scope.
2. Worker chết sau khi gửi email nhưng trước khi acknowledge thì điều gì xảy ra? Handler xử lý được lặp chưa?
3. `ShouldBeUnique` bảo vệ enqueue nào, và invariant nào vẫn cần unique index?
4. Queue worker chạy với cache/file driver riêng từng container có đảm bảo unique lock toàn cụm không?
5. Nếu task chạy hai lần hoặc bị DST skip, hệ thống tự phục hồi được không?

## Tài liệu Laravel 13

- [Authentication](https://laravel.com/docs/13.x/authentication) · [Authorization](https://laravel.com/docs/13.x/authorization) · [Events](https://laravel.com/docs/13.x/events)
- [Sanctum](https://laravel.com/docs/13.x/sanctum) · [Passport](https://laravel.com/docs/13.x/passport)
- [Queues](https://laravel.com/docs/13.x/queues) · [Cache](https://laravel.com/docs/13.x/cache) · [Filesystem](https://laravel.com/docs/13.x/filesystem)
- [Mail](https://laravel.com/docs/13.x/mail) · [Scheduling](https://laravel.com/docs/13.x/scheduling) · [Logging](https://laravel.com/docs/13.x/logging)
- [Broadcasting và Mercure](https://laravel.com/docs/13.x/broadcasting) · [Filesystem read-through](https://laravel.com/docs/13.x/filesystem#read-through-filesystems) · [Object storage migration design](https://laravel.com/blog/object-storage-migrations-with-laravels-read-through-filesystem)
- [Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk) · [Framework changelog](https://laravel.com/framework/docs/changelog)
