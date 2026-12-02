# Retention, pruning và maintenance

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Retention là policy về dữ liệu, pháp lý và khôi phục trước khi là một câu lệnh delete. Xác định legal hold, owner, backup, audit và external cleanup trước khi bật pruning production.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Mô hình data lifecycle](#mo-hinh-data-lifecycle)
- [Prunable models](#prunable-models)
- [Batch và hard delete](#batch-va-hard-delete)
- [Safe maintenance](#safe-maintenance)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/command | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `prunable()` | Khai báo candidate query đủ điều kiện prune | Phải áp retention, tenant, legal hold và dependency |
| `model:prune` | Orchestrate model pruning theo lịch/CLI | Cần lock, dry-run, output và failure handling |
| `model:prune --pretend` | Đếm candidate trước khi xóa | Count không đảm bảo snapshot không đổi khi chạy thật |
| `Prunable` | Xóa từng model theo lifecycle | Hydrate/event/side effect có cost và failure boundary |
| `MassPrunable` | Bulk delete candidate | Bỏ qua model hydration/events theo semantics package |
| `chunkById()` | Duyệt batch theo key ổn định | Key phải unique/monotonic phù hợp và checkpoint rõ |
| `eachById()` | Xử lý từng model trong keyset batch | Per-record side effect cần idempotency và rate limit |
| `forceDelete()` | Xóa vật lý SoftDeletes record | Không có trash recovery sau commit |
| `withoutEvents()` | Tắt model events trong maintenance | Có thể bỏ audit/index/cache side effect |
| Scheduler overlap control | Giới hạn run prune chồng lấn | Không thay checkpoint/claim khi process crash |

## Mô hình data lifecycle

```text
retention policy -> candidate query -> dry-run/count/sample -> claim batch
                 -> archive/delete -> external cleanup -> verify/audit/reconcile
# Output: destructive action chỉ là một bước trong lifecycle; mỗi bước có state/owner/failure path riêng.
```

Pruning chỉ an toàn khi biết record nào được phép xóa và những projection nào phụ thuộc nó: object storage, search index, cache, analytics, audit export và backup retention. `created_at < cutoff` chỉ là một predicate thời gian; không đủ nếu tenant có retention khác nhau, record đang legal hold hoặc business state chưa terminal.

> [!WARNING]
> Database row bị xóa không tự xóa file, search document, cache, webhook evidence hoặc bản backup đã tồn tại.

Policy nên trả lời: retention tính từ event nào, timezone nào, dữ liệu nào được archive, legal hold override ra sao, ai được approve, recovery window bao lâu và metric nào chứng minh cleanup hoàn tất.

## Prunable models

#### `prunable()`

```php
final class AuditLog extends Model implements Prunable
{
    public function prunable(): Builder
    {
        return static::query()
            ->where('created_at', '<', now()->subYear())
            ->whereNull('legal_hold_at')
            ->where('retention_class', 'standard');
    }
}

// Output: query chỉ chọn audit log quá hạn, không bị legal hold và thuộc retention class phù hợp.
```

**Bản chất.** `prunable()` định nghĩa candidate query cho model pruning. Nó là policy-to-query seam, không phải nơi để thực hiện side effect hoặc load toàn bộ bảng.

**Khi dùng.** Giữ predicate deterministic, có index phù hợp và bao gồm tenant/legal hold/business terminal state. Test candidate query bằng boundary dates, timezone, null hold, soft delete và tenant-specific policy.

**Không nên dùng.** Không đặt `$model->delete()`, gọi provider hoặc xóa object storage trong `prunable()`. Query này có thể được chạy ở dry-run và trong process pruning khác nhau.

> [!WARNING]
> Khi kiểm tra, record đúng cutoff nhưng có legal hold/retention class khác phải không xuất hiện trong candidate; pretend và execution phải dùng cùng predicate policy.

#### `model:prune`

```bash
php artisan model:prune --model='App\\Models\\AuditLog'
# Output: command chạy lifecycle prune cho model đã chỉ định; output/count cần được lưu cùng run ID.
```

**Bản chất.** `model:prune` là orchestration command gọi candidate query và thực hiện prune theo semantics `Prunable`/`MassPrunable` của model. Nó không tự biết legal approval, external cleanup hay backup policy của domain.

**Khi dùng.** Chạy qua scheduler với lock/overlap control, giới hạn scope và log số lượng/range. Tách command theo retention class hoặc tenant khi policy không đồng nhất; không chạy một job vô hạn trong request.

> [!IMPORTANT]
> Mỗi run phải có run ID, candidate/deleted/failed count và exit status; command crash giữa batch phải resume/reconcile được mà không lặp external side effect.

#### `model:prune --pretend`

```bash
php artisan model:prune --model='App\\Models\\AuditLog' --pretend
# Output: ước lượng số model đủ điều kiện; không được coi là snapshot lock cho lần chạy thật.
```

**Bản chất.** `--pretend` hỗ trợ review candidate volume trước mutation. Trong lúc giữa pretend và thực thi, dữ liệu có thể insert/update/legal hold thay đổi.

**Khi dùng.** Dùng trong deploy/runbook approval, so sánh count theo tenant/class và phát hiện predicate quá rộng. Nếu cần guarantee chính xác, claim candidate trong transaction/batch có trạng thái thay vì dựa vào count pretend.

> [!NOTE]
> Pretend phải tạo evidence để review nhưng không mutate row hay external artifact. Count thay đổi trước run thật là race dự kiến, không phải snapshot lock.

## Batch và hard delete

#### `Prunable`

```php
final class SessionRecord extends Model implements Prunable
{
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now())
            ->whereNull('legal_hold_at');
    }
}

// Output: từng model được xử lý theo lifecycle prune; observers có thể quan sát delete và làm tăng chi phí.
```

**Bản chất.** `Prunable` phù hợp khi per-model lifecycle, observer, audit hoặc cleanup hook là một phần của contract. Hydrate từng model làm tăng query/memory/latency so với bulk delete.

**Khi dùng.** Dùng khi cần event/side effect có kiểm soát và handler idempotent. Nếu observer gọi external service, tách outbox/cleanup job thay vì giữ prune transaction mở.

> [!WARNING]
> Inject lỗi ở record thứ `n`: record trước đó có thể đã hoàn tất, nên phải ghi partial progress và retry an toàn thay vì giả định toàn batch rollback.

#### `MassPrunable`

```php
final class EventLog extends Model implements MassPrunable
{
    public function prunable(): Builder
    {
        return static::where('archived', true)
            ->where('created_at', '<', now()->subMonths(6));
    }
}

// Output: candidate được xóa theo bulk semantics; per-model hydration/events không còn là guarantee.
```

**Bản chất.** `MassPrunable` tối ưu volume bằng mass delete. Vì model không được hydrate như từng record, observer/model event và cleanup side effect không nên được giả định sẽ chạy như `Prunable`.

**Khi dùng.** Dùng cho bảng append-only đã có external cleanup riêng hoặc dữ liệu có thể rebuild. Kiểm tra foreign key cascade, trigger, index bloat, lock duration và khả năng rollback/restore trước khi bật.

> [!IMPORTANT]
> Chọn `MassPrunable` đồng nghĩa chấp nhận thay đổi lifecycle event. Đừng dùng nếu audit/index/cache cleanup phụ thuộc observer chưa được thay thế.

> [!WARNING]
> Nếu search index/cache cần cleanup theo từng ID, bulk delete phải có replacement projection/outbox; không chỉ kiểm tra số row còn lại trong DB.

#### `chunkById()`

```php
AuditLog::query()
    ->where('created_at', '<', $cutoff)
    ->whereNull('legal_hold_at')
    ->orderBy('id')
    ->chunkById(500, function (Collection $rows): void {
        // archive/delete batch này; ghi last id sau khi commit thành công.
    });

// Output: đọc theo keyset ID, tránh offset skip/duplicate khi tập dữ liệu thay đổi.
```

**Bản chất.** `chunkById()` chia query theo khóa và tự thêm điều kiện keyset. Nó ổn định hơn offset pagination khi xóa/update trong lúc scan, nhưng cần key đúng và query predicate không tạo vòng lặp vô hạn.

**Khi dùng.** Chọn khóa unique/indexed, batch size theo lock/memory/replica load và lưu checkpoint/range. Nếu query có custom order/alias, truyền column/alias đúng để không làm lệch điều kiện chunk.

> [!NOTE]
> Khi kiểm tra, chạy đồng thời insert/delete quanh checkpoint; mỗi ID phải được xử lý theo semantics đã công bố và không tạo vòng lặp vô hạn khi callback thay đổi predicate.

#### `eachById()`

```php
AuditLog::query()
    ->where('created_at', '<', $cutoff)
    ->whereNull('legal_hold_at')
    ->eachById(function (AuditLog $log): void {
        $log->archiveToObjectStorage();
        $log->delete();
    }, count: 100);

// Output: xử lý từng model theo keyset; side effect từng record cần retry/idempotency riêng.
```

**Bản chất.** `eachById()` là biến thể per-record của keyset chunking. Nó thuận tiện cho cleanup từng item nhưng mỗi callback có thể fail giữa batch, tạo partial progress.

**Khi dùng.** Ghi trạng thái/attempt ID, retry item-safe, rate-limit storage/provider và resume từ ID cuối cùng. Không coi callback return thành transaction cho cả dataset.

> [!WARNING]
> Khi callback fail sau một item, item trước không được chạy lại ngoài idempotency contract; item lỗi và các item sau phải có trạng thái retry/checkpoint rõ.

#### `forceDelete()`

```php
$record->forceDelete();
// Output: SoftDeletes record bị xóa vật lý khỏi bảng; không còn khôi phục bằng restore().
```

**Bản chất.** `forceDelete()` vượt qua soft-delete boundary và xóa row thật. Đây là destructive operation, thường không thể undo nếu không có backup/archive.

**Khi dùng.** Chỉ dùng sau legal hold check, approval/retention proof, external artifact cleanup và backup/recovery verification. Với privacy erasure, cần xác định cả search/cache/object storage/replica/backup retention.

> [!IMPORTANT]
> Sau commit, `restore()` không thể phục hồi row; runbook phải chứng minh archive/backup restore hoặc privacy-erasure evidence trước khi cho phép hard delete.

## Safe maintenance

#### `withoutEvents()`

```php
AuditLog::withoutEvents(function (): void {
    AuditLog::query()
        ->where('created_at', '<', $cutoff)
        ->delete();
});

// Output: model events bị tắt trong callback; audit/index/cache hooks cũng có thể bị bỏ qua.
```

**Bản chất.** `withoutEvents()` tắt model event dispatch trong scope callback. Nó không khóa bảng, không tạo audit và không làm external cleanup tự động.

**Khi dùng.** Chỉ dùng khi replacement path đã ghi nhận side effect cần thiết hoặc dữ liệu không có observer dependency. Không dùng như performance shortcut trước khi inventory listeners, search sync, cache invalidation và audit trail.

> [!WARNING]
> Bật `withoutEvents()` phải có replacement audit/cleanup assertion; nếu DB giảm row nhưng search/cache/audit còn orphan thì maintenance chưa đạt.

#### `Scheduler overlap control`

```php
Schedule::command('model:prune --model="App\\Models\\AuditLog"')
    ->dailyAt('02:00')
    ->onOneServer()
    ->withoutOverlapping(30);

// Output: scheduler cố giới hạn nhiều node/chạy chồng; lock store/TTL vẫn là một phần của deployment contract.
```

`onOneServer()` và `withoutOverlapping()` giảm nguy cơ hai run cùng prune, nhưng không thay unique claim/checkpoint nếu command crash hoặc lock hết hạn. Theo dõi run ID, duration, candidate count, deleted count, external cleanup failure và oldest unprocessed record.

**Bản chất.** Đây là lớp scheduler coordination, không phải transaction claim cho từng record.

**Khi dùng.** Kết hợp distributed lock với checkpoint/claim và lock TTL phù hợp. Kiểm tra nhiều node, process crash, clock skew và scheduler delay.

> [!NOTE]
> Khi kiểm tra, hai node không được cùng claim một batch; lock hết hạn phải không làm batch mới xóa lại record đang xử lý hoặc bỏ qua record chưa hoàn tất.

## Ví dụ trọng tâm

```php
$cutoff = now()->subYear();

$candidates = AuditLog::query()
    ->where('created_at', '<', $cutoff)
    ->whereNull('legal_hold_at')
    ->where('retention_class', 'standard')
    ->whereNotNull('archived_at');

$candidates->clone()->select('id')->limit(20)->pluck('id');
// Output: dry-run lấy sample nhỏ để review trước khi mutation.

$candidates->chunkById(500, function (Collection $rows): void {
    foreach ($rows as $log) {
        // cleanup external projection trước khi hard delete; mỗi bước phải idempotent.
        $log->forceDelete();
    }
});
// Output: candidate có legal hold/retention/archive guard, xử lý theo keyset và có thể resume.
```

Trong production nên chuyển từ “delete ngay trong callback” sang state machine `eligible -> claimed -> archived -> deleted -> verified`, hoặc outbox cleanup nếu external artifact quan trọng. Khi một bước fail, record phải còn đủ metadata để retry/reconcile thay vì biến mất khỏi DB trước.

## So sánh API gần nghĩa

| API/strategy | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| `Prunable` | Cần per-model lifecycle/event | Chậm hơn, nhiều side effect hơn |
| `MassPrunable` | Bulk delete dữ liệu rebuild được | Không dựa vào per-model event/hydration |
| `chunkById()` | Batch query thay đổi trong lúc chạy | Cần key/index/checkpoint ổn định |
| `eachById()` | Side effect từng model | Partial progress và retry item-level |
| `forceDelete()` | Hard-delete sau policy proof | Không có trash recovery |
| `withoutEvents()` | Có replacement side-effect path | Có thể bỏ audit/index/cache |
| Archive | Cần giữ dữ liệu ngoài hot DB | Cần restore/retention/encryption policy |
| Prune | Xóa theo policy | Không tự cleanup external systems |

## Lưu ý khi sử dụng

> [!WARNING]
> `--pretend`, count và sample chỉ là evidence trước mutation; dữ liệu có thể thay đổi giữa lúc review và lúc prune thật.

> [!NOTE]
> Backup không đồng nghĩa recovery đã được kiểm chứng. Test restore, object/search cleanup, legal hold và partial batch failure theo runbook.

- Tính cutoff theo timezone/clock policy thống nhất và test boundary inclusive/exclusive.
- Có unique/index cho predicate retention; tránh full table scan lúc peak.
- Ghi audit run ID, candidate/deleted/failed count, ID range và checkpoint, không ghi payload nhạy cảm.
- Thiết kế idempotency cho archive/delete/retry và reconciliation cho external artifact.
- Đặt approval/kill switch cho destructive run; rollback code không thể phục hồi row đã hard-delete.

## Tham khảo

- [Tài liệu Laravel 13 — Pruning Models](https://laravel.com/docs/13.x/eloquent#pruning-models)
- [Tài liệu Laravel 13 — Task Scheduling](https://laravel.com/docs/13.x/scheduling)
- [Tài liệu Laravel 13 — Soft Deletes](https://laravel.com/docs/13.x/eloquent#soft-deleting)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
