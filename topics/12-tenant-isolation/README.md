# Multi-tenancy: tenant context và cô lập dữ liệu

> Laravel 13.44.1 · PHP 8.3+ · Đối chiếu framework/docs ngày 29-11-2026. Ví dụ giả định shared database/shared schema; chưa chạy trong ứng dụng repo. Tenant là ranh giới dữ liệu, không chỉ là một cột `tenant_id`.

## Câu hỏi cần trả lời

- Hệ thống xác định tenant từ đâu, và vì sao nguồn đó đáng tin?
- Mọi đường đọc/ghi có giữ tenant boundary kể cả khi có job, export, cache, file hay query bypass Eloquent không?
- Làm sao chứng minh bằng constraint, policy, test và vận hành rằng tenant A không thể đọc/ghi dữ liệu tenant B?

## Mô hình tenancy và phạm vi quyết định

| Mô hình | Cách ly và chi phí | Hợp với |
| --- | --- | --- |
| Shared database + shared schema + `tenant_id` | Chi phí thấp, migration đơn giản; rủi ro thiếu scope cao nhất, nhiều tenant tranh chấp tài nguyên chung | Nhiều tenant nhỏ/vừa, dữ liệu ít yêu cầu cách ly vật lý |
| Một schema/database cho mỗi tenant trên cùng cluster | Cách ly tốt hơn theo namespace/credential, nhưng migration, pool kết nối và backup phức tạp | Tenant lớn hoặc yêu cầu restore/migrate riêng |
| Database/cluster riêng | Blast radius và capacity riêng; chi phí, routing, upgrade và observability cao | Tenant enterprise/regulated hoặc tải đặc biệt |

Không chọn mô hình chỉ theo số tenant. Ước lượng kích thước tenant, mức noisy-neighbor, yêu cầu restore/export/delete, residency, encryption keys, migration SLA và năng lực vận hành. Có thể dùng mô hình lai: shared mặc định, một nhóm tenant được placement vào database riêng. Laravel cung cấp các building blocks database/auth/container/storage; quyết định tenancy và enforcement vẫn là trách nhiệm ứng dụng/hạ tầng.

## Tenant identity là dữ liệu bảo mật

Tenant context phải được suy ra từ một nguồn server đã xác thực, ví dụ domain đã xác minh được ánh xạ trong database, route binding theo slug rồi kiểm tra membership, hoặc tenant đã được chọn trong session và xác nhận lại quyền. `tenant_id` trong request body/header, ID khó đoán hay kết quả route binding tự nó **không** chứng minh người dùng là thành viên.

```mermaid
sequenceDiagram
    participant Client
    participant Proxy as Trusted proxy / host resolver
    participant App as Laravel middleware
    participant Auth as Auth + membership
    participant UseCase as Policy / use case
    participant DB as Tenant-scoped query + constraints
    Client->>Proxy: request + host
    Proxy->>App: host đã chuẩn hóa qua trusted proxy
    App->>App: resolve tenant theo domain/route
    App->>Auth: xác thực principal và membership
    Auth-->>App: tenant context đã được phép
    App->>UseCase: request đã có tenant context
    UseCase->>DB: query/write với tenant ID tường minh
    DB-->>Client: chỉ trả representation đã authorize
```

Thứ tự chi tiết phụ thuộc app: host/route có thể giúp tìm tenant trước đăng nhập, nhưng membership vẫn phải xác minh sau authentication. Route binding xác định resource, không cấp quyền. Tránh dùng raw `Host`/`X-Forwarded-Host` nếu proxy trust chưa cấu hình; ánh xạ hostname qua bảng domain đã verify và trả lỗi không tiết lộ tenant tồn tại hay không theo threat model.

## Phòng thủ theo nhiều lớp

Không có một global scope nào đủ làm security boundary. Tách rõ các lớp:

1. **Resolve:** chọn tenant từ domain/route/session phía server, chuẩn hóa và xác minh trạng thái active.
2. **Membership:** kiểm tra principal còn quyền vào tenant; user có thể thuộc nhiều tenant với role khác nhau.
3. **Authorization:** Policy/Gate kiểm tra action trên resource cụ thể, ngoài việc đã đăng nhập/thành viên.
4. **Query scope:** mọi query tới resource đều ràng buộc tenant; scope mặc định giúp giảm sơ suất nhưng caller vẫn phải bảo vệ bypass path.
5. **Database integrity:** unique/composite foreign key ngăn record tenant này tham chiếu parent của tenant khác.
6. **Side channels:** cache key, object path, search index, export, broadcast channel và job payload phải mang tenant boundary.
7. **Test/operations:** kiểm thử cross-tenant, log/audit theo tenant, quản lý migration/backup/delete và quyền break-glass.

Global Eloquent scope có thể bị bỏ qua qua `withoutGlobalScopes()`, `DB::table()`, raw SQL, bulk job, export code hoặc model dùng connection khác. Dùng scope như tiện ích an toàn mặc định, không xem nó thay policy hoặc DB constraint. Khi truy vấn ID từ route, luôn nối điều kiện tenant với lookup để response 404 không làm lộ resource ngoài tenant.

## Schema bảo vệ quan hệ chéo tenant

Với shared schema, đặt `tenant_id NOT NULL` trên mọi bảng thuộc tenant và đưa nó vào index theo query shape. Nếu child tham chiếu parent, lưu cả tenant ID ở child rồi dùng composite foreign key để database từ chối liên kết chéo tenant:

```php
Schema::create('projects', function (Blueprint $table): void {
    $table->id();
    $table->uuid('tenant_id');
    $table->string('name');
    $table->timestamps();

    $table->unique(['tenant_id', 'id']);
    $table->index(['tenant_id', 'created_at']);
    $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
});

Schema::create('tasks', function (Blueprint $table): void {
    $table->id();
    $table->uuid('tenant_id');
    $table->unsignedBigInteger('project_id');
    $table->string('title');
    $table->timestamps();

    $table->foreign(['tenant_id', 'project_id'])
        ->references(['tenant_id', 'id'])->on('projects')->cascadeOnDelete();
});
```

Kiểu/collation/engine của cột tham chiếu phải tương thích với schema thực tế. Composite FK cần unique key tương ứng ở parent; test migration trên production database engine. `cascadeOnDelete()` là quyết định retention/domain, không dùng máy móc nếu cần audit hoặc legal hold. Unique business key thường cũng phải được scope theo tenant, ví dụ unique `(tenant_id, external_reference)` thay vì unique toàn hệ thống.

## Resolve context theo request lifecycle

Context mutable chỉ nên sống trong một request/job lifecycle. Dùng binding `scoped`, không dùng `singleton`, static property, facade custom có mutable root hay biến global. Đặt context sau khi xác minh membership và dọn trong `finally`; worker dài hạn có thể xử lý request/job tiếp theo trong cùng process. Deferred/terminate callback chạy sau khi request middleware unwind không nên đọc implicit context; truyền tenant ID và dựng lại context tại callback/job riêng.

```php
namespace App\Support;

use App\Models\Tenant;
use LogicException;

final class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function id(): string
    {
        return (string) ($this->tenant?->getKey()
            ?? throw new LogicException('Tenant context is not initialized.'));
    }

    public function clear(): void
    {
        $this->tenant = null;
    }
}
```

Đăng ký `TenantContext` là scoped trong provider. Middleware tenant phải chạy sau `auth` nếu cần user, xác minh membership, rồi đặt context chỉ trong thời gian downstream thực thi:

```php
namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenantMembership
{
    public function __construct(private TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $tenant = $request->route('tenant');

            abort_unless($tenant instanceof Tenant, 404);
            abort_unless(
                $request->user()->tenants()->whereKey($tenant->getKey())->exists(),
                404,
            );

            $this->tenantContext->set($tenant);

            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
```

Ví dụ giả định route model binding và relationship `User::tenants()` đã cấu hình. Với coroutine/concurrent task bên trong cùng request, không chia sẻ mutable context ngầm giữa các tác vụ: truyền tenant ID tường minh vào mỗi task. Nếu chọn database-per-tenant, việc đổi connection cũng cần reset/purge đúng lúc và không được để transaction/query đang dùng connection cũ.

## Query, authorization và write path

Đưa tenant vào query trước khi lấy resource, rồi chạy policy trên resource đã scoped. Khi tạo child, tenant ID lấy từ context, không nhận từ client:

```php
$tenantId = $tenantContext->id();

$project = Project::query()
    ->where('tenant_id', $tenantId)
    ->findOrFail($projectId);

Gate::authorize('createTask', $project);

$task = $project->tasks()->create([
    'tenant_id' => $tenantId,
    'title' => $validated['title'],
]);
```

Nếu `tenant_id` là guarded, gán server-side có chủ đích qua service/factory thay vì mở rộng `$fillable` để nhận input tùy ý. Đảm bảo quan hệ `tasks()` và schema bắt buộc cùng tenant ID. Bulk `insert/upsert`, command, scheduled job và import thường bypass model events/scopes; bắt buộc truyền tenant predicate/data tường minh và kiểm tra unique/FK constraints.

## Tenant context ngoài HTTP

Queue payload mang identifier/version nhỏ, không serialize quyền đã cấp hoặc object tenant cũ. Worker nạp tenant lại, xác minh state cần thiết, khởi tạo context cho job rồi clear trong `finally`. Với idempotent processing, khóa xử lý phải bao gồm tenant nếu event IDs chỉ unique trong tenant. Scheduled command, CLI, webhook, broadcast và export đều cần quy trình resolve tenant riêng; không giả định middleware web đã chạy.

Mỗi side channel cần partition:

| Bề mặt | Thiết kế an toàn mặc định | Lỗi cần chủ động tìm |
| --- | --- | --- |
| Cache | Key có tenant ID + resource/version; tag chỉ là tối ưu invalidation | Cache key thiếu tenant làm trả dữ liệu chéo tenant |
| Storage | Private path như `tenants/{tenantId}/...`; authorize trước khi cấp URL | Path do client chọn, signed URL sống lâu hoặc move/copy qua tenant khác |
| Search/vector index | Tenant filter bắt buộc tại server, không nhận filter tin cậy từ client | Semantic query trả hit ngoài tenant trước application filter |
| Broadcast | Private channel gắn tenant + authorize subscription và event recipient | Channel slug đoán được nhưng không có membership check |
| Logs/metrics | Tenant ID pseudonymous/allowlisted, phân biệt cardinality cao | PII/token trong label hoặc tenant ID làm metric cardinality bùng nổ |
| Export/report | Scope ngay tại query và giữ scope suốt streaming job | Dataset được tạo bởi privileged query rồi tải xuống thiếu re-auth |

Prefix tenant không phải authorization: vẫn phải kiểm tra quyền khi đọc cache hit, file hoặc search result. Không nhúng thông tin nhạy cảm vào key/path/log chỉ vì có tenant ID.

Ví dụ job chỉ mang các khóa cần thiết và dựng lại context trong worker:

```php
use App\Models\Project;
use App\Models\Tenant;
use App\Support\ProjectSummary;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class RebuildProjectSummary implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $tenantId,
        public readonly int $projectId,
    ) {}

    public function handle(TenantContext $context, ProjectSummary $summary): void
    {
        try {
            $tenant = Tenant::query()->findOrFail($this->tenantId);
            $context->set($tenant);

            $project = Project::query()
                ->where('tenant_id', $tenant->getKey())
                ->findOrFail($this->projectId);

            $summary->refresh($project);
        } finally {
            $context->clear();
        }
    }
}
```

Ví dụ chỉ minh họa payload/context; production job cần các queue traits/config phù hợp, dispatch sau commit khi cần, policy hiện hành và idempotency. Quyết định có cho job tiếp tục sau khi membership của actor bị thu hồi hay không thuộc contract nghiệp vụ; nếu phải chặn ngay, serialize actor ID và re-authorize tại worker. ID tenant trong payload chỉ là locator, không phải bằng chứng quyền.

## PostgreSQL Row-Level Security như defense-in-depth

PostgreSQL RLS có thể chặn một số query app quên `tenant_id`, nhưng không thay xác thực tenant trong ứng dụng. Bật policy cho cả đọc và ghi; application role không nên là superuser/`BYPASSRLS` hay table owner, hoặc phải cấu hình `FORCE ROW LEVEL SECURITY` và test đúng role. Referential integrity checks có thể bypass RLS và tạo side channel.

```sql
ALTER TABLE projects ENABLE ROW LEVEL SECURITY;
ALTER TABLE projects FORCE ROW LEVEL SECURITY;

CREATE POLICY projects_tenant_isolation ON projects
    USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)
    WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid);
```

Thiết lập context transaction-local trên đúng connection trước khi query:

```php
use Illuminate\Support\Facades\DB;

DB::transaction(function () use ($tenantId): void {
    DB::selectOne("select set_config('app.tenant_id', ?, true)", [$tenantId]);

    // Toàn bộ query được bảo vệ bởi RLS phải chạy trên cùng connection/transaction.
    Project::query()->get();
});
```

Tham số thứ ba `true` làm setting chỉ có hiệu lực trong transaction hiện tại; đây là điều quan trọng với connection pooling transaction-mode. Nếu code mở query ngoài transaction hoặc dùng connection khác, context không còn hiệu lực. Viết integration tests bằng role production-like, gồm thiếu context (mặc định không thấy row), đọc/ghi tenant khác, rollback/reset context và các job đa tenant. RLS không bảo vệ khỏi application role bị chiếm quyền nếu role đó được phép tự đặt context tùy ý; ranh giới trust là credential database và code server.

## Provisioning, chuyển tenant và xóa dữ liệu

Provisioning là workflow có thể retry: tạo tenant, domain verified, membership/owner, quota/defaults, storage prefix và seed data theo trạng thái rõ. Dùng unique idempotency key hoặc unique constraint cho domain. Chuyển tenant active trong UI không được biến thành quyền truy cập tenant mới; mỗi request vẫn xác minh membership.

Với tenant database riêng, migration/backfill phải chạy theo cohort có checkpoint, giới hạn concurrency và khả năng resume. Version directory/connection map phải nhất quán với credential/placement. Move tenant giữa database cần dual-read/write hoặc maintenance window được thiết kế rõ, checksum/row counts và cutover/rollback plan; không trông chờ một transaction cross-database.

Offboarding cần xác định retention, legal hold, backup expiry, export, object/search/cache cleanup và queue jobs đang chờ. “Xóa tenant row” không xóa file, search index, backup hay payload job. Lưu audit tối thiểu nhưng không giữ PII quá chính sách.

## Bản đồ source cần lần theo

| Mối quan tâm | Điểm bắt đầu | Câu hỏi cần trả lời |
| --- | --- | --- |
| Middleware và route binding | `Illuminate\Routing\Router::runRouteWithinStack`, `SubstituteBindings` | Binding tenant chạy khi nào so với auth và custom middleware trong app version này? |
| Scoped tenant context | `Illuminate\Container\Container::scoped`, `Illuminate\Foundation\Application::forgetScopedInstances` | Instance nào được reset giữa request/job lifecycle, và callback nào chạy ngoài lifecycle đó? |
| Query scopes | `Illuminate\Database\Eloquent\Builder::applyScopes` | Scope được áp lúc nào, API nào bypass scope, Query Builder path nào không đi qua Eloquent? |
| Transaction/constraints | `Illuminate\Database\Concerns\ManagesTransactions`, migration/grammar theo driver | Context RLS được đặt trên cùng connection/transaction chưa; composite FK có đúng DDL trên engine không? |
| Queue worker | `Illuminate\Queue\Worker::daemon` và scope-reset callback của application | Tenant context có bị giữ khi worker lấy job kế tiếp hoặc một job fail không? |
| Filesystem | `Illuminate\Filesystem\FilesystemManager` và adapter/disk đã cấu hình | Tenant path thực sự private/isolated hay chỉ có prefix trong code? |
| PostgreSQL RLS | PostgreSQL `CREATE POLICY` / row security executor | Role nào bypass policy, và thiếu transaction setting thì query có fail closed không? |

Mở source trong `vendor/laravel/framework` theo đúng `composer.lock`. API catalog giúp tìm method; câu trả lời về middleware order, database grammar hay worker reset cần kiểm tra implementation/integration test chứ không chỉ suy từ method name.

## Ma trận kiểm chứng

| Actor / tình huống | Kỳ vọng |
| --- | --- |
| Tenant A member đọc project A | Chỉ thấy project A |
| Tenant A member đoán ID project B | 404/403 theo contract, không lộ metadata |
| User không thuộc tenant A nhưng biết domain/slug | Bị từ chối sau membership check |
| Gửi `tenant_id=B` trong body khi route đang ở A | Bị bỏ qua; row được tạo trong A hoặc request bị validation reject |
| Child A tham chiếu project B | Composite FK từ chối |
| Queue job A xử lý sau job B trên cùng worker | Context và mọi query vẫn đúng tenant; không rò state |
| Tenant A/B dùng cùng cache logical key | Cache key khác biệt và invalidation có scope |
| Export/file/search/broadcast của A | Không thể truy cập bằng identity của B |
| Thiếu PostgreSQL tenant setting | RLS fail closed; không trả row |

Chạy test query authorization trên DB engine thật. Test tuần tự ở một process không chứng minh context reset giữa worker lifecycle; thêm test nhiều job cùng worker hoặc instrumentation xác nhận `clear()` trong đường success/failure.

## Liên kết học và API

- Lab từng bước: [Tenant isolation với Laravel](../../examples/labs/tenant-isolation/README.md).
- [API boundaries](../11-api-boundaries/README.md): authn/authz, validation và serialization contract.
- [Database/Eloquent](../05-database-eloquent/README.md): transaction, constraints, locking và query shape.
- [Workflow tin cậy](../10-reliable-workflows/README.md): queue/outbox/idempotency khi tenant-aware.
- [Container](../03-container-providers/README.md): request/job scoped lifecycle.
- API tra cứu: [authorization/routing](../../api-catalog/02-http-security/authorization-and-routing.md), [container](../../api-catalog/08-core-runtime-apis/container-providers-and-resolution.md), [PostgreSQL pooled connection](../../api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md).

## Nguồn tham khảo

- [Laravel Service Container: scoped bindings](https://laravel.com/docs/13.x/container#binding-scoped-singletons)
- [Laravel Authorization](https://laravel.com/docs/13.x/authorization) · [Database connections](https://laravel.com/docs/13.x/database#using-multiple-database-connections) · [Queues](https://laravel.com/docs/13.x/queues)
- [Laravel Filesystem scoped disks](https://laravel.com/docs/13.x/filesystem#scoped-read-only-and-read-through-filesystems)
- [PostgreSQL Row Security Policies](https://www.postgresql.org/docs/current/ddl-rowsecurity.html) · [PostgreSQL configuration settings](https://www.postgresql.org/docs/current/functions-admin.html#FUNCTIONS-ADMIN-SET)
