# Lab: đo N+1, query shape và index cho Eloquent

> Laravel 13.44.1 · PHP 8.3+ · SQLite dùng được cho quan sát số query; dùng MySQL/PostgreSQL thật cho `EXPLAIN`, index và độ trễ. Chưa chạy trong checkout này.

## Mục tiêu

Tối ưu dựa trên bằng chứng: đo số query và thời gian; phân biệt N+1 với một query chậm; lấy đúng cột/quan hệ; dùng `withCount` thay vì hydrate collection; đọc execution plan trước khi thêm index.

## 1. Tạo dữ liệu có thể quan sát

```shell
composer create-project laravel/laravel:^13.0 query-lab
cd query-lab
php artisan make:model Post -mfs
php artisan make:model Comment -mfs
```

Migration `posts` và `comments` tối thiểu:

```php
Schema::create('posts', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->constrained();
    $table->string('title');
    $table->timestamp('published_at')->nullable();
    $table->timestamps();
});

Schema::create('comments', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('post_id')->constrained()->cascadeOnDelete();
    $table->text('body');
    $table->boolean('approved')->default(false);
    $table->timestamps();
});
```

Bắt đầu với index FK mà driver tạo/cần; chưa thêm composite index cho đến khi đọc plan. Trong model:

```php
// Post.php; import BelongsTo, HasMany và User/Comment model.
public function author(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }
public function comments(): HasMany { return $this->hasMany(Comment::class); }

// Comment.php; import BelongsTo và Post model.
public function post(): BelongsTo { return $this->belongsTo(Post::class); }
```

Thêm factories với dữ liệu giả tối thiểu, chẳng hạn `title => fake()->sentence()`, `published_at => fake()->boolean(75) ? now()->subDays(fake()->numberBetween(1, 90)) : null`, `body => fake()->sentence()`, `approved => fake()->boolean()`. Seed 40 authors × 5 posts × 5 comments để có 200 posts/1,000 comments; ví dụ trong seeder:

```php
User::factory()->count(40)->create()->each(function (User $user): void {
    Post::factory()->count(5)
        ->for($user, 'author')
        ->has(Comment::factory()->count(5))
        ->create();
});
```

Gọi `fake()->seed(20261129)` trước khi tạo fixture để kết quả lặp lại. Đo trên cùng dataset, không tạo Faker ngẫu nhiên theo request. Trong model snippets phía dưới, import `BelongsTo`, `HasMany`, `Builder`, cùng model `User`, `Post`, `Comment`.

## 2. Baseline: tái hiện N+1

Tạo endpoint `GET /lab/posts`:

```php
$posts = Post::query()
    ->whereNotNull('published_at')
    ->latest('published_at')
    ->paginate(20);

return $posts->through(fn (Post $post) => [
    'id' => $post->id,
    'title' => $post->title,
    'author' => $post->author->name,
    'comments' => $post->comments->count(),
]);
```

Với page có 20 post, thường có 1 query count + 1 query posts + tối đa 20 query author + 20 query comments (tối đa khoảng 42). Ở page 100, số query có thể lên khoảng 202. Identity map không tự gom các dynamic property này thành eager load. Nếu nhiều post dùng chung author, Eloquent vẫn có thể query author lặp theo từng post.

Gắn listener chỉ trong local lab; không ghi bindings/PII:

```php
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

DB::listen(function (QueryExecuted $query): void {
    Log::debug('lab.sql', [
        'milliseconds' => $query->time,
        'sql_fingerprint' => preg_replace('/\s+/', ' ', $query->sql),
    ]);
});
```

Đếm query theo request ID bằng middleware/log context hoặc debug toolbar. Listener trên log SQL string đã normalize, nhưng table/column/where value vẫn có thể tiết lộ schema; bật local-only và tắt sau lab. Đừng log raw binding production.

## 3. Refactor query shape

```php
$posts = Post::query()
    ->select(['id', 'user_id', 'title', 'published_at'])
    ->whereNotNull('published_at')
    ->with('author:id,name')
    ->withCount('comments')
    ->orderByDesc('published_at')
    ->orderByDesc('id')
    ->paginate(20);

return $posts->through(fn (Post $post) => [
    'id' => $post->id,
    'title' => $post->title,
    'author' => $post->author?->name,
    'comments_count' => $post->comments_count,
]);
```

Giữ `user_id` để Eloquent ghép author, và `id` cho relation/aggregate. `withCount()` đặt sau `select()` để aggregate vẫn có trong select list. `orderBy(id)` tạo tie-breaker ổn định khi nhiều row cùng `published_at`. Với page 20, thường còn 3 query: paginator count, posts (kèm subquery count), eager-loaded author. Cursor pagination phù hợp khi cần duyệt lớn/ổn định và thứ tự có unique tie-breaker; `paginate()` vẫn tính total count.

Nếu chỉ cần posts có comment approved và chỉ đếm comment đó, tái dùng cùng predicate:

```php
use Illuminate\Database\Eloquent\Builder;

$approved = fn (Builder $query) => $query->where('approved', true);

$posts = Post::query()
    ->whereHas('comments', $approved)
    ->withCount(['comments as approved_comments_count' => $approved])
    ->with('author:id,name')
    ->paginate(20);
```

`whereHas` lọc parent; `withCount` tạo aggregate scalar; `with` hydrate relation. Không eager-load tất cả comments nếu response chỉ cần con số.

## 4. Ngăn regression và tìm query chậm

Trong local/test boot, bật strictness theo nhu cầu:

```php
use Illuminate\Database\Eloquent\Model;

Model::preventLazyLoading(! app()->isProduction());
```

Serializer/view chạm relation chưa eager load sẽ ném `LazyLoadingViolationException`. Nó không phát hiện query chậm, Query Builder thuần, raw SQL hay dữ liệu quá lớn. Có thể dùng `Model::shouldBeStrict()` trong dev để phát hiện thêm silent discard/missing attribute; xem tác động với fixtures hiện tại.

Trên database thật, lấy SQL/bindings từ dev log, thay binding bằng sample an toàn rồi chạy `EXPLAIN`. PostgreSQL có `EXPLAIN (ANALYZE, BUFFERS)` trên query SELECT đã kiểm tra; `ANALYZE` thực thi query. MySQL có `EXPLAIN ANALYZE` tùy version. So sánh estimated/actual rows, scan type, sort/temp, loops và rows examined; không thêm index chỉ dựa trên số query.

Index là giả thuyết theo predicate/order, ví dụ:

```php
$table->index(['published_at', 'id']);
$table->index(['post_id', 'approved']);
```

Index đầu có thể không tối ưu filter `published_at IS NOT NULL` cho mọi engine/distribution; index thứ hai cần đối chiếu query shape và selectivity. Đo write amplification, storage và lock/migration cost. Sau mỗi thay đổi, so sánh cùng seed, page size, warm/cold cache và concurrency.

## 5. Checklist thí nghiệm

1. Gọi endpoint baseline với 1, 20 và 100 item; lưu query count, p50/p95 local, rows trả về.
2. Thay bằng eager loading + `withCount`; xác nhận query count gần như không tăng tuyến tính theo page size.
3. Bật lazy-loading prevention; bỏ `with('author')` có chủ đích để quan sát exception.
4. So `paginate()` với `simplePaginate()` khi UI không cần total; đo count query và API contract.
5. Chạy EXPLAIN trước/sau index trên MySQL/PostgreSQL mục tiêu; giữ plan/output và migration rollback plan.
6. Tăng dataset và concurrency; kiểm tra memory/payload, query duration, DB CPU và regression ở write path.

### Bẫy cần tránh

- Query count thấp không đồng nghĩa nhanh: một query scan hàng triệu row vẫn tệ.
- Eager loading có thể tạo `IN (...)` quá lớn; dùng chunk/cursor/chunkById cho batch phù hợp, nhớ cursor giữ connection và không hydrate mọi relation.
- `with()` có thể tăng memory khi relation collection lớn; dùng aggregate/select columns hoặc endpoint riêng.
- N+1 có thể xuất hiện trong Resource, accessor, policy, Blade view hoặc nested serialization chứ không chỉ controller.
- Không dùng SQLite query plan làm kết luận cho MySQL/PostgreSQL production.

### Tài liệu liên quan

- [Database/Eloquent topic](../../topics/05-database-eloquent/README.md) · [Testing strategy](../../topics/09-testing-strategy/README.md).
- [Eloquent relationships](../../api-catalog/01-eloquent-database/eloquent-relationships-and-state.md) · [Collections/streaming](../../api-catalog/01-eloquent-database/collections-and-streaming.md) · [Pagination](../../api-catalog/01-eloquent-database/pagination-and-query-navigation.md).
- [Laravel Eloquent eager loading](https://laravel.com/docs/13.x/eloquent-relationships#eager-loading) · [Relationship aggregates](https://laravel.com/docs/13.x/eloquent-relationships#aggregating-related-models).

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by eloquent query performance. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với eloquent query performance, cố ý tạo N+1, raw expression or wrong connection. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của eloquent query performance là SQL, bindings, query count and memory. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
