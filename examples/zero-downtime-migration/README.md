# Lab: expand–backfill–contract migration không dừng traffic

> Laravel 13.44.1 · PHP 8.3+ · MySQL 8/InnoDB hoặc PostgreSQL. Thực hành trên database riêng có dữ liệu giả; không chạy lệnh DDL trực tiếp trên production. Mục tiêu là rollout tương thích giữa nhiều release app/worker, không hứa mọi DDL đều online.

## Kịch bản

Đổi field `users.name` thành `users.display_name` trong khi web request và queue worker của release cũ vẫn còn chạy. Mỗi bước phải để code cũ/mới và schema hiện tại cùng tồn tại đủ lâu.

```mermaid
flowchart LR
    A[Schema cũ: name] --> B[Expand: thêm display_name nullable]
    B --> C[Release A: đọc fallback, ghi cả hai]
    C --> D[Drain app/worker cũ]
    D --> E[Backfill theo batch + verify]
    E --> F[Release B: đọc mới, vẫn dual-write]
    F --> G[Drain Release A]
    G --> H[Relax NOT NULL cột cũ nếu cần]
    H --> I[Release C: chỉ ghi display_name]
    I --> J[Drain Release B]
    J --> K[Contract: bỏ name ở release sau]
```

## 1. Tạo fixture và đo baseline

Trong Laravel app mới, chạy migration mặc định và tạo users giả, bao gồm Unicode/emoji, chuỗi rỗng nếu domain cho phép, tên dài gần giới hạn và một số row thiếu dữ liệu nếu schema legacy cho phép. Ghi lại row count, index/constraint hiện có, query dùng `name`, report/export và job payload.

Trên engine mục tiêu, lưu DDL/lock behavior và thời gian thêm column trên dataset gần production. DDL “nullable/no default” thường ít tốn hơn rewrite nhưng vẫn có thể cần metadata lock; engine/version/replica/storage size quyết định. Chọn maintenance window hoặc online schema tool nếu thay đổi có khả năng giữ lock dài.

## 2. Expand: schema cho phép cả hai release

Tạo migration chỉ thêm cột mới nullable; không drop/rename cột cũ trong cùng deploy:

```php
Schema::table('users', function (Blueprint $table): void {
    $table->string('display_name')->nullable();
});
```

Kiểu, length, collation, charset và default của cột mới phải phù hợp với schema cũ/domain; `string()` mặc định không chắc tương đương cột legacy. Chạy migration một lần từ release runner duy nhất. Không đặt migration/backfill dài trong transaction nghiệp vụ. Nếu cần index cho cột mới, tạo ở bước riêng và kiểm tra option online của đúng DB/version; `->online()` không có cùng hỗ trợ trên mọi driver.

## 3. Release A: dual-read fallback và dual-write

Deploy code đọc cột mới nếu có giá trị, nếu chưa thì fallback cột cũ; mọi write mới cập nhật cả hai:

```php
// Presentation/use case: response vẫn giữ contract API hiện tại.
$displayName = $user->display_name ?? $user->name;

// Application write: validate một lần, gán cùng giá trị cho cả hai cột.
$user->forceFill([
    'name' => $validated['display_name'],
    'display_name' => $validated['display_name'],
])->save();
```

Trong code thật, dùng Form Request allowlist, policy và domain action; không dùng `forceFill` trên input thô. Backfill chỉ bắt đầu sau khi **mọi** instance/worker release cũ chỉ-ghi-`name` đã drain. Nếu backfill chạy khi release cũ còn hoạt động, old writer có thể đổi `name` sau lúc row đã được copy và làm hai cột lệch nhau.

Với event/job payload, thêm field/version tương thích; worker cũ có thể deserialize job mới và ngược lại. Không đổi shape payload đồng thời với column contract nếu worker được deploy riêng.

## 4. Backfill theo batch, có thể resume

Tạo Artisan command riêng, không đặt full-table backfill trong migration. Chia chunk bằng keyset, update có điều kiện `display_name IS NULL` để rerun không ghi đè dữ liệu mới:

```php
DB::table('users')
    ->select('id')
    ->whereNull('display_name')
    ->orderBy('id')
    ->chunkById(500, function ($rows): void {
        $ids = $rows->pluck('id');

        DB::table('users')
            ->whereIn('id', $ids)
            ->whereNull('display_name')
            ->update(['display_name' => DB::raw('name')]);

        // Ghi progress/count/elapsed time; có thể sleep/throttle giữa batch.
    });
```

Mỗi chunk commit riêng để tránh transaction/lock khổng lồ. Lệnh có thể chạy lại: nó chỉ lấy row còn null. Với bảng rất lớn, lưu checkpoint, rate-limit theo DB load, theo dõi replica lag/deadlock và cho phép pause/resume. Không dùng offset pagination khi update tập đang quét; keyset tránh skip/duplicate do tập kết quả dịch chuyển.

## 5. Verify và chuyển read path

Trước Release B, đo số row còn null, kiểm tra mismatch và rà mọi query/index/consumer:

```sql
SELECT COUNT(*) FROM users WHERE display_name IS NULL;
SELECT COUNT(*) FROM users WHERE display_name <> name;
```

Các query cần xử lý null semantics phù hợp (SQL `NULL`, chuỗi rỗng và Unicode). So sánh counts theo cohort, sample hash/diff và business reports. Chạy lại verify sau thời gian quan sát; không dựa vào “command exit 0” duy nhất.

Deploy Release B chỉ đọc `display_name` nhưng vẫn dual-write trong lúc Release A/worker có thể còn sống. Sau khi mọi Release A đã drain, kiểm tra constraint cột `name`: nếu `NOT NULL` không có default, cần migration riêng để nới constraint trước khi Release C ngừng ghi `name`. Trên Laravel có thể dùng `change()` nhưng phải khai báo lại đúng modifiers hiện hữu và thử DDL trên engine/version thật; nếu cột có constraint/index phụ thuộc, xử lý theo migration plan riêng.

Sau khi schema cho phép bỏ qua cột cũ, deploy Release C chỉ ghi `display_name`. Đợi mọi Release B/worker dual-write drain rồi mới xem xét contract. Trước đó rà tất cả code path còn đọc/ghi `name` (web, worker, scheduled command, export, analytics, rollback artifact).

## 6. Contract và rollback plan

Drop `name` ở release/migration sau, có phê duyệt và kiểm tra lock/replica. Rollback code về Release B/A vẫn cần cột cũ cho dual-read/write; vì vậy rollback trước contract bằng cách rollback app, không cần lập tức drop `display_name`. Sau khi drop `name`, rollback về app cũ không còn tương thích—cần roll-forward migration/restore strategy đã diễn tập.

```php
Schema::table('users', function (Blueprint $table): void {
    $table->dropColumn('name');
});
```

Đây chỉ là minh họa DDL. MySQL/PostgreSQL khác nhau về lock, transaction và online alter; destructive migration có thể không rollback an toàn. Đừng gộp drop vào release đầu tiên chỉ để “dọn schema”.

## 7. Diễn tập trên nhiều app version

1. Deploy expand; chạy Release cũ đọc/ghi `name`, xác nhận app không lỗi khi `display_name` null.
2. Deploy Release A trong khi giữ một old worker; ghi dữ liệu từ cả hai, đo mismatch.
3. Drain old workers; chạy backfill nhiều batch, dừng giữa chừng rồi resume.
4. Chèn/update row đồng thời trong khi backfill; bảo đảm conditional update không ghi đè write mới.
5. Kiểm tra `NULL`/mismatch bằng SQL, routes, resources, reports, search index và jobs.
6. Deploy Release B rồi C theo thứ tự; thử rollback app ở mỗi giai đoạn trước contract.
7. Chỉ trong môi trường riêng mới thử drop column; đo lock, replication lag và restore path.

### Điều phối deploy

- Migration runner: single owner/lock; web replicas không tự chạy destructive migration đồng thời.
- Queue worker: restart/drain theo release; job payload backward/forward compatible trong cửa sổ rollout.
- Backfill: idempotent, rate-limited, observable, resume-able; giữ error budget/kill switch.
- DDL: kiểm tra `EXPLAIN` không thay thế DDL rehearsal; chạy trên clone/schema và engine/version sát production.
- Rollback: code rollback không tự đảo dữ liệu/schema; định nghĩa forward-fix và backup restore cho mỗi điểm irreversible.

### Tài liệu liên quan

- [Database/Eloquent](../../topics/05-database-eloquent/README.md) · [Operations/deploy](../../topics/08-operations-performance/README.md) · [Reliable workflows](../../topics/10-reliable-workflows/README.md).
- [Schema/migrations API](../../api-catalog/01-eloquent-database/schema-migrations-and-database-introspection.md) · [Laravel migration docs](https://laravel.com/docs/13.x/migrations) · [Laravel deployment](https://laravel.com/docs/13.x/deployment).

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by zero downtime migration. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với zero downtime migration, cố ý tạo old code sees new schema or backfill lock. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của zero downtime migration là version matrix, lock timing and rollback. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
