# Precognition, Pennant, Scout và Sanctum

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Precognition: dùng lại validation server cho live form](#precognition-dung-lai-validation-server-cho-live-form)
- [Pennant: feature flag, rollout và giá trị cấu hình](#pennant-feature-flag-rollout-va-gia-tri-cau-hinh)
- [Sanctum: SPA cookie hay personal access token](#sanctum-spa-cookie-hay-personal-access-token)
- [Scout: đồng bộ Eloquent với search engine](#scout-ong-bo-eloquent-voi-search-engine)
- [Chọn package theo vấn đề](#chon-package-theo-van-e)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| Precognition request | Validate trước submit bằng rules server-side | Không chạy controller action; middleware vẫn chạy |
| `Feature::active()` / `Feature::for()` | Resolve feature flag theo scope | Không thay authorization hoặc migration safety |
| `Feature::when()` / `Feature::unless()` | Chọn closure theo feature state | Resolution có thể được cache/persist theo driver |
| Scout `search()` / `within()` | Query search projection | Không thay database authorization/filter scope |
| Sanctum `createToken()` / `tokenCan()` | Phát hành và kiểm tra PAT ability | Ability không thay Policy trên resource |

## Precognition: dùng lại validation server cho live form

#### Precognition request

```php
$response = $this->withHeader('Precognition', 'true')
    ->postJson('/users', ['email' => 'new@example.test']);
// Output: validation response trả field errors trước submit; controller action không chạy.
```

**Bản chất.** Precognition request chạy middleware/Form Request validation nhưng dừng trước controller action. Nó là feedback UX, không phải reservation, authorization decision cuối hoặc transaction.

**Khi dùng.** Dùng cho live validation với cùng server rules; bỏ qua upload/side effect tốn kém ở precognitive branch và submit lại toàn bộ payload thật.

> [!WARNING]
> Oracle là request precognitive không tạo row/email/counter nhưng submit thật vẫn validate và authorize lại; rate-limit endpoint để mỗi keystroke không tạo tải bất thường.

Precognition cho frontend gửi request kiểm tra trước khi submit thật, dùng Form Request/rules hiện có thay vì sao chép logic validation sang JavaScript. Request này đi qua toàn bộ route middleware và resolve controller dependencies/Form Request, nhưng không gọi controller action. Vì vậy, middleware và constructor/dependency không được giả định rằng request đã submit thành công; mọi side effect phải nhận biết precognitive request.

```php
use App\Http\Requests\StoreUserRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;

Route::post('/users', StoreUserController::class)
    ->middleware(HandlePrecognitiveRequests::class);
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Frontend cần helper phù hợp Vue/React/Alpine hoặc gửi header/protocol đúng theo tài liệu. Form Request có thể phân biệt precognitive request để bỏ qua rule tốn kém khi chỉ cần feedback sớm:

```php
public function rules(): array
{
    return [
        'password' => [
            'required',
            $this->isPrecognitive()
                ? Password::min(8)
                : Password::min(8)->uncompromised(),
        ],
        'avatar' => [
            ...($this->isPrecognitive() ? [] : ['required']),
            'image',
            'max:5120',
        ],
    ];
}
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

- Mặc định file không được upload/validate trong precognitive request để tránh tải đi tải lại; chỉ bắt buộc ở submit thật nếu flow cần.
- Audit middleware side effects trên route: analytics, counter, quota, audit/write không nên bị tính như submit hoàn tất. Dùng `$request->isPrecognitive()` ở middleware nghiệp vụ khi cần bỏ qua.
- Live validation vẫn là UX; server phải validate và authorize lại request submit thật. Rate limit/autocomplete remote rules để tránh mỗi keystroke tạo tải lớn.
- Precognition có thể chỉ validate một tập field được gửi lên; rule cross-field vẫn cần đủ dữ liệu liên quan và phải kiểm tra lại toàn bộ payload khi submit. Không dùng kết quả precognition làm reservation/unique lock cho username, inventory hay giá vì trạng thái có thể đổi trước lần submit.

## Pennant: feature flag, rollout và giá trị cấu hình

#### `Feature::define()` và `Feature::value()`

```php
use App\Models\User;
use Illuminate\Support\Lottery;
use Laravel\Pennant\Feature;

Feature::define('new-checkout', fn (User|null $user) => match (true) {
    $user === null => false,
    $user->isInternalTeamMember() => true,
    default => Lottery::odds(1 / 100),
});

if (Feature::for($user)->active('new-checkout')) {
    // Chọn implementation mới.
}
// Output: đối chiếu với contract và output được mô tả trong section này.
```

**Bản chất.** Resolved value được lưu theo scope/driver; lottery không phải sampling mới ở mỗi request. Chọn scope tường minh (`User`, `Team`, tenant) để rollout sticky và tránh vô tình trộn namespace.

**Khi dùng.** Dùng `Feature::define()` để khai báo resolver và `Feature::value()` khi cần phân nhánh theo variant như `blue`/`green`; `active()` chỉ phù hợp kiểm tra enabled state.

> [!NOTE]
> Oracle là cùng user/team nhận cùng variant trong lifecycle đã chọn; feature flag không phải authorization, và `purge()`/resolver change có thể đổi behavior hàng loạt.

#### `Feature::when()` và `Feature::unless()`

```php
Feature::when('new-checkout',
    fn () => $checkout->useNewFlow(),
    fn () => $checkout->useLegacyFlow(),
);
// Output: đúng một closure được chọn theo resolved feature state; flag không tự authorize mutation.
```

**Bản chất.** `when()` chạy nhánh truthy của feature; `unless()` chạy nhánh ngược lại. Resolver/storage scope có thể làm state persistent hoặc cached, nên callback không phải random sampling mỗi lần.

**Khi dùng.** Dùng để chọn implementation nhỏ, có fallback rõ và dễ xóa sau rollout. Không đặt payment/authorization side effect trong callback chỉ vì flag active.

> [!NOTE]
> Oracle là false/true/variant path được test riêng và rollout thay đổi không làm mất backward compatibility; flag vẫn phải đi sau Policy/Gate nếu liên quan quyền.

```php
use App\Models\User;
use Illuminate\Support\Lottery;
use Laravel\Pennant\Feature;

Feature::define('new-checkout', fn (User|null $user) => match (true) {
    $user === null => false,
    $user->isInternalTeamMember() => true,
    default => Lottery::odds(1 / 100),
});

if (Feature::for($user)->active('new-checkout')) {
    // Chọn implementation mới.
}
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Resolved value được lưu theo scope/driver; lottery không phải sampling mới ở mỗi request. Chọn scope tường minh (`User`, `Team`, tenant) để rollout sticky và tránh vô tình trộn namespace. Nếu scope có thể `null` trong job/CLI/guest route, khai báo nullable và quyết định rõ behavior.

- Dùng `Feature::for($team)->active(...)` để kiểm tra tenant; `Feature::globally()` cho switch toàn ứng dụng.
- Feature flag là release/experiment control, không phải authorization. Dùng Policy/Gate để quyết định user có quyền.
- Giá trị phong phú (ví dụ `blue`, `green`, `control`) hỗ trợ A/B config; `active()` xem giá trị khác `false` là active. So sánh giá trị bằng `Feature::value()` khi cần phân nhánh variant.
- Sau rollout, dọn code flag cũ và dữ liệu persistent. Flag tồn tại lâu làm tăng nhánh code và khó kiểm thử.
- `before()` cho class-based feature có thể override stored value trong request; dùng làm kill switch có chủ đích, hiểu thứ tự override và cache/storage.
- Khi kiểm tra flag theo từng scope trong loop với database driver, dùng `Feature::for($scopes)->load([...])`/`loadMissing([...])` để tránh một query mỗi scope. In-memory cache là theo request/process scope chứ không loại bỏ bulk query nếu mỗi scope khác nhau.
- `Feature::forget()` xóa giá trị đã lưu để resolver tính lại; `Feature::purge()` xóa toàn bộ record của feature. Khi đổi cách resolve/đổi tên feature, cân nhắc purge có kế hoạch; thao tác này làm scope quay về giá trị resolver và có thể đổi hành vi cùng lúc cho nhiều user.

```php
Feature::for($users)->load(['new-checkout']);

foreach ($users as $user) {
    if (Feature::for($user)->active('new-checkout')) {
        // Không phát sinh một lần đọc storage riêng cho từng user.
    }
}
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

## Sanctum: SPA cookie hay personal access token

Phần này là tóm tắt package; xem bài [API authentication, token, JWT và Passport](../02-http-security/api-authentication-tokens-jwt-and-passport.md) để chọn stack, thiết kế expiry/revocation và so sánh OAuth/JWT chuyên sâu.

Sanctum giải quyết hai flow khác nhau:

| Flow | Credential | Dùng khi |
| --- | --- | --- |
| SPA first-party | Session cookie + CSRF, stateful domain | Web frontend của chính ứng dụng |
| Personal access token | Bearer token trong `Authorization` | Mobile/third-party/client integration |

Đừng biến SPA thành bearer-token client theo thói quen: cookie/session của Sanctum giữ CSRF protection và tránh đưa token dài hạn vào JavaScript storage.

#### `createToken()` và `tokenCan()`

```php
$token = $user->createToken('mobile-device', ['orders:read'], now()->addWeek());
$allowed = $request->user()->tokenCan('orders:read');
// Output: token plaintext chỉ có ở lần phát hành; tokenCan kiểm tra ability, không kiểm tra resource ownership.
```

**Bản chất.** `createToken()` phát hành personal access token và lưu hash/metadata; `tokenCan()` kiểm tra ability của credential hiện tại. Ability là coarse scope, còn Policy/Gate quyết định user có quyền trên resource cụ thể.

**Khi dùng.** Dùng PAT cho mobile/third-party client với expiry/revocation rõ. Với first-party SPA, giữ cookie/CSRF flow và đừng coi `tokenCan()` là authorization duy nhất.

> [!WARNING]
> Oracle là plaintext token không xuất hiện lần thứ hai trong log/database và token hết hạn/revoke bị từ chối; request SPA có thể làm `tokenCan()` true nên Policy vẫn bắt buộc.

Với SPA cookie, các app phải cùng top-level domain; cấu hình stateful domains gồm port nếu dùng, bật `$middleware->statefulApi()` trong `bootstrap/app.php`, CORS `supports_credentials`, cookie domain phù hợp và HTTP client gửi credentials/XSRF token. Flow thường bắt đầu bằng `GET /sanctum/csrf-cookie`, rồi login session bình thường; `/sanctum/csrf-cookie` chỉ khởi tạo CSRF cookie, không đăng nhập user. Khi gặp 401/419, phân biệt session hết hạn với CORS/stateful-domain sai cấu hình.

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->statefulApi();
});

// Client khởi tạo CSRF trước POST /login; Axios cần withCredentials + withXSRFToken.
axios.get('/sanctum/csrf-cookie');
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

```php
$plainTextToken = $user->createToken(
    'mobile-device',
    ['orders:read'],
    now()->addWeek(),
)->plainTextToken;

// Chỉ trả plain-text token một lần qua TLS; không log hoặc lưu lại ở client không an toàn.
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Protect route bằng `auth:sanctum`; middleware `abilities` yêu cầu mọi ability, còn `ability` yêu cầu ít nhất một. Ability là scope của token, không thay Policy kiểm tra actor có quyền trên resource cụ thể. Đặc biệt, `tokenCan()` trả `true` cho request SPA first-party; vì vậy Policy cần đồng thời kiểm tra user/resource ownership hoặc quyền nghiệp vụ.

- Token mặc định không hết hạn; đặt `expiration`, dùng expiry theo token khi phù hợp và schedule `sanctum:prune-expired`.
- Lưu token plaintext chỉ ở lần phát hành; thu hồi qua `currentAccessToken()->delete()` hoặc relationship tokens theo chính sách.
- `Sanctum::actingAs()` hữu ích test guard/ability; vẫn cần test policy, tenant isolation, CSRF/stateful domain và CORS riêng.
- Sanctum không phải OAuth authorization server. Khi cần delegated authorization/authorization code/client credentials theo chuẩn OAuth, cân nhắc Passport.

## Scout: đồng bộ Eloquent với search engine

#### `search()` và `within()`

```php
$hits = Article::search($query)
    ->within('articles_'.$tenant->id)
    ->take(20)
    ->get();
// Output: kết quả đến từ search projection/index; tenant filter và authorization vẫn phải được kiểm tra ở app.
```

**Bản chất.** `search()` gửi query tới engine Scout và `within()` chọn index/index alias. Kết quả có thể stale hoặc khác database; search engine không tự kế thừa Eloquent Policy.

**Khi dùng.** Dùng cho full-text/search ranking sau khi tenant/index scope đã rõ. Reconcile index khi model thay đổi và fallback khi engine unavailable.

> [!NOTE]
> Oracle là document ngoài tenant không xuất hiện dù search query rộng; test index lag, delete propagation, engine timeout và hydration query budget.

```php
use Laravel\Scout\Searchable;

class Article extends Model
{
    use Searchable;

    public function toSearchableArray(): array
    {
        return [
            'id' => (string) $this->getKey(),
            'title' => $this->title,
            'body' => $this->body,
            'tenant_id' => $this->tenant_id,
        ];
    }

    public function shouldBeSearchable(): bool
    {
        return $this->isPublished();
    }
}

$articles = Article::search($term)
    ->where('tenant_id', $tenant->getKey())
    ->get();
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

`database` engine phù hợp khi muốn full-text/LIKE không có dịch vụ riêng; engine ngoài hỗ trợ typo tolerance/facets/semantic tùy driver. Collection engine nạp candidates vào PHP, chỉ dành cho test/prototype/dataset rất nhỏ.

- Search index là projection eventual-consistent, không phải nguồn dữ liệu chuẩn. Queue hóa sync cho engine ngoài; sau save, search có thể chưa thấy bản ghi ngay.
- `shouldBeSearchable()` không áp dụng với `database` engine; ở đó filter bằng query database. Gọi `searchable()` trực tiếp trên model/collection có thể override điều kiện này.
- Search engine có thể trả ID/stale document ngoài quyền hiện tại. Áp tenant/filter trong query và authorize/serialize kết quả theo database policy trước khi trả dữ liệu; đừng coi index filter là security boundary duy nhất.
- Dùng `withoutSyncingToSearch()` khi bulk maintenance có chủ đích, sau đó reindex; không quên rằng index sẽ stale.
- `searchable()` trên query import theo chunk; `scout:import`, `scout:flush`, queue và engine-specific sync cần kế hoạch rebuild/rollback, rate limit và monitoring.
- PostgreSQL full-text `searchable()` schema, trigram/GIN và semantic/hybrid search phụ thuộc engine/extensions; đo query plan và relevance trên dữ liệu thật.
- Với Meilisearch, Scout có thể dùng native embedder của engine cho `semantic()`/`hybrid()` bằng embedding driver `meilisearch` và cấu hình `embedder`; khi đó Meilisearch tạo embedding cho document/query. Không trộn corpus được embed bởi model khác nếu chưa xác nhận cùng dimension/semantics, và vẫn áp quyền tenant ở query ứng dụng.
- Typesense hỗ trợ `semantic()`/`hybrid()` với embedding do Laravel AI SDK tạo từ `toSearchableEmbedding()`, embedding native của Typesense hoặc vector đã tính sẵn. Database engine cũng có semantic/hybrid search khi chạy PostgreSQL + `pgvector`; khai báo vector column nullable vì Scout ghi embedding sau khi model persist. `minSimilarity` chỉ khả dụng theo engine; validate backend capability, dimensions, full-text/vector schema và query plan trước khi bật.
- Chỉ bật unique indexing jobs khi muốn gộp job trùng cho cùng model: đăng ký `MakeSearchableUniquely`/`RemoveFromSearchUniquely`; chúng dựa trên cache lock, nên cache store và lock lifecycle là một phần của semantics. Unique dispatch giảm tải queue nhưng không thay việc xử lý eventual consistency hoặc reconcile index.
- `searchIndexShouldBeUpdated()` có thể bỏ reindex khi cột không liên quan đổi; phải tính cả create và các field quan hệ ảnh hưởng document. Sau khi dùng `withoutSyncingToSearch()`, có thể cần reindex/import có kiểm soát vì database và index đã lệch.
- Soft delete mặc định loại model khỏi index; `soft_delete => true` giữ bản ghi với cờ `__soft_deleted`, rồi `withTrashed()`/`onlyTrashed()` thay đổi tập kết quả. Xem đây là quyết định về dữ liệu nhạy cảm/retention, không chỉ là tùy chọn tiện lợi.

## Chọn package theo vấn đề

| Nhu cầu | Chọn | Không thay thế |
| --- | --- | --- |
| Báo lỗi field trước submit | Precognition | Validate/auth server khi submit |
| Rollout/kill switch/A-B | Pennant | Authorization hoặc config bí mật |
| SPA auth hoặc personal API token | Sanctum | OAuth server đầy đủ |
| Full-text/semantic search | Scout | Database source of truth và access policy |

## Ví dụ trọng tâm

API này minh họa frontend validation, feature flags, search indexing and SPA auth.

```php
$request->validate(['email' => ['required', 'email']]);
// Output: client nhận lỗi field-level trước submit đầy đủ; policy vẫn chạy ở server.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| Precognition | Live validation trước submit | UX hint, không thay validation/authorization submit thật |
| Pennant | Feature rollout/variant | Không phải authorization; scope/storage quyết định stickiness |
| Sanctum/Scout | Auth credential hoặc search projection | Cookie/token và search index có lifecycle/reconciliation riêng |

## Lưu ý khi sử dụng

> [!WARNING]
> Precognition là feedback loop; Pennant là feature decision; Scout/Sanctum có lifecycle khác.

## Tham khảo

- [Precognition Laravel 13](https://laravel.com/docs/13.x/precognition)
- [Pennant](https://laravel.com/docs/13.x/pennant)
- [Sanctum](https://laravel.com/docs/13.x/sanctum)
- [Scout](https://laravel.com/docs/13.x/scout)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
