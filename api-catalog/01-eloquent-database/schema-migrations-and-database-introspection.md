# Schema Builder, Migrations và database introspection

> Laravel 13.x · Đối chiếu docs migration/database; DDL behavior phụ thuộc engine, lock, table size và phiên bản. Migration chạy production phải có rollback/recovery plan và đánh giá lock/online DDL.

## Tạo schema và constraints

```php
Schema::create('reservations', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->constrained()->restrictOnDelete();
    $table->string('external_key');
    $table->string('status', 24);
    $table->timestamps();

    $table->unique(['user_id', 'external_key'], 'reservations_user_external_unique');
    $table->index(['status', 'created_at']);
});
```

- Unique/FK/check constraint là enforcement cuối cùng cho invariant DB; validation/Eloquent rule chỉ cải thiện UX, không chặn race.
- Index thứ tự cột theo query pattern: composite `(status, created_at)` phục vụ prefix filter/order phù hợp, không tự tối ưu mọi truy vấn khác.
- Đặt tên index ngắn, ổn định; auto-generated name có thể vượt giới hạn database hoặc khó xử lý khi rename table/column.
- `restrictOnDelete`, `cascadeOnDelete`, `nullOnDelete` thay đổi semantics vòng đời dữ liệu; chọn theo ownership/domain, không chỉ theo tiện tay.
- `foreignId()->constrained()` dựa naming convention; với table/key custom hãy truyền tham số tường minh.

## Sửa migration schema: thêm, đổi, xóa

```php
Schema::table('users', function (Blueprint $table): void {
    $table->string('display_name', 160)->nullable();
    $table->index(['tenant_id', 'created_at'], 'users_tenant_created_idx');
});
```

```php
Schema::table('users', function (Blueprint $table): void {
    // Khi dùng change(), khai báo lại mọi modifier cần giữ.
    $table->string('email', 320)->nullable(false)->change();
});
```

`change()` thay định nghĩa column nhưng không tự thay indexes. Khai báo lại modifiers cần giữ như `nullable`, `default`, `unsigned`, `comment`; kiểm tra hỗ trợ theo Laravel/engine version và không mặc định cài Doctrine DBAL chỉ để đổi column trên Laravel hiện hành. DDL có thể auto-commit, scan/rewrite cả table hoặc giữ lock; `DB::transaction()` không bảo đảm rollback DDL trên mọi engine.

Không sửa migration đã chạy ở environment dùng chung để “đồng bộ code”; tạo migration mới. `down()` cần tương ứng và an toàn, nhưng rollback destructive production thường cần migration forward-fix/backup thay vì chạy ngược mù quáng.

## `Schema::hasTable/hasColumn` và idempotency

```php
if (! Schema::hasColumn('legacy_records', 'archived_at')) {
    Schema::table('legacy_records', function (Blueprint $table): void {
        $table->timestamp('archived_at')->nullable();
    });
}
```

Schema introspection hữu ích cho migration repair/tooling có chủ đích; không biến migration thành reconciliation engine. Check-then-create có race khi nhiều deploy/migration runner chạy song song, và `down()` cần biết chính migration đó có sở hữu object hay không. Ưu tiên migration versioned, lock migration runner và deploy một writer.

Các API thường dùng: `hasTable`, `hasColumn`, `hasIndex`, `hasForeignKey`, `getColumnListing`, `getColumns`, `getIndexes`, `getForeignKeys`, `getTables`, `getViews`. `hasIndex($table, $indexOrColumns, $type)` hữu ích cho tooling kiểm tra tên/cột và loại index; không biến check-then-DDL thành thao tác atomic. Introspection/return shape phụ thuộc grammar/driver; hạn chế chạy trên request path hoặc vòng lặp từng bảng.

## Safe rollout: expand → backfill → contract

Thay đổi breaking trên dữ liệu lớn nên tách deploy:

1. **Expand:** thêm nullable column/table/index mà code cũ vẫn chạy được.
2. **Deploy dual-compatible code:** đọc cũ/mới hoặc ghi cả hai theo thứ tự an toàn.
3. **Backfill theo batch:** `chunkById`/job, idempotent, checkpoint, throttle và metric; không lock table lâu trong migration.
4. **Verify:** so sánh count/checksum/null rate và error budget.
5. **Contract:** bỏ fallback/column cũ sau khi mọi node/job/consumer đã chuyển.

`nullable(false)` cần biết backfill hoàn tất và default semantics đúng; thêm `NOT NULL`/index có thể scan table. Với zero-downtime, đọc release notes của engine và migration strategy cụ thể.

## DB-specific DDL và Schema facade

| API | Công dụng | Trade-off |
| --- | --- | --- |
| `Schema::create/table` | DDL portable ở mức framework | Driver vẫn có khác biệt về type/constraint/locking |
| `Blueprint::foreignId()->constrained()` | FK theo convention | Tên table/key custom cần khai báo rõ |
| `change()` | Sửa type/modifiers column | Khai báo lại modifiers; index riêng; engine-specific lock/rewrite |
| `Schema::disableForeignKeyConstraints()` | Import/maintenance có kiểm soát | Có thể làm dữ liệu invalid; luôn re-enable trong `finally` và validate sau |
| `Schema::withoutForeignKeyConstraints($callback)` | Tạm tắt FK trong callback rồi khôi phục theo wrapper của framework | Dùng scope thật hẹp; thao tác không kiểm tra lại tính toàn vẹn những row đã ghi |
| `Schema::getIndexes()`/`getForeignKeys()` | Introspection/diagnostics | Không thay migration state; shape phụ thuộc driver |
| `Schema::hasIndex()`/`hasForeignKey()` | Kiểm tra tên hoặc cột/index constraint trong tooling | Không thay migration runner/lock; có thể race nếu dùng để quyết định DDL |
| `DB::pretend($callback)` | Ghi nhận SQL thay vì thực thi trong callback | Dry-run aid, không chứng minh SQL sẽ chạy thành công/DDL safe |
| `php artisan schema:dump` | Tạo baseline schema dump | Có thể squash history; giữ migrations sau dump và backup trước deployment |

Không chạy `disableForeignKeyConstraints()` cho convenience trên production. Nếu buộc phải dùng, scope hẹp, luôn bật lại, và chạy integrity checks; một số engine/DDL semantics không thể khôi phục transaction như mong muốn.

### PostgreSQL transaction pooler và kết nối direct

Laravel 13 hỗ trợ `pooled => true` cho PostgreSQL qua pooler transaction-mode như PgBouncer, RDS Proxy hoặc Neon. Framework tự bật emulated prepares cho pooled connection. Cấu hình `direct` khi migrations/schema dump/restore hoặc maintenance cần session/DDL semantics của kết nối thẳng:

```php
'pgsql' => [
    'driver' => 'pgsql',
    'pooled' => env('DB_POOLED', false),
    'direct' => array_filter([
        'host' => env('DB_DIRECT_HOST'),
        'port' => env('DB_DIRECT_PORT'),
        'username' => env('DB_DIRECT_USERNAME'),
        'password' => env('DB_DIRECT_PASSWORD'),
    ]),
],
```

Laravel tự chọn direct connection cho một số lệnh schema/introspection khi có cấu hình đó; trong app có thể yêu cầu bằng `DB::connection('pgsql::direct')`. Transaction pooler không giữ session state sau transaction; không dựa vào session advisory lock, temporary table hay `SET` ngoài transaction. Kiểm tra network/SSL, permissions và các lệnh Artisan trong topology thật trước cutover.

Với thao tác import có kiểm soát, wrapper giúp giới hạn phạm vi tắt constraint:

```php
Schema::withoutForeignKeyConstraints(function (): void {
    // Import theo thứ tự tùy chỉnh; chỉ làm trong maintenance workflow có kiểm soát.
});
```

Wrapper bảo đảm luồng bật/tắt theo implementation của connection, nhưng không biến dữ liệu vi phạm FK thành hợp lệ. Chạy kiểm tra orphan/integrity sau import; không dùng để né thiết kế thứ tự insert hoặc constraint đúng.

## DDL, transaction và parallel deploy

- `migrate --pretend` giúp xem SQL dự kiến; đọc query và kiểm tra trên DB clone có kích thước gần production.
- `migrate --isolated` dùng cache lock để chỉ một process migrate; nodes phải chia sẻ lock-capable cache. Lock không giải quyết deadlock/unsafe DDL.
- `migrate --step`/migration batches ảnh hưởng rollback bookkeeping, không biến schema changes thành atomic.
- PostgreSQL transaction DDL có thể rollback nhiều thao tác; MySQL/MariaDB có implicit commits cho nhiều DDL. Luôn theo engine docs.
- Schema dump giúp bootstrap nhanh nhưng không thay việc version migrations, deploy ordering và backup.

## Seeders và factories: dữ liệu lặp lại có kiểm soát

```php
use Illuminate\Database\Eloquent\Factories\Sequence;

$author = User::factory()->create();

Post::factory()
    ->count(12)
    ->for($author, 'author')
    ->state(new Sequence(
        ['status' => 'draft'],
        ['status' => 'published'],
    ))
    ->create();
```

- Factory mô tả fixture có thể tái lập; state/sequence giúp sinh tổ hợp có chủ đích thay vì random data thiếu invariant.
- `for`, `has`, `hasAttached` tạo relation graph; `recycle($model)` tái dùng model chung cho relations tương thích, tránh factory tạo bản ghi cha mới cho từng child.
- `make()` chỉ tạo model trong memory; `create()` persist DB. Quiet factory variants không phát model events; dùng khi chủ đích bỏ observer side effects.
- `WithoutModelEvents` trên seeder tắt events cả seeders được gọi tiếp; nếu observer tạo dữ liệu phụ/index/audit, seeding có thể không tái hiện production behavior.
- `db:seed` trong production cần `--force`; không chạy `migrate:fresh`/`db:wipe` trên dữ liệu thật. Seeder production nên idempotent và không phụ thuộc Faker/random.

Seeders là công cụ tạo baseline/demo/test data, không phải migration schema hay data migration tin cậy. Data backfill production cần checkpoint, batch, logging và recovery semantics riêng.

## Chọn nhanh

- Invariant dữ liệu: constraint DB trước, validation sau để đưa lỗi thân thiện.
- Thay đổi bảng lớn: expand/backfill/contract, không chạy data migration nặng trong deploy lock.
- Cần introspection: `Schema::get*` cho tooling/admin diagnostics, không query mỗi request.
- Muốn xem SQL migration: `--pretend`, sau đó review với engine thực tế.
- Muốn chạy migration an toàn nhiều node: lock + single migration runner + backward-compatible deploy.

## Nguồn chính thức

- [Migrations](https://laravel.com/docs/13.x/migrations)
- [Database](https://laravel.com/docs/13.x/database)
- [PostgreSQL pooled connections](https://laravel.com/docs/13.x/database#pooled-postgresql-connections)
- [Schema facade API](https://api.laravel.com/docs/13.x/Illuminate/Support/Facades/Schema.html)
