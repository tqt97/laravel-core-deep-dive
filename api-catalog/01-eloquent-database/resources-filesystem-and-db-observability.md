# Resource, Filesystem và chẩn đoán truy vấn

> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · Ví dụ chưa chạy trong ứng dụng của repo. Serializer không thay authorization; storage facade không làm DB/file thành một transaction.

## API Resource và điều kiện đưa field vào response

| API | Đầu vào/yêu cầu | Semantics |
| --- | --- | --- |
| `new UserResource($model)` | Một model | Chuyển thành response representation do `toArray()` định nghĩa |
| `Resource::collection($models)` | Collection/paginator | Ánh xạ resource cho từng item |
| `$model->toResource()` (Laravel 13) | Model có resource theo convention | Framework dò resource class phù hợp; có thể khai báo override cho convention riêng |
| `$collection->toResourceCollection()` (Laravel 13) | Eloquent collection | Dò resource collection theo convention |
| `$this->whenLoaded('posts')` | Quan hệ đã eager load | Chỉ serialize relation nếu được load; không tạo query ngầm |
| `$this->whenCounted('posts')` | `loadCount('posts')` đã chạy | Chỉ thêm `posts_count` khi count attribute có |
| `$this->whenAggregated(...)` | Aggregate relation đã load | Thêm avg/sum/min/max khi có attribute tương ứng |
| `$this->whenHas('secret')` | Attribute đã được chọn/hydrate | Conditional attribute; không tự kiểm tra quyền truy cập |
| `$this->mergeWhen($condition, [...])` | Condition/array | Merge nhiều field có điều kiện; tránh điều kiện phụ thuộc role khó review |
| `$this->whenPivotLoaded(...)` | Pivot relation loaded | Serialize pivot metadata có điều kiện |
| `->additional([...])` | Resource response | Thêm top-level metadata/links theo response contract |

```php
final class PostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->getKey(),
            'title' => $this->title,
            'comments_count' => $this->whenCounted('comments'),
            'author' => UserResource::make($this->whenLoaded('author')),
        ];
    }
}
```

Nạp quan hệ/count ở query layer theo fields mà API yêu cầu. Không truy cập `$this->comments` trực tiếp trong Resource nếu chưa bảo đảm loaded; có thể tạo N+1. Serializer allowlist giảm accidental exposure nhưng không thay policy: field nào được phép xem có thể phụ thuộc actor/resource.

### JSON:API Resources Laravel 13

Laravel 13 có first-party JSON:API resources hỗ trợ resource object, relationships, includes, sparse fieldsets, links và JSON:API headers. Chọn khi client cần chuẩn JSON:API; cân nhắc include authorization, query cost/caps, relationship pagination, stable errors và compatibility. Đừng trộn JSON:API document với envelope riêng trong cùng version mà không có contract rõ.

## Storage facade: upload/download an toàn

| API | Output/side effect | Ghi chú |
| --- | --- | --- |
| `Storage::disk($name)` | Filesystem adapter | Chọn disk rõ ràng; private/public là security policy, không chỉ config tiện lợi |
| `put($path, $contents)` | Boolean | Ghi nội dung; string lớn có thể chiếm memory |
| `putFile($dir, $uploadedFile)` | Path hoặc false | Tạo tên ngẫu nhiên do framework; kiểm tra disk visibility/quota |
| `putFileAs($dir, $file, $name)` | Path hoặc false | Tên do app chọn; sanitize/whitelist, không ghép path từ input |
| `readStream($path)` / `writeStream($path, $resource)` | Resource/boolean tùy operation | Dùng cho nội dung lớn; đóng stream và xử lý partial failure |
| `temporaryUrl($path, $expiration)` | URL có hạn | Không thay authorization trước lúc cấp URL; URL có thể được chia sẻ tới khi hết hạn |
| `temporaryUploadUrl(...)` | URL + headers theo driver hỗ trợ | Kiểm tra disk/provider support, key scope, content type/size và callback finalize |
| `copyToDisk($disk, $path, $newPath)` (Laravel 13) | Boolean; stream file sang disk khác | Không tải toàn file vào PHP memory; không tạo transaction liên-disk |
| `moveToDisk($disk, $path, $newPath)` (Laravel 13) | Boolean; copy rồi xóa nguồn khi copy thành công | Có thể để lại hai bản nếu process dừng sau copy trước khi xóa; retry/reconcile theo business key |
| `download($path, $name)` | Streamed response | Kiểm tra quyền sở hữu/tenant trước khi trả file |
| `exists` / `missing` / `size` / `mimeType` | Metadata | Filesystem remote latency và consistency phụ thuộc driver |
| `delete($paths)` | Boolean | Xóa object ngoài DB; cần retry/orphan cleanup strategy |

Upload an toàn cần giới hạn ở reverse proxy và app, validate content/MIME/size, sinh object key server-side, private default, quota và scan nếu domain cần. Database transaction không thể rollback object store. Pattern thường dùng: ghi object tạm → commit metadata → finalize/move, hoặc ghi metadata state pending rồi retry/cleanup.

```php
Gate::authorize('download', $document);

$url = Storage::disk('private')->temporaryUrl(
    $document->storage_path,
    now()->addMinutes(3),
    ['ResponseContentDisposition' => 'attachment; filename="invoice.pdf"'],
);
```

Temporary URL chỉ nên được cấp sau authorization; sau khi cấp, người nhận có thể dùng nó đến khi hết hạn. Tên option và khả năng ký URL tùy adapter (thường S3; local nếu cấu hình hỗ trợ), vì vậy kiểm tra driver thật.

Với direct upload lên storage, dùng temporary URL thay vì proxy file lớn qua PHP khi kiến trúc cho phép:

```php
Gate::authorize('uploadAttachment', $case);

$path = "cases/{$case->getKey()}/uploads/".Str::uuid();
$upload = Storage::disk('s3')->temporaryUploadUrl(
    $path,
    now()->addMinutes(5),
    ['ContentType' => 'application/pdf'],
);

return response()->json(['path' => $path] + $upload);
```

Temporary upload URL chỉ được một số driver hỗ trợ. Coi URL là bearer capability: giới hạn expiry, key, content type và quyền ghi; client phải gửi đúng headers trả về. Sau upload, server vẫn cần xác minh object tồn tại, size/content thực tế, malware policy và quyền finalize trước khi gắn file vào domain record.

### Disk composition ít gặp: scoped, read-only và read-through

```php
// config/filesystems.php
'tenant-uploads' => [
    'driver' => 'scoped',
    'disk' => 's3',
    'prefix' => 'tenant-uploads',
],

'legacy-assets' => [
    'driver' => 'read-through',
    'primary' => 's3-new',
    'fallback' => 's3-legacy',
],
```

- **Scoped disk** tự thêm prefix cho mọi path, giảm nguy cơ caller quên prefix; nó không xác thực tenant. Prefix phải được chọn từ model đã authorize, không nhận raw prefix/path từ request.
- **Read-only disk** chặn các thao tác ghi ở adapter; dùng cho mount/credential chỉ đọc để giảm blast radius. Cần cài Flysystem read-only adapter package.
- **Read-through disk** đọc primary trước; nếu file chỉ ở fallback thì promote/copy sang primary để các lần sau đọc primary. Writes/listings hướng tới primary. Đây là migration strategy, không phải replication có consistency tức thời; failure lúc promote có thể chỉ được report và đọc fallback vẫn thành công theo config.
- `throw => true` giúp write failures không bị nhầm với thành công; mặc định filesystem operation có thể trả `false` âm thầm. Chọn `throw` hoặc `report` theo failure contract của app và luôn kiểm tra kết quả operation.

Các composite disk hữu ích khi migrate legacy object storage không downtime hoặc cô lập credential. Đừng hiểu prefix thành authorization boundary nếu caller có thể chọn disk/path tùy ý.

### Chuyển file giữa disks

```php
$copied = Storage::disk('local')->copyToDisk(
    's3',
    'reports/report.csv',
    'archive/report.csv',
);

$moved = Storage::disk('local')->moveToDisk(
    's3',
    'reports/report.csv',
    'archive/report.csv',
);
```

Hai API Laravel 13 stream giữa adapters và đóng stream; `moveToDisk()` chỉ xóa file nguồn sau khi copy thành công. Đây không phải atomic move giữa object stores: timeout/crash có thể để lại nguồn và đích cùng tồn tại, và overwrite/metadata semantics còn tùy adapter. Kiểm tra boolean, xác minh object đích trước khi xóa metadata nguồn và thiết kế tác vụ có thể retry/reconcile.

## Database observability APIs

| API | Trigger | Dùng để |
| --- | --- | --- |
| `DB::listen($callback)` | Mỗi query đã chạy | Đếm query, đo latency, phát trace event; tránh log binding nhạy cảm |
| `DB::whenQueryingForLongerThan($ms, $callback)` | Tổng query time connection/request vượt ngưỡng | Phát hiện cumulative DB time cao; handler nhận connection và query event |
| `DB::whenTransactionRunsLongerThan($ms, $callback)` | Transaction vượt duration | Tìm transaction giữ lock lâu; callback nhận connection/event/duration theo API hiện hành |
| `DB::connection()->totalQueryDuration()` | Đọc bộ đếm duration | Gắn metric/test diagnostic, reset đúng lifecycle |
| `Connection::isVitess()` / `olap($callback)` (Laravel 13) | Nhận diện Vitess/PlanetScale và chạy callback dưới OLAP workload | Chỉ đổi workload trên Vitess; khôi phục OLTP sau callback kể cả exception; không phải replica/query optimizer |
| `Model::preventLazyLoading()` | Relation lazy-load ngoài ý muốn | Phát hiện N+1 ở dev/test; production policy có thể khác |
| `->dumpRawSql()` / `->ddRawSql()` | Builder trước khi thực thi hoặc debug theo method | Dễ đọc SQL + binding; chỉ local vì statement có thể chứa PII/secret |

```php
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

DB::whenQueryingForLongerThan(500, function (Connection $connection, QueryExecuted $event): void {
    Log::warning('database.query_budget_exceeded', [
        'connection' => $connection->getName(),
        'query_time_ms' => $event->time,
        'sql_fingerprint' => hash('sha256', $event->sql),
    ]);
});
```

Ví dụ tránh log `$event->bindings` mặc định. Cần biết query nào chậm thì dùng secure tracing/obfuscation hoặc fingerprint; lưu ý một query nhanh nhiều lần vẫn có thể gây cumulative latency.

Theo dõi thời gian query không cho biết connection pool đã gần cạn. `php artisan db:monitor --databases=mysql,pgsql --max=100` phát `DatabaseBusy` khi số connection vượt ngưỡng; lên lịch chạy định kỳ và đăng ký listener/alert cho event. Ngưỡng phải dựa trên giới hạn DB/proxy và số worker thực tế, vì event chỉ phát hiện áp lực connection chứ không xử lý nguyên nhân. `db:show`/`db:table` hữu ích để chẩn đoán thủ công; tránh `--counts` trên bảng lớn nếu chi phí đếm row đáng kể.

`whenQueryingForLongerThan` theo dõi tổng thời gian query, không tự cho biết nguyên nhân query plan/index. Ghép với slow query logs, `EXPLAIN`, cardinality, lock waits và route/request trace. `preventLazyLoading` phát hiện một lớp N+1; không thay query-count budget hay profiling.

Với Vitess/PlanetScale, gom analytical query vào callback `olap()` để framework chuyển workload ở cả read/write connections rồi khôi phục trạng thái ban đầu. API này không đổi sang replica; ordinary MySQL chạy callback không đổi workload. Tránh trộn OLAP query nặng vào request latency-sensitive.

## Source map

| Cần đọc | Lớp |
| --- | --- |
| Resource serialization | `Illuminate\Http\Resources\Json\JsonResource` |
| Resource discovery | Eloquent model/collection resource resolution trong Laravel 13 |
| Disk adapter | `Illuminate\Filesystem\FilesystemManager`, `FilesystemAdapter` |
| Query telemetry | `Illuminate\Database\Connection`, `QueryExecuted` |
| Lazy loading guard | `Illuminate\Database\Eloquent\Model` |

## Tài liệu tham khảo

- [Eloquent Resources](https://laravel.com/docs/13.x/eloquent-resources) · [File Storage](https://laravel.com/docs/13.x/filesystem)
- [Scoped/read-only/read-through disks](https://laravel.com/docs/13.x/filesystem#scoped-read-only-and-read-through-filesystems)
- [Laravel 13 framework changelog: copy/move between disks](https://laravel.com/framework/docs/changelog)
- [Database](https://laravel.com/docs/13.x/database) · [Eloquent relationships / lazy loading](https://laravel.com/docs/13.x/eloquent-relationships)
