# Ranh giới API Laravel: validation, quyền, serialization và phiên bản

> Laravel 13.44.1 · PHP 8.3+ · Đối chiếu docs 13.x ngày 29-11-2026 · Ví dụ là mô hình hướng dẫn, chưa chạy trong ứng dụng của repo.

> **Phạm vi bài học:** thiết kế HTTP contract từ authn/authz qua input, invariant, serialization tới compatibility và abuse controls. Chi tiết từng Form Request, Resource, paginator và middleware nằm trong [API Catalog · HTTP/Security](../../api-catalog/02-http-security/validation-and-requests.md); xem [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Ranh giới HTTP là hợp đồng công khai

Controller không nên biến request thành thao tác Eloquent trực tiếp theo kiểu “lấy hết input rồi `Model::create()`”. Ranh giới API cần bảo đảm: danh tính đã xác thực, quyền trên tài nguyên, input đã chuẩn hóa/validate, quy tắc nghiệp vụ áp dụng, persistence an toàn và response chỉ công khai dữ liệu được phép.

```mermaid
flowchart LR
    A[HTTP request] --> B[Authenticate]
    B --> C[Authorize resource/action]
    C --> D[Validate + normalize input]
    D --> E[Use case / transaction]
    E --> F[API Resource / serializer]
    F --> G[Versioned response contract]
```

Thứ tự cụ thể có thể khác do middleware, Form Request và route binding; điều quan trọng là không cho phép một tầng bỏ qua kiểm tra của tầng khác. Validation nói input có đúng hình dạng/range không; authorization nói actor được làm gì; domain rule quyết định trạng thái nghiệp vụ có cho phép không.

## Form Request tách input và quyền

Không tin route parameter chỉ vì binding thành công: model có thể thuộc tenant khác. `authorize()` cần policy/resource scope phù hợp. Nếu quyền dùng tenant context phức tạp, cân nhắc route binding scoped và policy; không đưa mọi quyết định vào rule validator.

Form Request có thể gom phần authorization và validation tại HTTP boundary, nhưng không thay policy scope, tenant isolation hay state check trong use case. Tra method, typed input và các shorthand validation tại [Validation/Request catalog](../../api-catalog/02-http-security/validation-and-requests.md).

Dùng `$request->validated()` hoặc `$request->safe()` làm input boundary. Tránh `$request->all()` khi truyền vào mass assignment; client có thể gửi field nội bộ như `role`, `owner_id`, `price`, `status` dù UI không hiển thị chúng.

## Validate, normalize và domain invariants

- Kiểm tra shape, kiểu, length, enum/allowlist, file size/content và quan hệ tồn tại.
- Phân biệt `sometimes`, `nullable`, `required` và `prohibited`; empty string có thể được middleware chuẩn hóa thành null.
- Validation `exists`/`unique` không loại bỏ race; DB constraint vẫn là lớp invariant cuối.
- Validation không thay authorization hoặc state transition check trong transaction.
- Với input số có thể rất lớn/biểu diễn scientific notation, giới hạn digit/range theo nghiệp vụ và dùng `bail` trước các rule so sánh tốn tài nguyên. Laravel 13.44.1 có bản vá numeric validation resource exhaustion; vẫn cần bounds để bảo vệ ứng dụng, DB và downstream.
- Normalize canonical form trước idempotency hash; tránh hash hai representation khác nhau của cùng command.
- Với money, dùng integer minor units/decimal strategy nhất quán; không tin giá client gửi.

## API Resource: allowlist đầu ra

Resource là allowlist có chủ đích; thêm field cần đánh giá PII, authorization, compatibility và query cost. Chỉ serialize relation đã được query plan tải và authorize; không để response công khai phụ thuộc ngầm vào toàn bộ model. Ví dụ `whenLoaded`, conditional fields và wrapping thuộc [Resources catalog](../../api-catalog/01-eloquent-database/resources-filesystem-and-db-observability.md).

Nếu client cần specification JSON:API, chọn format đó có chủ đích và version contract; đừng trộn format với JSON Resource riêng. Chi tiết support/discovery ở [bài Laravel 13 lesser-known APIs](../../api-catalog/07-laravel-13-additions/laravel-13-lesser-known-apis.md).

## Error contract

Lỗi HTTP cần ổn định và không làm rò stack trace/SQL/internal host. Định nghĩa response cho validation (thường 422 JSON), authentication, authorization, not-found, conflict/idempotency, rate limit, dependency unavailable và unexpected error. Dùng error code máy đọc được cùng request/correlation ID; message có thể localize nhưng không làm client phụ thuộc vào văn bản tự do. [HTTP idempotency lab](../../examples/labs/api-idempotency/README.md) thực hành retry command; [webhook security lab](../../examples/labs/webhook-security/README.md) tách trust của provider khỏi session auth.

Một exception domain không nhất thiết tự biết HTTP status. Ánh xạ tại HTTP boundary/exception renderer; CLI/queue boundary có thể xử lý cùng lỗi bằng retry/fail khác. Không trả 200 cho lỗi nghiệp vụ rồi nhét error status vào body nếu API contract không quy định rõ.

## Versioning và compatibility

- Thay đổi additive không luôn an toàn: field mới có thể phá client strict parser; enum mới có thể phá switch exhaustive.
- Không đổi semantics field/status âm thầm. Document deprecation window, migration path và owner/client telemetry.
- Version bằng path/header/media type theo một chính sách nhất quán; tránh version từng endpoint thiếu kế hoạch sunset.
- Contract test khóa schema cần thiết; consumer/provider compatibility test cho client quan trọng.
- Paginate collection, đặt giới hạn page size và dùng stable ordering/cursor khi dataset lớn hoặc thay đổi liên tục.

### Cursor pagination và hợp đồng ổn định

Cursor phù hợp tập dữ liệu lớn/thay đổi liên tục khi có thứ tự ổn định và unique tie-breaker. Sort key cần deterministic; nếu `created_at` trùng, thêm khóa duy nhất để tạo thứ tự toàn phần. Cursor là opaque implementation detail: không để client sửa raw key/SQL; giới hạn page size ở server và không hứa cursor tồn tại vĩnh viễn qua thay đổi schema/sort.

Cursor phù hợp tập dữ liệu lớn/thay đổi liên tục nếu sort tạo thứ tự toàn phần ổn định và page size bị giới hạn phía server. Nó không cung cấp total count như offset pagination; chọn theo UX/consistency, không chỉ theo kích thước bảng. API và caveat cursor nằm trong [Pagination catalog](../../api-catalog/01-eloquent-database/pagination-and-query-navigation.md).

### Conditional request và cache representation

Với GET có representation ổn định, `ETag`/`Last-Modified` và conditional headers có thể giảm truyền tải; với write, `If-Match` có thể làm precondition chống lost update nếu API map mismatch thành 412. Validator phải gắn với representation/version thực tế, không chỉ timestamp có độ phân giải thấp. Với response phụ thuộc user/tenant hoặc `Accept`, cấu hình cache key, `Cache-Control: private` và `Vary` đúng để proxy/CDN không dùng lại dữ liệu cá nhân giữa principal.

## Authorization, rate limit và URL ký

Rate limit theo identity/action risk: user ID cho endpoint tài khoản, IP cho anonymous abuse, kết hợp key khi cần; tránh chỉ IP với NAT/shared clients hoặc chỉ user ID trước authentication. Chọn cache store có atomic behavior trong topology đa node và trả `Retry-After`/quota metadata phù hợp.

Signed URL xác nhận URL không bị sửa và có thể giới hạn thời gian; nó không tự chứng minh user identity, quyền hiện tại hay quyền truy cập private file vô hạn. Với thao tác nhạy cảm, vẫn kiểm tra authorization/state và bảo vệ chống replay nếu nghiệp vụ cần.

## Upload và response streaming

Giới hạn body ở reverse proxy/web server lẫn app; validate MIME/content, kích thước, loại tệp và quota. Server tự sinh path; lưu private; không dùng tên file làm đường dẫn. Xóa file và commit DB không atomic: cần cleanup job và reconciliation orphan/missing object.

Download private cần authorization trước khi tạo URL tạm thời. Signed URL có thể bị forward; TTL ngắn, scope resource cụ thể, tránh log đầy đủ URL/token. Stream file lớn; không đọc toàn bộ vào memory.

## Checklist review endpoint

1. Ai là actor? Guest, owner, tenant member, admin và service account có khác quyền không?
2. Input nào client không được điều khiển? Có bị mass assignment không?
3. Invariant nào cần DB constraint/transaction/lock thay vì validate trước?
4. Response có lộ hidden fields, relation chưa được authorize hoặc dữ liệu nhạy cảm không?
5. Retry client có tạo duplicate? Có idempotency key cho command có side effect không?
6. Rate limit, payload cap, pagination, timeout và abuse path đã xét chưa?
7. Contract/error/version/deprecation có được test và quan sát qua telemetry chưa?

## Nguồn mã và tài liệu

- `Illuminate\Foundation\Http\FormRequest`, validator factory và `ValidationException`.
- `Illuminate\Auth\Access\Gate`, policy discovery và `AuthorizationException`.
- `Illuminate\Http\Resources\Json\JsonResource` và JSON:API resource classes trong framework 13.x.
- [Validation](https://laravel.com/docs/13.x/validation) · [Authorization](https://laravel.com/docs/13.x/authorization) · [Eloquent Resources](https://laravel.com/docs/13.x/eloquent-resources)
- [Pagination và cursor pagination](https://laravel.com/docs/13.x/pagination#cursor-pagination) · [HTTP caching semantics (RFC 9111)](https://www.rfc-editor.org/rfc/rfc9111) · [Conditional requests (RFC 9110)](https://www.rfc-editor.org/rfc/rfc9110#name-conditional-requests)
- [Release notes Laravel 13](https://laravel.com/docs/13.x/releases) · [Rate Limiting](https://laravel.com/docs/13.x/rate-limiting) · [Signed URLs](https://laravel.com/docs/13.x/urls#signed-urls) · [File Storage](https://laravel.com/docs/13.x/filesystem)
- Liên kết chủ đề: [routing/middleware](../04-routing-middleware/README.md), [application systems](../06-application-systems/README.md), [testing](../09-testing-strategy/README.md), [reliable workflows](../10-reliable-workflows/README.md).
