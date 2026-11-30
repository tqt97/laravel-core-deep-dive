# Lab: tenant isolation cho workspace/project/task

> Mức độ: nâng cao · Cần app Laravel 12/13 có authentication, database MySQL hoặc PostgreSQL và Pest/PHPUnit · Nội dung là hướng dẫn xây dựng, chưa chạy trong repo.

## Mục tiêu

Tạo endpoint cho thành viên workspace quản lý project/task và chứng minh tenant A không thể đọc/ghi dữ liệu tenant B. Lab cố ý dùng shared schema để tập trung vào các lớp bảo vệ. Xem [topic Multi-tenancy](../../topics/12-tenant-isolation/README.md) cho chọn tenancy model, cache/filesystem/queue/RLS và vận hành.

## Chuẩn bị ứng dụng

Lab dùng ứng dụng Laravel hiện có với `users`, login/session auth, database connection và test runner. Không có starter app kèm repo. Tạo các lớp khung trong ứng dụng:

```shell
php artisan make:model Tenant -m
php artisan make:model Project -m
php artisan make:model Task -m
php artisan make:migration create_tenant_user_table
php artisan make:middleware ResolveTenantMembership
php artisan make:request StoreTaskRequest
php artisan make:policy ProjectPolicy --model=Project
php artisan make:job RebuildProjectSummary
```

Sắp migration theo thứ tự `tenants` → `tenant_user` → `projects` → `tasks`, cấu hình credentials test database tách biệt, rồi chạy migrations và test trên engine mục tiêu.

## Mô hình dữ liệu

Giả định app đã có `users`. Tạo `tenants`, bảng membership, `projects` và `tasks`. Ví dụ dưới đây dùng UUID cho tenant và bigint cho resource IDs; đồng bộ kiểu cột với schema thật.

```php
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

Schema::create('tenants', function (Blueprint $table): void {
    $table->uuid('id')->primary();
    $table->string('slug')->unique();
    $table->string('name');
    $table->timestamps();
});

Schema::create('tenant_user', function (Blueprint $table): void {
    $table->uuid('tenant_id');
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('role');
    $table->timestamps();

    $table->primary(['tenant_id', 'user_id']);
    $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
});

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

**Checkpoint:** helper `tenantFixturePair()` ở ví dụ test bên dưới cần trả `[userA, tenantA, tenantB, projectA, projectB]`, trong đó project A thuộc tenant A và project B thuộc tenant B. Thử insert task với `tenant_id` A và `project_id` B; database phải từ chối nhờ composite FK. Chạy thử trên engine mục tiêu; đừng dùng SQLite pass làm bằng chứng cho mọi engine/DDL behavior.

## Eloquent relationships và membership

Khai báo UUID generation cho tenant; giữ `tenant_id` server-owned trong `$fillable`/factory policy tùy thiết kế. Các mối quan hệ cần có để middleware và controller trong lab hoạt động:

```php
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Tenant extends Model
{
    use HasUuids;

    protected $fillable = ['slug', 'name'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}

// Trong User model (skeleton đã có Authenticatable):
public function tenants(): BelongsToMany
{
    return $this->belongsToMany(Tenant::class, 'tenant_user')
        ->withPivot('role')
        ->withTimestamps();
}

final class Project extends Model
{
    protected $fillable = ['tenant_id', 'name'];

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}

final class Task extends Model
{
    protected $fillable = ['tenant_id', 'project_id', 'title'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
```

Đây là các đoạn từ nhiều file model; thêm `use Illuminate\Database\Eloquent\Model;` và import model/relations đúng file. `$fillable` chỉ an toàn cùng với Form Request allowlist; không truyền request thô vào `create()`. Thêm factories hoặc fixture builder cho tenant/project; `UserFactory` có sẵn trong skeleton mặc định.

`StoreTaskRequest` chỉ nhận field `title`; ví dụ rules tối thiểu:

```php
public function rules(): array
{
    return ['title' => ['required', 'string', 'max:200']];
}
```

## Tenant context có vòng đời xác định

Tạo `TenantContext` với `set`, `id` và `clear` như trong topic. Đăng ký scoped trong provider:

```php
public function register(): void
{
    $this->app->scoped(TenantContext::class);
}
```

Thêm middleware sau `auth`. Để không phụ thuộc vào việc route model binding đã chạy trước custom middleware hay chưa, đọc slug như locator rồi tự resolve tenant; membership mới là bước authorization:

```php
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
            $tenant = Tenant::query()
                ->where('slug', (string) $request->route('tenant'))
                ->firstOrFail();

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

Mọi request phải tự resolve/authorize tenant; không lấy `tenant_id` từ body. Nếu tenant có trạng thái suspended/deleting, đưa check đó vào resolve/use case theo lifecycle policy.

Đăng ký route theo dạng:

```php
Route::middleware(['auth', 'tenant.member'])
    ->prefix('tenants/{tenant}')
    ->group(function (): void {
        Route::post('/projects/{project}/tasks', [TaskController::class, 'store']);
    });
```

`tenant.member` là middleware ví dụ của lab; tạo alias theo bootstrap style/version ứng dụng. `auth` phải chạy trước nó để `$request->user()` có principal.

## Scoped lookup + policy + server-owned tenant ID

Controller/use case phải scope lookup trước khi authorize; không bind global project rồi chỉ kiểm tra user đã đăng nhập:

```php
public function store(StoreTaskRequest $request, string $project): JsonResponse
{
    $tenantId = $this->tenantContext->id();

    $project = Project::query()
        ->where('tenant_id', $tenantId)
        ->findOrFail($project);

    Gate::authorize('createTask', $project);

    $task = $project->tasks()->create([
        'tenant_id' => $tenantId,
        'title' => $request->validated('title'),
    ]);

    return TaskResource::make($task)->response()->setStatusCode(201);
}
```

Đặt `tenant_id` server-side; request chỉ được phép cung cấp `title` trong Form Request. Policy nên xác minh membership/role cần thiết; middleware membership không có nghĩa user được mọi hành động. Ràng buộc foreign key là lớp integrity cuối cùng.

Ví dụ policy check membership theo project tenant và role (đổi role theo permission matrix của domain):

```php
public function createTask(User $user, Project $project): bool
{
    return $user->tenants()
        ->whereKey($project->tenant_id)
        ->wherePivotIn('role', ['owner', 'admin', 'member'])
        ->exists();
}
```

## Test isolation, không chỉ happy path

Tạo fixture helper trong test file. `Tenant` dùng `HasUuids`; `Tenant` và `Project` cần cho phép fixture builder gán các field đã allowlist:

```php
use App\Models\Project;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function tenantFixturePair(): array
{
    $tenantA = Tenant::query()->create(['slug' => 'tenant-a', 'name' => 'Tenant A']);
    $tenantB = Tenant::query()->create(['slug' => 'tenant-b', 'name' => 'Tenant B']);
    $userA = User::factory()->create();
    $tenantA->users()->attach($userA->getKey(), ['role' => 'owner']);

    $projectA = Project::query()->create([
        'tenant_id' => $tenantA->getKey(),
        'name' => 'Project A',
    ]);
    $projectB = Project::query()->create([
        'tenant_id' => $tenantB->getKey(),
        'name' => 'Project B',
    ]);

    return [$userA, $tenantA, $tenantB, $projectA, $projectB];
}

it('does not reveal a project from another tenant', function () {
    [$userA, $tenantA, $tenantB, $projectA, $projectB] = tenantFixturePair();

    $this->actingAs($userA)
        ->postJson("/tenants/{$tenantA->slug}/projects/{$projectB->id}/tasks", [
            'tenant_id' => $projectB->tenant_id,
            'title' => 'Cross-tenant attempt',
        ])
        ->assertNotFound();

    $this->assertDatabaseMissing('tasks', [
        'tenant_id' => $tenantA->getKey(),
        'project_id' => $projectB->getKey(),
        'title' => 'Cross-tenant attempt',
    ]);
});

it('ignores a client supplied tenant id for an authorized project', function () {
    [$userA, $tenantA, $tenantB, $projectA] = tenantFixturePair();

    $this->actingAs($userA)
        ->postJson("/tenants/{$tenantA->slug}/projects/{$projectA->id}/tasks", [
            'tenant_id' => $tenantB->id,
            'title' => 'A scoped task',
        ])
        ->assertCreated();

    $this->assertDatabaseHas('tasks', [
        'tenant_id' => $tenantA->id,
        'project_id' => $projectA->id,
        'title' => 'A scoped task',
    ]);
});
```

Hai feature tests kiểm tra contract cross-tenant; `tenantFixturePair()` là fixture helper trong cùng test file. Bổ sung test cho user không là member, role không đủ, composite FK, hidden query paths (export/search), cache key isolation và context cleanup khi exception.

## Job và long-lived worker

Thêm một job `RebuildProjectSummary($tenantId, $projectId)` chỉ serialize IDs. Trong `handle(TenantContext $context)`, nạp tenant lại, xác minh project bằng cả hai IDs, set context trong `try/finally`, thực thi và clear. Dispatch sau commit nếu job cần dữ liệu vừa ghi. Thêm test chạy hai job tenant A rồi B trong cùng worker lifecycle để phát hiện context bị giữ lại.

Nếu bật PostgreSQL RLS, làm thành extension riêng sau khi feature tests app-level pass: policy cho SELECT/INSERT/UPDATE/DELETE, setting transaction-local, app role không owner/BYPASSRLS, query chạy cùng connection/transaction. Viết test bằng role giống production và test fail-closed khi thiếu tenant setting.

## Tiêu chí hoàn thành

- Membership được xác minh sau authentication; tenant không lấy từ input không tin cậy.
- Tất cả read/write/query path có scope; bulk/import/job/export không bỏ scope.
- Composite FK chặn child-parent cross-tenant ở database.
- Cache/file/search/broadcast/job có test partition theo tenant.
- Context được reset sau success và exception trong worker sống lâu.
- Ghi DB engine/version, migration result, test output và phần nào chưa kiểm chứng.

### Tài liệu liên quan

- [Topic tenant isolation](../../topics/12-tenant-isolation/README.md)
- [Chiến lược kiểm thử](../../topics/09-testing-strategy/README.md)
- [Database concurrency lab](../database-concurrency/README.md)

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by tenant isolation. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với tenant isolation, cố ý tạo missing context in cache, job or index. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của tenant isolation là cross-tenant corpus and worker context. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
