# Laravel Core Deep Dive

Tài liệu học Laravel từ cơ chế nền tảng đến cách áp dụng trong ứng dụng thực tế. Trọng tâm là lần theo request, đọc source có mục tiêu, hiểu pattern và API framework, rồi tự kiểm chứng bằng ví dụ và test.

> Hướng đến PHP developer đã biết Laravel cơ bản. Tài liệu viết bằng tiếng Việt, ưu tiên Laravel 13.44.1 (PHP 8.3+) theo lần rà soát ngày 29-11-2026; Laravel 12 là tham chiếu tương thích có chọn lọc. Xem [ma trận phiên bản](docs/VERSION_MATRIX.md) và pin theo `composer.lock` của ứng dụng.

## Mục tiêu

- Giải thích được flow từ `public/index.php` tới response.
- Lần từ hành vi quan sát được tới class/method trong `laravel/framework`.
- Hiểu container, provider, routing, middleware, Eloquent, transaction, queues và các abstraction chính.
- Thiết kế ranh giới tenant xuyên request, persistence, queue, cache và storage.
- Chọn API Laravel đúng ý nghĩa: ví dụ `findOrFail` khi không có bản ghi là lỗi nghiệp vụ/404; không nhầm với `firstOrCreate` hoặc transaction.

## Bắt đầu nhanh

1. Chọn mục tiêu trong [lộ trình học](roadmap/LEARNING_PATH.md).
2. Đọc bài cơ chế tương ứng trong [34 topics](topics/README.md); topic trả lời “vì sao” và giải thích flow, invariant, trade-off.
3. Thực hành tại [thư viện 32 examples](examples/README.md) trong một ứng dụng Laravel đúng phiên bản/driver.
4. Tra [68 bài API](api-catalog/README.md) khi cần method, shorthand, semantics hoặc khác biệt version/driver/package.
5. Ghi lại giả thuyết, source path, quan sát và giới hạn chưa xác minh theo [quy trình đọc source](docs/SOURCE_CODE_STUDY_METHOD.md).

## Cấu trúc

```text
roadmap/       lộ trình và kế hoạch theo giai đoạn
topics/        các chủ đề: cơ chế, kiến trúc, invariant, failure mode
api-catalog/   68 bài tra API, chia thành 27 nhóm; có README cho từng nhóm
examples/      32 kịch bản thực hành theo mục tiêu, cấp độ và dependency
docs/          phương pháp đọc source, glossary, nguồn, version và ranh giới nội dung
```

## Điều hướng theo nhu cầu

| Muốn học/tra cứu | Bắt đầu tại |
| --- | --- |
| Theo thứ tự và mức độ kiến thức | [Learning path](roadmap/LEARNING_PATH.md) |
| Cơ chế framework, kiến trúc và failure model | [Topics index](topics/README.md) |
| API, shorthand, ví dụ gọi hàm và caveat | [API Catalog](api-catalog/README.md) · [Quick reference](api-catalog/QUICK_REFERENCE.md) |
| Bài thực hành có setup và bước quan sát | [Examples index](examples/README.md) |
| Cách trace hành vi về framework source | [Source study method](docs/SOURCE_CODE_STUDY_METHOD.md) |
| Định nghĩa thuật ngữ | [Glossary](docs/GLOSSARY.md) |
| Chọn tài liệu chuẩn giữa topics/catalog/examples | [Content boundaries](docs/CONTENT_BOUNDARIES.md) |
| Hiểu kiến trúc và quy tắc mở rộng repo | [Content architecture](docs/CONTENT_ARCHITECTURE.md) |
| Kiểm tra miền nào đã đủ sâu và miền nào còn backlog | [Coverage matrix](docs/COVERAGE_MATRIX.md) |
| Phiên bản, security baseline và nguồn chính thức | [Version matrix](docs/VERSION_MATRIX.md) · [References](docs/REFERENCES.md) |

## Các miền học chính

### Cơ chế và kiến trúc

[PHP foundation](topics/01-php-foundation/README.md) · [Request lifecycle](topics/02-request-lifecycle/README.md) · [Container/providers](topics/03-container-providers/README.md) · [Routing/middleware](topics/04-routing-middleware/README.md) · [Patterns/architecture](topics/07-patterns-architecture/README.md)

### Dữ liệu và ứng dụng production

[Database/Eloquent](topics/05-database-eloquent/README.md) · [Application systems](topics/06-application-systems/README.md) · [Operations/performance](topics/08-operations-performance/README.md) · [Testing strategy](topics/09-testing-strategy/README.md)

### Workflow và ranh giới

[Reliable workflows](topics/10-reliable-workflows/README.md) · [API boundaries](topics/11-api-boundaries/README.md) · [Tenant isolation](topics/12-tenant-isolation/README.md)

### Các nhánh đào sâu mới

[HTTP state/frontend](topics/17-http-state-and-frontend/README.md) · [Redis/cache/rate limiting](topics/18-redis-cache-rate-limiting/README.md) · [Extensibility/packages](topics/19-extensibility-and-packages/README.md) · [Deployment/release engineering](topics/20-deployment-release-engineering/README.md)

[Local tooling](topics/21-local-development-and-tooling/README.md) · [Search/indexing](topics/22-search-indexing-and-retrieval/README.md) · [External resilience](topics/23-resilience-external-integrations/README.md)

[API representation](topics/24-api-representation-and-contracts/README.md) · [First-party auth/frontend](topics/25-first-party-auth-and-frontend/README.md) · [Advanced database](topics/26-advanced-database-access/README.md)

[Configuration/secrets](topics/27-configuration-secrets-environments/README.md) · [Performance/capacity](topics/28-performance-capacity-evidence/README.md) · [Data lifecycle](topics/29-data-lifecycle-maintenance/README.md)

[Upgrade compatibility](topics/30-upgrade-compatibility/README.md) · [Security threat model](topics/31-security-threat-modeling/README.md) · [Application bootstrap](topics/32-application-bootstrap-starter-kits/README.md)

[Queue orchestration](topics/33-queue-orchestration/README.md) · [Events/observers](topics/34-events-observers/README.md)

## Examples đáng chú ý

Examples là scenario-based learning thực hành cho ứng dụng Laravel, không phải package độc lập. Mỗi bài ghi dependency, setup, mã mẫu, quan sát kỳ vọng và giới hạn xác minh. Chọn theo mục tiêu trong [examples index](examples/README.md); nổi bật gồm [database concurrency](examples/database-concurrency/README.md), [transactional outbox](examples/outbox-relay/README.md), [HTTP idempotency](examples/api-idempotency/README.md), [query performance](examples/eloquent-query-performance/README.md), [webhook security](examples/webhook-security/README.md), [secure uploads](examples/secure-file-uploads/README.md) và [zero-downtime migration](examples/zero-downtime-migration/README.md).

## Nguyên tắc học

- Học theo câu hỏi và luồng chạy, không đọc tuần tự toàn bộ repository framework.
- Với mỗi bài: nêu vấn đề → vẽ flow → tìm source → chạy ví dụ → ghi trade-off → kiểm chứng.
- Không gọi API là “tốt hơn” nếu chưa xác định semantics cần có.
- Không khẳng định một method tồn tại ở mọi phiên bản; ghi version và nguồn API.
- Các ví dụ tạo/sửa dữ liệu phải nêu validation, mass assignment, unique constraint và transaction khi liên quan.
- Các ví dụ async phải nêu transaction boundary, khả năng giao lặp, idempotency scope, retry/dead-letter và cách quan sát phục hồi.

## Bài mở đầu: `find` hay `findOrFail`?

```php
// Có thể trả về null; caller phải xử lý nhánh không tìm thấy.
$user = User::find($id);

// Ném ModelNotFoundException; HTTP layer Laravel thường chuyển thành 404.
$user = User::findOrFail($id);
```

`createOrFail()` **không phải method chuẩn của Eloquent**. `create()` có thể ném exception do database/constraint, nhưng không đồng nghĩa với một API có tên `createOrFail`. Nếu cần atomicity cho nhiều thao tác, dùng `DB::transaction(...)`; nếu cần tạo nếu chưa tồn tại, xem `firstOrCreate()`/`createOrFirst()` và đặt unique index phù hợp. Chi tiết ở [API catalog](api-catalog/01-eloquent-database/eloquent-query-and-write.md).

## Phạm vi phiên bản và kiểm chứng

Laravel 13.44.1 là baseline đã đối chiếu ngày 29-11-2026; Laravel 13.x và tài liệu `/13.x/` tiếp tục thay đổi. Repo không khóa dependency cho một app Laravel cụ thể. Kiểm tra `composer.lock`, PHP, driver database/cache/queue và version của package trước khi áp dụng. Từng example ghi rõ môi trường và phần chưa chạy; không xem snippet hoặc SQLite/fake là bằng chứng cho driver/provider khác. Xem [version matrix](docs/VERSION_MATRIX.md) và [references](docs/REFERENCES.md).

## Đóng góp vào lộ trình cá nhân

Mỗi bài nên để lại một artifact: diagram, source trace, runnable snippet, bài tập và checklist tự đánh giá. Xem [template bài học](docs/LESSON_TEMPLATE.md).

## Ranh giới giữa bài học và tra cứu API

`topics/` giải thích vì sao và luồng hệ thống; `api-catalog/` là nơi chuẩn cho semantics, ví dụ gọi hàm và khác biệt version/driver. Nếu một bài cần chi tiết của khu vực kia, giữ tóm tắt ngắn rồi liên kết, tránh sao chép. Xem [quy ước ranh giới nội dung](docs/CONTENT_BOUNDARIES.md).
