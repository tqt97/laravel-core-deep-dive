# Tinker và data inspection an toàn

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; database, tenant scope và config cache cần kiểm chứng runtime.

> [!IMPORTANT]
> Tinker là application shell với side effect thật. Environment/database evidence phải được xác nhận trước; fixture/test mới là bằng chứng có thể replay trong CI.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Environment và connection evidence](#environment-va-connection-evidence)
- [Query và rollback boundary](#query-va-rollback-boundary)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `app()->environment()` | Đọc environment đang boot | Không đủ chứng minh DB/schema/tenant đúng |
| `DB::connection()->getDatabaseName()` | Đọc database thật của connection | Config cache/role/read-write có thể khác dự đoán |
| `Model::query()` | Inspect Eloquent với scope/cast/hydration | Query thật, có thể đọc nhiều dữ liệu hoặc lộ PII |
| `DB::transaction()` | Commit/rollback DB connection hiện tại | Không rollback external side effect/connection khác |

## Environment và connection evidence

#### `app()->environment()`

```php
$environment = app()->environment();
$connection = DB::connection();

return [
    'environment' => $environment,
    'database' => $connection->getDatabaseName(),
    'driver' => $connection->getDriverName(),
];
// Output: evidence cho environment và connection thực trước khi inspect/mutate.
```

**Bản chất.** `app()->environment()` đọc environment của application đã boot; nó không đọc `.env` bằng mắt và không chứng minh mọi config/connection đang dùng giá trị đó.

**Khi dùng.** Chạy trước query/mutation, sau đó xác nhận database, driver, schema và tenant scope.

> [!WARNING]
> Environment đúng không đảm bảo đang ở DB/schema đúng hoặc không phải production. Không log secret/DSN; thêm explicit guard trước destructive command.

#### `DB::connection()->getDatabaseName()`

```php
$connection = DB::connection('mysql');
return [
    'name' => $connection->getDatabaseName(),
    'driver' => $connection->getDriverName(),
    'prefix' => $connection->getTablePrefix(),
];
// Output: tên database/driver/prefix của connection đã resolve, không phải giá trị config suy đoán.
```

**Bản chất.** API đọc metadata từ connection thực. Với read/write split, database name đúng chưa chứng minh query đi đúng role/node hoặc replica đã fresh.

**Khi dùng.** Dùng trước inspect dữ liệu nhạy cảm, migration thủ công hoặc so sánh tenant/database.

> [!NOTE]
> Test connection role, transaction hiện tại và replica lag riêng. Không log password/DSN khi thu thập evidence.

## Query và rollback boundary

#### `Model::query()`

```php
$users = User::query()
    ->select(['id', 'email'])
    ->where('active', true)
    ->orderBy('id')
    ->limit(10)
    ->get();
// Output: tối đa 10 user active, chỉ hydrate hai cột được chọn.
```

**Bản chất.** `Model::query()` tạo Eloquent Builder; global scope, local scope, cast và hydration tham gia kết quả. Nó không phải raw SQL proof như `DB::table()`/database client.

**Khi dùng.** Luôn giới hạn cột, dòng và thứ tự khi inspect. Dùng `toSql()`/bindings/EXPLAIN cho query evidence; dùng feature test với fixture cho use-case evidence.

> [!WARNING]
> Tinker query đọc DB thật và có thể lộ PII hoặc hydrate quá nhiều rows. Không truyền path/filter user-controlled vào shell inspection.

#### `DB::transaction()`

```php
final class PreviewRollback extends RuntimeException {}
$preview = null;

try {
    DB::transaction(function () use ($id, &$preview): void {
        $user = User::query()->lockForUpdate()->findOrFail($id);
        $user->update(['last_seen_at' => now()]);
        $preview = $user->fresh()->only(['id', 'last_seen_at']);
        throw new PreviewRollback;
    });
} catch (PreviewRollback) {
    // Cố ý throw để transaction manager rollback DB mutation.
}
// Output: preview được tạo trong transaction; mutation DB bị rollback bởi exception.
```

**Bản chất.** `DB::transaction()` quản lý commit/rollback trên connection hiện tại. Nó không hoàn tác email, HTTP, file, queue đã dispatch hoặc side effect của connection khác.

**Khi dùng.** Dùng để thử mutation an toàn trên fixture; để exception đi ra cho transaction manager xử lý, không gọi rollback thủ công rồi tiếp tục callback.

> [!IMPORTANT]
> Transaction không phải undo toàn hệ thống. Test connection, nested transaction/savepoint và external side effect riêng; production use case cần outbox/after-commit khi phù hợp.

## Flow tham khảo

```php
$evidence = [
    'environment' => app()->environment(),
    'database' => DB::connection()->getDatabaseName(),
];

$users = User::query()
    ->select(['id', 'email'])
    ->orderBy('id')
    ->limit(10)
    ->get();
// Output: evidence environment/database và sample query bị giới hạn; không phải production authorization proof.
```

Khi mutation cần thử, dùng fixture riêng hoặc transaction rollback strategy. Ghi exact command, version, environment, database, tenant và model scope để người khác replay được kết quả.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Xác nhận environment boot | `app()->environment()` | Không chứng minh connection/schema |
| Xác nhận DB thực | `getDatabaseName()` | Không chứng minh role/replica freshness |
| Inspect model có scope/cast | `Model::query()` | Không phải raw SQL/plan proof |
| Preview mutation DB | `DB::transaction()` + throw | Không rollback external side effect |
| Reproduce trong CI | Fixture/feature test | Tinker history không đủ reproducible |
| Inspect SQL/schema trực tiếp | Database client/EXPLAIN | Bypass app container/authorization behavior |

## Giới hạn bằng chứng

- **Static evidence:** environment, connection, Eloquent query và transaction cards được đối chiếu với rule.
- **Chưa có runtime evidence:** chưa chạy Tinker trên database thật, read/write split, replica lag, lock isolation hoặc production config cache.
- **Khi tích hợp:** test explicit environment guard, tenant scope, PII redaction, query limit, transaction rollback và replayable fixture.

## Tham khảo

- [Artisan Tinker](https://laravel.com/docs/13.x/artisan#tinker)
- [Database Transactions](https://laravel.com/docs/13.x/database#database-transactions)
- [Eloquent](https://laravel.com/docs/13.x/eloquent)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
