# MongoDB Laravel Integration: Eloquent, document modeling và giới hạn driver

> `mongodb/laravel-mongodb` là package được MongoDB duy trì để tích hợp Laravel/Eloquent; đây không phải driver SQL core. Xác nhận version package tương thích Laravel/PHP trong `composer.lock`, bật PHP extension `mongodb` ở cả CLI và web SAPI, rồi đối chiếu feature compatibility của chính version đó.

## Kết nối và model tối thiểu

```php
// config/database.php
'connections' => [
    'mongodb' => [
        'driver' => 'mongodb',
        'dsn' => env('MONGODB_URI'),
        'database' => env('MONGODB_DATABASE', 'app'),
    ],
],
```

```php
namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Event extends Model
{
    protected $connection = 'mongodb';

    protected $fillable = ['tenant_id', 'kind', 'occurred_at', 'payload'];
}
```

Model Mongo kế thừa `MongoDB\Laravel\Eloquent\Model`; package ánh xạ collection theo convention và ánh xạ `$model->id` sang `_id`. Đừng assume ID BSON luôn là string ở mọi điểm API boundary: ObjectId trong raw driver/embedded data có kiểu riêng; serialize có kiểm soát và chuẩn hóa khi đưa vào URL/JSON.

## Chọn embedded document hay relationship tham chiếu

| Mô hình | Nên dùng khi | Cái giá cần chấp nhận |
| --- | --- | --- |
| Embedded `embedsOne/embedsMany` | Dữ liệu con thường đọc cùng aggregate cha, kích thước bounded, cần atomic update trong một document | Document phình, cập nhật một phần phức tạp, giới hạn BSON document và không query/authorize relation như SQL relation thông thường |
| Reference `hasOne/hasMany/belongsTo` | Dữ liệu con độc lập, tăng trưởng lớn, có lifecycle/access pattern riêng | Nhiều round-trip; join-like `$lookup`/relation behavior và query plan khác SQL |
| `belongsToMany` package | Liên kết nhiều-nhiều cần thiết lập quan hệ Eloquent | Package lưu reference IDs theo convention của package, không tạo pivot table quan hệ như SQL; không truyền pivot table name theo thói quen relational |

Embedded relation có thể trả raw embedded objects theo mặc định; casts, model methods và serialization của embedded model không nhất thiết chạy như model đã hydrate. Nếu cần model instance, kiểm tra `$with`/hydration behavior theo package version và cân nhắc chi phí eager load toàn bộ relation.

```php
use MongoDB\Laravel\Relations\EmbedsMany;

class Order extends Model
{
    public function lines(): EmbedsMany
    {
        return $this->embedsMany(OrderLine::class);
    }
}
```

Modeling nên bắt đầu từ query/read/write access pattern và growth bound, không chuyển schema SQL sang document 1:1. Nếu cần referential integrity mạnh hoặc cập nhật nhiều aggregate atomic, cân nhắc giữ invariant ở cùng document, transaction có chủ đích, hoặc chọn SQL cho phần dữ liệu phù hợp hơn.

## Query Builder, aggregation và index

Eloquent/Builder giữ cú pháp quen thuộc nhưng không làm MongoDB thành relational engine. Chú ý semantics `null`/missing field, array operators, ObjectId, collation, sort, projection, index và aggregation pipeline. Dùng `explain`/MongoDB profiler trên query thực; một fluent chain hợp lệ không đồng nghĩa có index phù hợp.

```php
$events = Event::query()
    ->where('tenant_id', $tenantId)
    ->where('kind', 'invoice.paid')
    ->where('occurred_at', '>=', $from)
    ->orderByDesc('occurred_at')
    ->limit(100)
    ->get(['kind', 'occurred_at', 'payload']);
```

Tạo index theo pattern filter + sort + projection và cardinality thực tế; unique index phải đặt tại MongoDB để bảo vệ race. Dùng `MongoDB\Laravel\Schema\Blueprint` khi migration cần index/collection APIs riêng. Không giả định mọi method của SQL `Schema`, foreign key, schema introspection hoặc database command đều được package hỗ trợ đầy đủ.

Aggregation builder có thể biểu diễn stages của MongoDB pipeline cho analytics; giữ filter tenant ở pipeline đầu vào, giới hạn time range và output cardinality, rồi xác minh execution stats. Truy vấn báo cáo lớn không nên chạy đồng bộ trong request nếu gây resource contention.

MongoDB Atlas vector search có API `vectorSearch` trong integration; cần Atlas/vector index và schema phù hợp, dimensions/model nhất quán. Kết quả similarity vẫn phải được filter/authorize theo tenant và trạng thái dữ liệu. Đừng nhầm MongoDB vector search với Eloquent `AsVector` hay `pgvector`; mỗi engine có index/query syntax và feature support riêng.

## Transaction và retry boundaries

MongoDB bảo đảm atomic write cho một document; multi-document transaction cần deployment dạng replica set hoặc sharded cluster. Standalone MongoDB không hỗ trợ transactions; integration không hỗ trợ nested transactions hoặc parallel operations trong cùng transaction.

```php
DB::connection('mongodb')->transaction(function () use ($orderId): void {
    Order::query()->whereKey($orderId)->update(['status' => 'paid']);
    // Order và OrderOutbox đều dùng MongoDB connection.
    OrderOutbox::create([
        'aggregate_id' => $orderId,
        'type' => 'order.paid',
    ]);
});
```

Chỉ dùng transaction khi invariant thực sự trải qua nhiều document. Transaction tăng latency và contention; không gọi network/provider, gửi email hay dispatch side effect không idempotent bên trong callback có thể retry. Kiểm tra write concern/read concern và retryable error semantics theo topology/driver; không suy ra behavior y hệt MySQL chỉ vì gọi facade `DB::transaction()`.

## Migrations, tests và Laravel feature compatibility

Laravel migrations có thể quản lý collection/index nhưng package chỉ hỗ trợ một subset Schema Builder. Migrations của Mongo thường cần `MongoDB\Laravel\Schema\Blueprint` cho thao tác package-specific; chỉ rõ `$connection` nếu default DB khác Mongo. Collection validation và index là schema guard quan trọng dù document database linh hoạt.

Package không hỗ trợ `RefreshDatabase` và `DatabaseTransactions` test traits của Laravel theo tài liệu compatibility; dùng `DatabaseMigrations` hoặc test database/container được reset an toàn. Transaction integration test phải chạy replica set thật/giả lập tương thích, không chạy standalone rồi kết luận feature không hoạt động.

Rà riêng support cho cache, atomic locks, queue, Scout, GridFS, auth user provider, factories, pruning và relation methods trước khi bật. Compatibility table của package nói rõ feature nào ✓, partial hay unsupported; không suy rộng rằng mọi Laravel package dựa trên Eloquent đều tương thích chỉ vì model query cơ bản chạy.

## Quyết định SQL hay Mongo cho từng bounded context

- Ưu tiên SQL khi cần joins đa dạng, foreign keys, constraints quan hệ, transaction relational rộng và reporting ad hoc.
- Ưu tiên Mongo khi document có cấu trúc phù hợp access pattern, dữ liệu embedded bounded và cần aggregation/document-native features.
- Có thể dùng hybrid database, nhưng cross-database relationship được hỗ trợ hạn chế; transaction không tự bao trùm hai database engine.
- Xác định system of record, consistency, backup/restore, tenant isolation, index lifecycle và migration strategy trước khi chia dữ liệu.

## Nguồn chính thức

- [Laravel 13 MongoDB overview](https://laravel.com/docs/13.x/mongodb)
- [MongoDB Laravel Integration](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/)
- [Feature compatibility](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/feature-compatibility/)
- [Eloquent relationships và embedded documents](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/eloquent-models/relationships/)
- [Transactions: requirements và limitations](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/interact-data/transactions/)
- [Schema Builder và indexes](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/model-data/schema-builder/)
- [Aggregation Builder](https://www.mongodb.com/docs/drivers/php/laravel-mongodb/current/interact-data/aggregation-builder/)
