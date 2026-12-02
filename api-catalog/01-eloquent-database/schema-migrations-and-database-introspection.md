# Schema Builder, Migrations và database introspection

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. DDL và metadata phụ thuộc database engine, lock/implicit commit và connection; phải review SQL thật trước rollout.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Tạo schema và constraints](#tao-schema-va-constraints)
- [Sửa migration schema: thêm, đổi, xóa](#sua-migration-schema-them-doi-xoa)
- [`Schema::hasTable/hasColumn` và idempotency](#schemahastablehascolumn-va-idempotency)
- [Safe rollout: expand → backfill → contract](#safe-rollout-expand-backfill-contract)
- [DB-specific DDL và Schema facade](#db-specific-ddl-va-schema-facade)
- [DDL, transaction và parallel deploy](#ddl-transaction-va-parallel-deploy)
- [Seeders và factories: dữ liệu lặp lại có kiểm soát](#seeders-va-factories-du-lieu-lap-lai-co-kiem-soat)
- [Chọn nhanh](#chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Rủi ro cần kiểm soát |
| --- | --- | --- |
| Schema::create, Schema::table | Tạo hoặc thay đổi table | DDL lock, backward compatibility và rollback trên engine thật |
| nullable, change | Điều chỉnh nullability/type/modifier | Backfill dữ liệu trước khi siết constraint; khai báo lại modifier cần giữ |
| foreignId()->constrained | Tạo foreign key theo convention | Tên bảng/column và hành vi cascade phải khớp domain |
| disableForeignKeyConstraints, withoutForeignKeyConstraints | Tạm bỏ kiểm tra FK | Không dùng như cách chữa dữ liệu sai trên production |
| Schema::hasTable, hasColumn, hasIndex | Introspection điều kiện | Không biến runtime check thành thay thế migration history |
| Schema::getIndexes, Schema::getForeignKeys, Schema::get* | Đọc metadata schema | Shape phụ thuộc driver; cần test MySQL/PostgreSQL riêng |
## Tạo schema và constraints

```php
Schema::create('reservations', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->constrained()->restrictOnDelete();
    $table->string('external_key');
    $table->string('status', 24);
    // Output: migration định nghĩa bảng, khóa ngoại và cột status trên connection migration.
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
    // Output: schema được mở rộng bằng nullable column và composite index.
});
```

```php
Schema::table('users', function (Blueprint $table): void {
    // Khi dùng change(), khai báo lại mọi modifier cần giữ.
    $table->string('email', 320)->nullable(false)->change();
    // Output: email chuyển thành NOT NULL; modifier không khai báo lại có thể bị mất tùy grammar.
});
```

`change()` thay định nghĩa column nhưng không tự thay indexes. Khai báo lại modifiers cần giữ như `nullable`, `default`, `unsigned`, `comment`; kiểm tra hỗ trợ theo Laravel/engine version và không mặc định cài Doctrine DBAL chỉ để đổi column trên Laravel hiện hành. DDL có thể auto-commit, scan/rewrite cả table hoặc giữ lock; `DB::transaction()` không bảo đảm rollback DDL trên mọi engine.

Không sửa migration đã chạy ở environment dùng chung để “đồng bộ code”; tạo migration mới. `down()` cần tương ứng và an toàn, nhưng rollback destructive production thường cần migration forward-fix/backup thay vì chạy ngược mù quáng.

## `Schema::hasTable/hasColumn` và idempotency


#### `Schema::hasTable`

```php
if (Schema::hasTable('legacy_orders')) {
    // Chỉ chạy nhánh tương thích khi table tồn tại.
}
// Output: bool; check table trên connection hiện tại, không thay migration version.
```

**Bản chất.** `hasTable()` đọc metadata hiện tại của connection và trả boolean; nó không biết migration history hoặc trạng thái các connection khác.

**Khi dùng.** Dùng trong compatibility check hoặc tooling có chủ đích; không dùng mỗi request để quyết định schema application.

> [!WARNING]
> Check-then-create chạy đồng thời trên hai deploy runner vẫn có race; migration phải có lock/owner/version rõ và xử lý duplicate object thay vì coi boolean check là atomic.

#### `Schema::hasColumn`

```php
if (Schema::hasColumn('users', 'timezone')) {
    // Chạy nhánh tương thích khi column đã tồn tại.
}
// Output: bool; check column trên connection hiện tại.
```

**Bản chất.** `hasColumn()` kiểm tra metadata của một column hiện hữu, nhưng không chứng minh kiểu, index, nullability hay migration đã hoàn tất trên mọi node.

**Khi dùng.** Dùng cho code chuyển tiếp hoặc tooling repair; với migration bình thường, versioned migration vẫn là nguồn sự thật.

> [!NOTE]
> `true` chỉ nói column tồn tại. Nếu code phụ thuộc type/default/index, phải introspect hoặc assert thêm các thuộc tính đó thay vì coi check này là compatibility proof.



Schema introspection hữu ích cho migration repair/tooling có chủ đích; không biến migration thành reconciliation engine. Check-then-create có race khi nhiều deploy/migration runner chạy song song, và `down()` cần biết chính migration đó có sở hữu object hay không. Ưu tiên migration versioned, lock migration runner và deploy một writer.

Các API thường dùng: `hasTable`, `hasColumn`, `hasIndex`, `hasForeignKey`, `getColumnListing`, `getColumns`, `getIndexes`, `getForeignKeys`, `getTables`, `getViews`. `hasIndex($table, $indexOrColumns, $type)` hữu ích cho tooling kiểm tra tên/cột và loại index; không biến check-then-DDL thành thao tác atomic. Introspection/return shape phụ thuộc grammar/driver; hạn chế chạy trên request path hoặc vòng lặp từng bảng.

> [!NOTE]
> Runtime introspection không thay migration history; nhiều connection có thể có schema khác nhau.

## Safe rollout: expand → backfill → contract


#### `nullable(false)`

```php
Schema::table('orders', function (Blueprint $table): void {
    $table->string('status')->nullable(false)->change();
});
// Output: migration yêu cầu mọi row hiện tại hợp lệ trước khi NOT NULL được áp dụng.
```

**Bản chất.** Siết nullable là schema contract change: mọi row hiện hữu phải hợp lệ trước khi DDL chạy.

**Khi dùng.** Backfill và verify NULL rate trước, sau đó mới contract schema; với bảng lớn cần expand/backfill/contract thay vì đổi breaking trong một deploy.

> [!WARNING]
> `change()`/DDL semantics phụ thuộc grammar/driver; review SQL thật bằng `--pretend` và kế hoạch lock trước khi chạy production.

> [!NOTE]
> Không xem migration pass là bằng chứng application code đã gửi field mới trên mọi path.

Thay đổi breaking trên dữ liệu lớn nên tách deploy:

1. **Expand:** thêm nullable column/table/index mà code cũ vẫn chạy được.
2. **Deploy dual-compatible code:** đọc cũ/mới hoặc ghi cả hai theo thứ tự an toàn.
3. **Backfill theo batch:** `chunkById`/job, idempotent, checkpoint, throttle và metric; không lock table lâu trong migration.
4. **Verify:** so sánh count/checksum/null rate và error budget.
5. **Contract:** bỏ fallback/column cũ sau khi mọi node/job/consumer đã chuyển.

`nullable(false)` cần biết backfill hoàn tất và default semantics đúng; thêm `NOT NULL`/index có thể scan table. Với zero-downtime, đọc release notes của engine và migration strategy cụ thể.

## DB-specific DDL và Schema facade


#### `Schema::create`

```php
Schema::create('users', function (Blueprint $table): void {
    $table->id();
    $table->string('timezone')->nullable();
});
// Output: migration tạo table users; rollback/lock DDL phải được kiểm chứng riêng theo engine.
```

**Bản chất.** `Schema::create()` phát DDL tạo table qua grammar của connection; lock, implicit commit và rollback phụ thuộc engine.

**Khi dùng.** Dùng cho migration có expand/contract; không gộp breaking DDL với deploy code chưa tương thích.

> [!NOTE]
> Table mới có thể chưa được code cũ biết tới, nhưng index/FK trong cùng migration vẫn có thể giữ lock; kiểm tra SQL và thời gian chạy trên kích thước dữ liệu dự kiến.


#### `Schema::table`

```php
Schema::table('users', function (Blueprint $table): void {
    $table->string('timezone')->nullable();
});
// Output: table users được alter; DDL lock và backward compatibility phụ thuộc engine.
```

**Bản chất.** `Schema::table()` alter một table hiện hữu thông qua Blueprint. Khác `Schema::create()`, nó phải tương thích với dữ liệu và code đang chạy trên table đó.

**Khi dùng.** Dùng cho migration expand/contract; tách column/index nullable khỏi bước contract nếu bảng lớn hoặc deploy rolling.

> [!WARNING]
> `Schema::table()` không tự làm thay đổi an toàn không lock. DDL có thể scan/rewrite table hoặc block request; migration phải có kế hoạch lock và rollback riêng.


#### `Blueprint::foreignId()->constrained()`

```php
$table->foreignId('team_id')->constrained()->cascadeOnDelete();
// Output: foreign key tới teams.id; tên bảng/column suy ra theo convention.
```

**Bản chất.** `foreignId()->constrained()` tạo cột khóa và foreign key theo convention; tên/cascade suy ra phải được kiểm tra với schema thật.

**Khi dùng.** Dùng khi convention local khớp bảng/khóa; nếu tên bất thường, khai báo tường minh thay vì tin vào suy luận.

> [!NOTE]
> `constrained()` suy luận table/key theo convention; tên lệch sẽ tạo FK sai hoặc migration fail, còn cascade phải khớp thứ tự xóa của domain.


#### `change()`

```php
$table->string('name', 120)->change();
// Output: column được alter; phải mô tả lại modifier muốn giữ vì engine có thể bỏ modifier không khai báo.
```

**Bản chất.** `change()` alter column hiện hữu; modifier không khai báo lại có thể bị mất tùy grammar/engine.

**Khi dùng.** Dùng trong migration có test trên engine thật; khai báo lại nullable/default/comment/index modifier cần giữ.

> [!NOTE]
> `change()` có thể làm mất modifier không khai báo lại (default, unsigned, collation); kiểm tra SQL sinh ra và chạy test trên đúng engine production.


#### `Schema::disableForeignKeyConstraints()`

```php
Schema::disableForeignKeyConstraints();
// Output: kiểm tra ràng buộc bị tắt trong connection hiện tại; không phải cơ chế đồng bộ đa connection.
```

**Bản chất.** API này tạm tắt enforcement FK ở connection hiện tại; nó không kiểm tra lại integrity và không đồng bộ toàn hệ thống.

**Khi dùng.** Chỉ dùng trong thao tác dữ liệu có thứ tự phụ thuộc rõ; không coi việc tắt FK là cách sửa dữ liệu sai.

> [!NOTE]
> Tắt FK không làm dữ liệu hợp lệ; luôn có integrity check sau callback và scope connection rõ.


#### `Schema::withoutForeignKeyConstraints($callback)`

```php
Schema::withoutForeignKeyConstraints(function (): void {
    DB::table('legacy_rows')->truncate();
});
// Output: callback chạy trong vùng tạm tắt FK; exception vẫn phải được xử lý/rollback theo transaction.
```

**Bản chất.** Callback chạy trong scope tạm tắt FK rồi khôi phục setting; dữ liệu sai vẫn tồn tại nếu callback không tự validate.

**Khi dùng.** Dùng trong callback ngắn có rollback/audit; việc tắt FK không tắt validation domain.

> [!NOTE]
> Exception trong callback không tự hoàn tác dữ liệu đã ghi nếu engine không rollback thao tác đó. Test orphan/integrity sau callback và chọn transaction hoặc cleanup compensation theo engine thực tế.


#### `Schema::getIndexes()`

```php
$indexes = Schema::getIndexes('users');
// Output: metadata index của table; shape phụ thuộc driver.
```

**Bản chất.** `getIndexes()` trả metadata index theo driver; shape và option không nên được coi là portable JSON contract.

**Khi dùng.** Dùng cho audit/repair hoặc migration guard; normalize metadata theo driver trước khi so sánh.

> [!NOTE]
> Cùng một index có thể khác tên/option giữa MySQL và PostgreSQL; tooling phải so sánh columns/uniqueness theo semantics, không so sánh raw metadata JSON.

> [!NOTE]
> Metadata index khác shape giữa driver; normalize field cần dùng trước khi so sánh.


#### `getForeignKeys()`

```php
$foreignKeys = Schema::getForeignKeys('orders');
// Output: metadata foreign key; dùng để audit, không tự sửa schema.
```

**Bản chất.** `getForeignKeys()` đọc metadata constraint hiện tại; nó phù hợp audit nhưng không tự suy ra migration cần chạy.

**Khi dùng.** Dùng cho audit/repair tool theo driver; không dùng để quyết định schema mỗi request.

> [!NOTE]
> `getForeignKeys()` chỉ phản ánh schema trên connection được chọn; nó không cho biết migration nào sở hữu constraint. Tool drift phải đối chiếu tên/columns/on-delete với migration manifest và báo khác biệt, không tự sửa production.


#### `Schema::hasIndex()`

```php
$exists = Schema::hasIndex('users', 'users_email_unique');
// Output: bool; name/index columns phải khớp semantics driver.
```

**Bản chất.** `hasIndex()` kiểm tra index hiện hữu theo tên/columns; dùng để guard migration, không thay thế migration repository.

**Khi dùng.** Dùng để làm migration idempotent; kiểm tra tên/index columns theo semantics engine.


| `API` | Công dụng | Trade-off |
| `---` | --- | --- |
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

> [!NOTE]
> Idempotence check theo tên index có thể khác engine; kiểm tra cả columns nếu migration yêu cầu.


#### `Schema::hasForeignKey()`

```php
$exists = Schema::hasForeignKey('orders', 'orders_user_id_foreign');
// Output: bool; kết quả chỉ phản ánh constraint trên connection hiện tại.
```

**Bản chất.** `hasForeignKey()` kiểm tra foreign key theo tên hoặc columns tùy contract của framework/driver; nó không xác định migration owner hay tính hợp lệ của mọi row hiện tại.

**Khi dùng.** Dùng trong migration guard hoặc drift tooling đã normalize metadata; không dùng boolean này như lock atomic trước khi tạo constraint.

> [!WARNING]
> Hai runner có thể cùng thấy `false` rồi cùng tạo constraint. Migration runner phải có lock/ownership và phải xử lý duplicate-object error theo engine.

### PostgreSQL transaction pooler và kết nối direct

Laravel 13 hỗ trợ `pooled => true` cho PostgreSQL qua pooler transaction-mode như PgBouncer, RDS Proxy hoặc Neon. Framework tự bật emulated prepares cho pooled connection. Cấu hình `direct` khi migrations/schema dump/restore hoặc maintenance cần session/DDL semantics của kết nối thẳng:


Laravel tự chọn direct connection cho một số lệnh schema/introspection khi có cấu hình đó; trong app có thể yêu cầu bằng `DB::connection('pgsql::direct')`. Transaction pooler không giữ session state sau transaction; không dựa vào session advisory lock, temporary table hay `SET` ngoài transaction. Kiểm tra network/SSL, permissions và các lệnh Artisan trong topology thật trước cutover.

Với thao tác import có kiểm soát, wrapper giúp giới hạn phạm vi tắt constraint:


Wrapper bảo đảm luồng bật/tắt theo implementation của connection, nhưng không biến dữ liệu vi phạm FK thành hợp lệ. Chạy kiểm tra orphan/integrity sau import; không dùng để né thiết kế thứ tự insert hoặc constraint đúng.

## DDL, transaction và parallel deploy

- `migrate --pretend` giúp xem SQL dự kiến; đọc query và kiểm tra trên DB clone có kích thước gần production.
- `migrate --isolated` dùng cache lock để chỉ một process migrate; nodes phải chia sẻ lock-capable cache. Lock không giải quyết deadlock/unsafe DDL.
- `migrate --step`/migration batches ảnh hưởng rollback bookkeeping, không biến schema changes thành atomic.
- PostgreSQL transaction DDL có thể rollback nhiều thao tác; MySQL/MariaDB có implicit commits cho nhiều DDL. Luôn theo engine docs.
- Schema dump giúp bootstrap nhanh nhưng không thay việc version migrations, deploy ordering và backup.

## Seeders và factories: dữ liệu lặp lại có kiểm soát


- Factory mô tả fixture có thể tái lập; state/sequence giúp sinh tổ hợp có chủ đích thay vì random data thiếu invariant.
- `for`, `has`, `hasAttached` tạo relation graph; `recycle($model)` tái dùng model chung cho relations tương thích, tránh factory tạo bản ghi cha mới cho từng child.
- `make()` chỉ tạo model trong memory; `create()` persist DB. Quiet factory variants không phát model events; dùng khi chủ đích bỏ observer side effects.
- `WithoutModelEvents` trên seeder tắt events cả seeders được gọi tiếp; nếu observer tạo dữ liệu phụ/index/audit, seeding có thể không tái hiện production behavior.
- `db:seed` trong production cần `--force`; không chạy `migrate:fresh`/`db:wipe` trên dữ liệu thật. Seeder production nên idempotent và không phụ thuộc Faker/random.

Seeders là công cụ tạo baseline/demo/test data, không phải migration schema hay data migration tin cậy. Data backfill production cần checkpoint, batch, logging và recovery semantics riêng.

## Chọn nhanh


#### `Schema::getColumnListing()`

```php
$columns = Schema::getColumnListing('orders');
// Output: danh sách tên column theo connection; không bao gồm đầy đủ type/default/index metadata.
```

**Bản chất.** `getColumnListing()` chỉ trả tên column của table. Nó phù hợp để biết field có tồn tại theo tên, không phải để so sánh đầy đủ schema contract.

**Khi dùng.** Dùng cho tooling nhẹ hoặc compatibility check; dùng `getColumns()` khi cần type/nullability/default.

> [!NOTE]
> So sánh danh sách tên không phát hiện đổi type, collation, generated expression hoặc index. Drift checker phải chọn API metadata tương ứng với invariant cần kiểm tra.


#### `Schema::getColumns()`

```php
$columns = Schema::getColumns('orders');
// Output: metadata column theo grammar/driver; field và shape cần normalize trước khi compare.
```

**Bản chất.** `getColumns()` đọc metadata chi tiết hơn listing, nhưng return shape vẫn phụ thuộc driver và quyền introspection.

**Khi dùng.** Dùng để audit type/nullability/default hoặc sinh báo cáo drift; không dùng raw metadata làm contract portable giữa MySQL và PostgreSQL.

> [!NOTE]
> Hãy chuẩn hóa tên, type và nullability theo driver trước khi diff; khác biệt format không đồng nghĩa schema behavior khác.


#### `Schema::getTables()` và `Schema::getViews()`

```php
$tables = Schema::getTables();
$views = Schema::getViews();
// Output: metadata table/view theo connection; không phải migration manifest.
```

**Bản chất.** `getTables()` và `getViews()` liệt kê object schema hiện tại; kết quả phụ thuộc grammar, database user và naming rules của driver.

**Khi dùng.** Dùng trong tooling/health check có kiểm soát để phát hiện object ngoài manifest; không gọi mỗi request hoặc suy luận portability từ SQLite.

> [!NOTE]
> Danh sách object không cho biết object được migration nào sở hữu. Drift tool phải đối chiếu manifest/version và báo cáo trước khi sửa production.

- Invariant dữ liệu: constraint DB trước, validation sau để đưa lỗi thân thiện.
- Thay đổi bảng lớn: expand/backfill/contract, không chạy data migration nặng trong deploy lock.
- Cần introspection: `Schema::get*` cho tooling/admin diagnostics, không query mỗi request.
- Muốn xem SQL migration: `--pretend`, sau đó review với engine thực tế.
- Muốn chạy migration an toàn nhiều node: lock + single migration runner + backward-compatible deploy.

## Ví dụ trọng tâm

Ví dụ này minh họa khác biệt giữa migration định nghĩa rollout và introspection chỉ đọc trạng thái schema hiện tại.

```php
if (Schema::hasIndex('orders', ['tenant_id', 'number'])) {
    // Chỉ tiếp tục khi constraint đã tồn tại.
}
// Output: metadata phản ánh schema của connection hiện tại; connection khác có thể trả kết quả khác.
```

## So sánh API gần nghĩa

| `API` | Khi dùng | Khác biệt cần nhớ |
| `---` | --- | --- |
| `Schema::create/table` | Định nghĩa thay đổi schema có version | Chạy qua migration history; cần kế hoạch lock, backward compatibility và rollback |
| `Schema::has*` | Compatibility check/tooling tại runtime | Không atomic với thao tác tạo object và không thay migration ownership |
| `Schema::getIndexes/getForeignKeys` | Đọc metadata cho audit/tooling | Shape phụ thuộc driver; cần normalize semantic fields |
| `DB::statement()` | DDL/feature riêng engine | Mất portability nhưng kiểm soát được SQL capability cụ thể |

## Lưu ý khi sử dụng

> [!WARNING]
> Schema introspection chỉ đọc trạng thái; migration mới là nơi định nghĩa rollout và lock/recovery plan.

## Tham khảo

- [Migrations](https://laravel.com/docs/13.x/migrations)
- [Database](https://laravel.com/docs/13.x/database)
- [PostgreSQL pooled connections](https://laravel.com/docs/13.x/database#pooled-postgresql-connections)
- [Schema facade API](https://api.laravel.com/docs/13.x/Illuminate/Support/Facades/Schema.html)

- [Tài liệu Laravel 13 — database](https://laravel.com/docs/13.x/database)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
