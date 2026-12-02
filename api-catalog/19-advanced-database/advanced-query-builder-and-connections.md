# Advanced Query Builder và connections

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Phân biệt Eloquent Builder, Query Builder và raw SQL trước khi tối ưu. Connection được chọn là một phần của correctness contract, không chỉ là cấu hình performance.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Ba tầng truy vấn](#ba-tang-truy-van)
- [Query Builder nâng cao](#query-builder-nang-cao)
- [Raw SQL và bindings](#raw-sql-va-bindings)
- [Connection ownership](#connection-ownership)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `DB::table()` | Tạo Query Builder trả row/data thô | Không có model events, cast hoặc Policy tự động |
| `selectRaw()` | Thêm expression có bindings vào SELECT | Identifier không bind được; phải allowlist |
| `whereExists()` | Lọc theo sự tồn tại của correlated subquery | Correlation/index/query plan phải được đo |
| `whereColumn()` | So sánh column với column trong cùng query/subquery | Tên column là SQL identifier, không bind từ input tùy ý |
| `DB::select()` | Chạy raw SELECT với bindings | Driver SQL, result shape và injection responsibility |
| `DB::statement()` | Chạy statement không lấy result set | Không dùng cho user-controlled SQL/identifier |
| `DB::listen()` | Quan sát query event trong process | Bindings có thể chứa PII; listener không phải audit log |
| `DB::connection()` | Resolve connection cụ thể | Transaction/read-write role không tự lan sang connection khác |
| `Model::on()` | Query model trên connection chỉ định | Hydrated model persistence có thể quay về connection đó |
| `useWritePdo()` | Ép một read đi writer | Không đồng bộ replica và không thay transaction |

## Ba tầng truy vấn

| Tầng | Output | Có gì tự động | Khi phù hợp |
| --- | --- | --- | --- |
| Eloquent Builder | Model instances | Cast, scopes, relationships, model lifecycle | Domain read/write cần model behavior |
| Query Builder | `stdClass`/rows | Binding, grammar, query composition | Projection, aggregate, bulk SQL |
| Raw SQL | Driver result | Chỉ những gì code tự kiểm soát | Feature driver-specific đã đo/kiểm thử |

Query Builder không “an toàn hơn” chỉ vì không viết SQL trực tiếp; `selectRaw`, `whereRaw` và identifier động vẫn có thể tạo injection hoặc query plan tệ. Eloquent không tự authorize row và Query Builder không tự tạo audit/event.

## Query Builder nâng cao

#### `DB::table()`

```php
$summary = DB::table('orders')
    ->select('status')
    ->selectRaw('COUNT(*) AS total')
    ->where('tenant_id', $tenantId)
    ->groupBy('status')
    ->orderBy('status')
    ->get();

// Output: collection các row aggregate, không phải Order model và không chạy model event/cast.
```

**Bản chất.** `DB::table()` tạo Query Builder theo connection mặc định. Kết quả là row data thô; không có Eloquent global scope, accessor, cast, relation hay Policy.

**Khi dùng.** Dùng cho aggregate/projection/bulk query khi model behavior không cần thiết. Tenant/visibility scope phải được viết rõ trong query; column list và sort nên là allowlist server-side.

> [!WARNING]
> Khi kiểm tra, kết quả phải là row/projection, không phải `Order` instance; nếu query builder âm thầm lộ field tenant khác hoặc bỏ qua scope domain thì đây là lỗi correctness, không chỉ là lỗi hiệu năng.

#### `selectRaw()`

```php
$rows = DB::table('orders')
    ->select('tenant_id')
    ->selectRaw('SUM(total_minor) AS revenue_minor')
    ->where('status', 'paid')
    ->groupBy('tenant_id')
    ->get();

// Output: expression aggregate được đưa vào SELECT; giá trị động vẫn phải truyền qua binding.
```

**Bản chất.** `selectRaw()` chèn expression vào select list và nhận bindings khi cần. Database không bind identifier như tên cột/table, nên dynamic column phải map từ allowlist.

**Khi dùng.** Dùng cho expression không tiện biểu diễn bằng fluent API. Kiểm tra alias, numeric precision, NULL behavior và execution plan trên driver mục tiêu.

> [!WARNING]
> Không ghép trực tiếp `$request->input('sort')` vào `selectRaw()`; bind values không bảo vệ identifier không được allowlist.

> [!NOTE]
> Khi kiểm tra, thay đổi value binding không được thay đổi SQL structure; thay đổi sort/column chỉ được map tới expression nằm trong allowlist và phải giữ alias/type ổn định.

#### `whereExists()`

```php
$customers = DB::table('customers')
    ->whereExists(function ($query) use ($tenantId) {
        $query->selectRaw('1')
            ->from('orders')
            ->whereColumn('orders.customer_id', 'customers.id')
            ->where('orders.tenant_id', $tenantId)
            ->where('orders.status', 'paid');
    })
    ->get();

// Output: chỉ lấy customer có ít nhất một paid order trong đúng tenant.
```

**Bản chất.** `whereExists()` tạo correlated subquery, thường phù hợp khi chỉ cần kiểm tra tồn tại và không cần hydrate/join nhiều row con.

**Khi dùng.** Dùng khi predicate tồn tại là invariant; index `orders(customer_id, tenant_id, status)` và query plan quyết định hiệu năng. Nếu cần aggregate/count, `join` hoặc `withCount` có thể diễn đạt rõ hơn.

> [!IMPORTANT]
> Khi kiểm tra, customer có order paid ở tenant khác không được match. Kiểm tra `EXPLAIN` phải cho thấy correlation và tenant predicate dùng index phù hợp trên dữ liệu gần production.

#### `whereColumn()`

```php
$overdue = DB::table('invoices')
    ->whereColumn('invoices.due_at', '<', 'invoices.paid_at')
    ->whereNull('invoices.voided_at')
    ->get();

// Output: chỉ lấy invoice có paid_at sau due_at; hai vế được coi là column reference, không phải literal value.
```

**Bản chất.** `whereColumn()` tạo predicate so sánh giữa các cột, hoặc giữa cột và cột với operator được chỉ định. Nó khác `where()`: `where('paid_at', '>', 'due_at')` sẽ bind `due_at` như một chuỗi giá trị thay vì tham chiếu column.

**Khi dùng.** Dùng cho invariant giữa các cột, correlated subquery và điều kiện cần giữ nguyên semantics SQL. Tên bảng/cột/operator phải đến từ mapping tin cậy; không nối trực tiếp input request vào arguments.

> [!WARNING]
> Khi kiểm tra, cần test cả trường hợp `NULL` vì SQL three-valued logic có thể loại row thay vì trả `false`. Nếu column cần dynamic, map key người dùng chọn sang identifier cố định rồi mới gọi API; binding không bảo vệ identifier.

## Raw SQL và bindings

#### `DB::select()`

```php
$rows = DB::select(
    'SELECT status, COUNT(*) AS total FROM orders WHERE tenant_id = ? GROUP BY status',
    [$tenantId],
);

// Output: mảng stdClass từ driver; không có Eloquent hydration hoặc model lifecycle.
```

**Bản chất.** `DB::select()` gửi raw SELECT cùng bindings tới connection hiện tại. Bindings bảo vệ value, không biến SQL string thành portable query giữa các driver.

**Khi dùng.** Dùng khi cần CTE/window/optimizer hint/feature driver-specific đã được đo và test. Giữ SQL ở repository/query object, ghi rõ driver/version và kiểm tra result shape.

> [!WARNING]
> Binding chỉ áp dụng cho value, không bảo vệ tên table/column hay SQL fragment. Query result cũng phải được kiểm tra type/NULL semantics trên driver production.

#### `DB::statement()`

```php
// PostgreSQL-specific example.
DB::transaction(function () use ($invoiceId): void {
    DB::statement('SET LOCAL statement_timeout = 2000');
    Invoice::query()->whereKey($invoiceId)->update(['status' => 'processing']);
});
// Output: PostgreSQL session timeout của transaction hiện tại được đặt là 2 giây; API không trả result set.
```

**Bản chất.** `statement()` thực thi SQL không nhằm lấy row result. Ở ví dụ này, `SET LOCAL` chỉ có hiệu lực trong transaction PostgreSQL hiện tại; behavior của session setting, DDL, lock và transaction phụ thuộc driver.

**Khi dùng.** Dùng cho statement cần side effect SQL có chủ đích, ghi chú rõ transaction/session scope và rollback behavior. Không nhận SQL/identifier từ client; không coi `true` là business success nếu chưa kiểm tra state sau đó.

> [!IMPORTANT]
> Khi kiểm tra, `DB::statement()` thành công chỉ chứng minh driver chấp nhận statement. Với DDL/session setting/lock, phải kiểm tra state hoặc metadata sau đó và xác nhận statement chạy đúng connection.

#### `DB::listen()`

```php
DB::listen(function (QueryExecuted $query): void {
    if ($query->time >= 200) {
        QueryTelemetry::record($query->connectionName, $query->time, $query->toRawSql());
    }
});

// Output: query chậm hơn 200 ms được ghi vào telemetry của process; listener không thay đổi query result.
```

**Bản chất.** `DB::listen()` đăng ký callback nhận `QueryExecuted` cho các query chạy trên connection đã đăng ký listener. Đây là instrumentation trong process, không phải lịch sử truy vấn durable và không tự đo lock wait ngoài thời gian quan sát được từ ứng dụng.

**Khi dùng.** Dùng ở môi trường quan sát có kiểm soát để phát hiện query chậm, sai connection hoặc N+1. Ngưỡng, sampling và redaction phải được cấu hình; không đặt listener nặng trong production request nếu chưa tính CPU, I/O và volume log.

> [!WARNING]
> `toRawSql()` có thể đưa dữ liệu nhạy cảm vào telemetry. Khi kiểm tra, dùng fixture có secret/PII và xác nhận redaction trước khi gửi log; không coi listener là audit trail hoặc bằng chứng query đã commit.

## Connection ownership

#### `DB::connection()`

```php
$reporting = DB::connection('reporting');

$rows = $reporting->table('orders')
    ->whereBetween('created_at', [$from, $to])
    ->get();

// Output: query chạy trên connection reporting; transaction của default connection không bao phủ nó.
```

**Bản chất.** `connection()` resolve connection/config/driver cụ thể. Mỗi connection có transaction, PDO session, isolation, read/write role và failure domain riêng.

**Khi dùng.** Dùng cho reporting hoặc bounded data store đã định nghĩa consistency. Nếu cùng một use case đọc/ghi nhiều connection, mô hình hóa outbox/saga/reconciliation thay vì giả định một `DB::transaction()` bao phủ tất cả.

> [!WARNING]
> Khi kiểm tra, instrument connection name trong query log. Nếu write/lock chạy trên `reporting` ngoài dự kiến, transaction và isolation guarantee của use case đã bị phá vỡ.

#### `Model::on()`

```php
$order = Order::on('archive')
    ->whereKey($orderId)
    ->firstOrFail();

// Output: model được hydrate từ archive connection; các thao tác save tiếp theo cần kiểm soát connection ownership.
```

**Bản chất.** `on()` tạo Eloquent query trên connection đã chọn và vẫn giữ model behavior/cast/scope của Eloquent. Hydrated model có thể mang connection đó cho thao tác persistence tiếp theo.

**Khi dùng.** Dùng khi model thực sự thuộc data store đó. Không trộn model từ archive với relation/query mặc định nếu chưa xác định connection; kiểm tra tenant, read-only policy và write prohibition.

> [!IMPORTANT]
> Test `save()`, relation load và queued serialization sau `Model::on()`. Model hydrate từ archive không được vô tình ghi về default writer hoặc load relation từ store khác.

#### `useWritePdo()`

```php
$order->update(['status' => 'paid']);

$fresh = Order::query()
    ->useWritePdo()
    ->whereKey($order->id)
    ->firstOrFail();

// Output: lần đọc critical đi writer, tránh replica lag ngay sau mutation.
```

**Bản chất.** `useWritePdo()` chọn write PDO cho query đó trong topology read/write. Nó không đợi replica catch up và không tạo transaction.

**Khi dùng.** Dùng cho read-after-write ngắn hạn như redirect detail hoặc idempotency response. Nếu consistency không strict, sticky connection/UX pending state có thể giảm tải writer tốt hơn việc ép mọi query về writer.

> [!NOTE]
> Khi kiểm tra, query có `useWritePdo()` phải được route tới writer; nó không được làm thay đổi transaction isolation hoặc được ghi nhận như bằng chứng replica đã catch up.

## Ví dụ trọng tâm

```php
$allowedSorts = [
    'recent' => ['created_at', 'desc'],
    'amount' => ['total_minor', 'desc'],
];

[$column, $direction] = $allowedSorts[$request->string('sort')->toString()] ?? $allowedSorts['recent'];

$rows = DB::connection('reporting')
    ->table('orders')
    ->select('status')
    ->selectRaw('COUNT(*) AS total, SUM(total_minor) AS amount_minor')
    ->where('tenant_id', $tenantId)
    ->whereBetween('created_at', [$from, $to])
    ->groupBy('status')
    ->orderBy($column, $direction)
    ->get();

// Output: values dùng bindings; identifier sort đi qua allowlist; connection ownership được nêu rõ.
```

## So sánh API gần nghĩa

| API/chiến lược | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| Eloquent Builder | Cần model/cast/scope/relation | Có lifecycle nhưng không tự authorize |
| `DB::table()` | Row/projection/aggregate | Không có model event/cast |
| `whereColumn()` | So sánh column-to-column | Không phải binding cho identifier động |
| `DB::select()` | SQL driver-specific | Tự chịu trách nhiệm portability/result shape |
| `selectRaw()` | Expression trong fluent query | Identifier phải allowlist, values phải bind |
| `DB::connection()` | Chọn data store/role | Transaction không tự lan sang connection khác |
| `Model::on()` | Eloquent trên connection cụ thể | Persistence tiếp theo cần giữ ownership |
| `useWritePdo()` | Read-after-write critical | Không sửa replica lag toàn hệ thống |
| `DB::listen()` | Query telemetry trong process | Không phải audit log và có rủi ro lộ PII |

## Lưu ý khi sử dụng

> [!WARNING]
> Raw SQL không tự nhanh hơn Eloquent. Đo SQL, bindings, EXPLAIN, rows examined, lock time, memory và connection pool trước khi tối ưu.

> [!NOTE]
> SQLite local không chứng minh behavior của MySQL/PostgreSQL về type coercion, locking, isolation, JSON, CTE, index hoặc replica.

- Không nối identifier từ request; dùng allowlist cho sort/column/table/direction.
- Giữ transaction và model persistence trên đúng connection; cross-database write cần outbox/saga.
- Kiểm tra selected columns và foreign key khi eager load; tránh N+1 từ projection.
- Query plan phải được xem trên dữ liệu gần production, không chỉ fixture nhỏ.
- Log query/telemetry có redaction; không log secret hoặc raw user input chưa sanitize.

## Tham khảo

- [Tài liệu Laravel 13 — Query Builder](https://laravel.com/docs/13.x/queries)
- [Tài liệu Laravel 13 — Database](https://laravel.com/docs/13.x/database)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
