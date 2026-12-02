# Upgrade và compatibility checklist

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Upgrade an toàn là quản lý thời gian old/new code, schema, config, asset và worker cùng tồn tại. Composer pass không đồng nghĩa production compatibility.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Compatibility model](#compatibility-model)
- [Platform và dependency gate](#platform-va-dependency-gate)
- [Schema và release artifact](#schema-va-release-artifact)
- [Worker và rollout](#worker-va-rollout)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/command/strategy | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `composer check-platform-reqs` | Kiểm tra PHP/extensions thực tế | Không kiểm tra behavior/config/schema/provider |
| `composer validate --strict` | Kiểm tra composer.json/lock metadata | Không chạy integration test |
| `php artisan migrate --pretend` | Xem SQL migration dự kiến | Không thay apply trên database thật |
| `Schema::table()` | Expand schema tương thích | DDL lock/online migration phụ thuộc driver |
| `config:cache` | Build config release artifact | Secret/env phải sẵn trước khi build |
| `route:cache` | Compile route artifact | Closure/route naming/middleware cần tương thích |
| `queue:restart` | Drain worker bằng cache signal | Payload cũ vẫn có thể đang nằm trong queue |
| Expand/contract | Cho old/new release cùng chạy | Cần dual-read/write và cleanup window |
| Canary/rollback | Giới hạn blast radius | Rollback code không undo schema/destructive data change |

## Compatibility model

```text
old release + old worker + old schema
        \ overlap window / expand
new release + new worker + compatible schema
        -> drain -> contract/cleanup sau khi evidence đủ
# Output: old/new code và schema cùng chạy qua overlap window trước khi contract/destructive cleanup.
```

Một upgrade có nhiều contract: PHP extensions, Composer dependency, config artifact, database schema, queue payload, HTTP/API response, browser asset, cache serialization và external provider. Đổi một lớp mà không kiểm tra lớp còn lại tạo lỗi chỉ xuất hiện khi old/new process coexist.

> [!WARNING]
> Rollback application code không đồng nghĩa rollback database schema. Tránh migration destructive trong bước đầu nếu release cũ vẫn có thể query column/table đó.

## Platform và dependency gate

#### `composer check-platform-reqs`

```bash
composer check-platform-reqs
# Output: kiểm tra PHP/extensions thực tế của runtime có đáp ứng platform requirements hay không.
```

**Bản chất.** Command kiểm tra environment đang chạy, không giải quyết dependency behavior, config, database driver, browser binary hoặc provider contract.

**Khi dùng.** Chạy trên image/runtime gần production và trong release gate. Không chỉ chạy trên máy developer; CLI PHP và FPM/worker PHP có thể khác extension/config.

> [!WARNING]
> Khi kiểm tra, chạy command trong chính image/role sẽ serve traffic; pass trên CLI developer không đủ nếu FPM/worker dùng PHP binary hoặc extension set khác.

#### `composer validate --strict`

```bash
composer validate --strict
# Output: Composer kiểm tra composer.json, lock metadata và các cảnh báo package ở mức strict.
```

**Bản chất.** Đây là metadata/package hygiene gate. Nó không chứng minh dependency mới tương thích với code path, config, database hay integration provider.

**Khi dùng.** Chạy cùng `composer install` từ lock file, static analysis, test và audit policy. Ghi PHP version, Composer version, lock hash và package diff vào release evidence.

> [!IMPORTANT]
> Dependency solver pass chỉ chứng minh constraint có thể resolve; không chứng minh behavior backward-compatible.

> [!NOTE]
> Khi kiểm tra, lock hash/package diff phải được lưu trong release evidence; sau đó cần chạy test trên runtime target vì metadata hợp lệ không chứng minh extension/provider/schema contract.

## Schema và release artifact

#### `php artisan migrate --pretend`

```bash
php artisan migrate --pretend --database=mysql
# Output: hiển thị SQL migration dự kiến trên connection đã chọn; database chưa bị mutate.
```

**Bản chất.** `--pretend` giúp review SQL, nhưng không mô phỏng đầy đủ lock duration, data distribution, replication hoặc online DDL behavior.

**Khi dùng.** Review SQL/DDL, index size, nullable/default/backfill strategy và connection trước rollout. Với bảng lớn, benchmark/online migration trên staging có cardinality tương đương production.

> [!WARNING]
> Khi kiểm tra, pretend phải đúng connection/driver và migration path, nhưng không được dùng để khẳng định lock duration hoặc online DDL behavior; staging phải đo với cardinality gần production.

#### `Schema::table()` expand migration

```php
Schema::table('orders', function (Blueprint $table): void {
    $table->string('status_v2')->nullable()->index();
});

// Output: schema được mở rộng mà old code vẫn có thể bỏ qua column mới.
```

**Bản chất.** Expand migration thêm cấu trúc tương thích với old release: nullable column, table/index mới hoặc additive enum strategy. Backfill và enforcement được tách thành bước khác.

**Khi dùng.** Dùng cho expand → deploy readers → backfill → dual-write/verify → switch reads → enforce → contract. Kiểm tra DDL lock, default rewrite, index build và rollback trước khi chạy production.

> [!IMPORTANT]
> Khi kiểm tra, old release phải tiếp tục đọc/ghi được sau migration additive; nếu column mới là NOT NULL/đổi type khiến old code fail, đó không còn là expand migration an toàn.

#### `config:cache`

```bash
php artisan config:cache
# Output: config artifact được build từ environment/secret tại thời điểm command chạy.
```

**Bản chất.** Config cache là release artifact. Giá trị env/secret inject sau command không tự xuất hiện trong artifact; process đã boot cũng không tự reload.

**Khi dùng.** Build sau khi secret/config đã sẵn sàng, verify key/version đã redact, sau đó restart/reload PHP-FPM, worker, Horizon, Octane và scheduler theo lifecycle tương ứng.

> [!WARNING]
> Khi kiểm tra, thay environment sau khi build không được làm artifact đổi. Release gate phải đọc version/presence đã redact từ đúng artifact và xác nhận process mới đã nạp nó.

#### `route:cache`

```bash
php artisan route:cache
# Output: route collection được compile thành artifact; route closure và naming/middleware phải cache-compatible.
```

**Bản chất.** Route cache thay đổi bootstrap path và artifact được dùng bởi process mới. Route discovery, closure, controller signature, middleware alias và route name đều là compatibility surface.

**Khi dùng.** Chạy trong release build, kiểm tra route list/smoke endpoint sau cache và invalidate artifact đúng cách khi deploy. Không coi cache build pass là bằng chứng middleware/auth/URL behavior đúng.

> [!NOTE]
> Khi kiểm tra, route list trước/sau cache phải giữ name, URI, middleware và binding semantics; smoke test phải kiểm tra cả anonymous, authorized và forbidden branch.

## Worker và rollout

#### `queue:restart`

```bash
php artisan queue:restart
# Output: worker nhận tín hiệu thoát sau job hiện tại; supervisor phải khởi động worker mới.
```

**Bản chất.** Command gửi restart signal qua cache; worker không bị kill giữa job theo semantics graceful. Job đang chạy và payload đã nằm trong broker không tự được migrate.

**Khi dùng.** Sau config/code change cần restart worker theo rollout policy. Giữ old job class/field có thể deserialize trong overlap window; kiểm tra timeout, retry_after/visibility timeout và supervisor replacement.

> [!WARNING]
> Khi kiểm tra, sau restart signal, job đang chạy hoàn tất hoặc retry theo policy; worker mới phải có release/config version mới, còn payload cũ vẫn deserialize/handle được trong overlap window.

#### `Backward-compatible queued job`

```php
final class RebuildInvoice implements ShouldQueue
{
    public function __construct(
        public int $invoiceId,
        public ?string $format = null,
    ) {}

    public function handle(): void
    {
        $format = $this->format ?? 'legacy';
        InvoiceRenderer::for($format)->render($this->invoiceId);
    }
}

// Output: worker mới vẫn đọc payload cũ thiếu format trong thời gian overlap.
```

**Bản chất.** Queue payload là serialized contract giữa producer và worker, có thể tồn tại lâu hơn một release. Đổi namespace/class/property type hoặc xóa default có thể làm old payload fail unserialize/handle.

**Khi dùng.** Dùng scalar IDs, optional fields với default, tolerant reader và versioned payload khi cần. Tránh serialize raw model/closure; giữ compatibility code cho tới khi queue drain và retry/dead-letter đã được xử lý.

> [!IMPORTANT]
> Khi kiểm tra, deserialize payload được tạo bởi release cũ, chạy bằng worker mới và ngược lại trong staging; test retry/dead-letter vì chỉ happy path không chứng minh compatibility.

#### `Expand/contract application flow`

```php
$status = $order->status_v2 ?? $order->status;

$order->forceFill([
    'status' => $status,
    'status_v2' => StatusMapper::toV2($status),
])->save();

// Output: release mới đọc được cả schema cũ/mới và ghi song song trong migration window.
```

**Bản chất.** Expand/contract tách breaking schema change thành các bước additive, dual-read/write, verify rồi mới remove legacy. Đây là compatibility strategy, không phải một Laravel facade.

**Khi dùng.** Dùng khi old/new app, worker hoặc replica có thể coexist. Ghi rõ owner của backfill, mismatch metric, cutover flag, rollback behavior và điều kiện cleanup legacy column.

> [!WARNING]
> Khi kiểm tra, mismatch giữa old/new representation phải được đo trước cutover; rollback code phải còn đọc được schema/data đã expand, còn contract chỉ chạy sau khi old process/payload đã hết.

## Ví dụ trọng tâm

```text
1. Composer/platform gate: PHP/extensions, lock hash, package diff.
2. Migration pretend/review: additive schema, index/lock plan, rollback limit.
3. Build artifacts: config/route/view cache từ đúng environment.
4. Deploy new code: tolerant readers, old payload/schema vẫn đọc được.
5. Backfill + verify: mismatch/error/latency/query/queue metrics.
6. Restart/drain: worker, Horizon, Octane, scheduler và PHP-FPM.
7. Contract: bỏ legacy code/schema sau khi old process/payload đã hết.
# Output: mỗi bước có evidence, owner và kill/rollback threshold; không một lệnh đơn lẻ nào đại diện toàn bộ upgrade.
```

**Tiêu chí kiểm chứng:** mỗi bước có evidence và kill/rollback threshold; không dùng một lệnh `composer update` hoặc `queue:restart` để đại diện cho toàn bộ upgrade.

## So sánh API gần nghĩa

| Cơ chế | Dùng để | Không thay thế cho |
| --- | --- | --- |
| `check-platform-reqs` | Runtime PHP/ext gate | Behavior/integration test |
| `composer validate` | Package metadata gate | Runtime compatibility |
| `migrate --pretend` | Review SQL dự kiến | Lock/DDL test trên data thật |
| Expand migration | Additive schema | Backfill/contract cleanup |
| `config:cache` | Config artifact | Worker/process reload |
| `route:cache` | Route artifact | Auth/browser smoke test |
| `queue:restart` | Graceful worker drain | Old payload compatibility |
| Canary/rollback | Giảm blast radius | Undo destructive schema/data change |

## Lưu ý khi sử dụng

> [!WARNING]
> Passing Composer, test suite hoặc migration pretend không chứng minh browser, queue payload cũ, replica, cache serialization và external provider tương thích.

> [!NOTE]
> Release evidence nên ghi commit/lock hash, image/PHP version, migration duration, queue age, failed jobs, error/status distribution và rollback decision.

- Đọc upgrade guide/deprecation/removal và diff dependency trước khi code.
- Test old/new request, old/new worker, old/new schema và rollback trong overlap window.
- Không chạy destructive migration trước khi tất cả old process đã drain.
- Kiểm tra config/route/view artifact trên đúng image/runtime sẽ serve traffic.
- Giữ compatibility code đủ lâu cho retry/dead-letter và browser cache/asset TTL.

## Tham khảo

- [Tài liệu Laravel 13 — Deployment](https://laravel.com/docs/13.x/deployment)
- [Tài liệu Laravel 13 — Migrations](https://laravel.com/docs/13.x/migrations)
- [Tài liệu Laravel 13 — Queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
