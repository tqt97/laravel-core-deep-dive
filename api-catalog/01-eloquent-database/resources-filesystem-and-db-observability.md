# Resource, Filesystem và chẩn đoán truy vấn

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Storage driver, resource serialization và DB telemetry có boundary khác nhau; phải kiểm tra capability, secret scope và PII policy của từng môi trường.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [API Resource và điều kiện đưa field vào response](#api-resource-va-dieu-kien-dua-field-vao-response)
- [Storage facade: upload/download an toàn](#storage-facade-uploaddownload-an-toan)
- [Database observability APIs](#database-observability-apis)
- [Source map](#source-map)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Rủi ro cần kiểm soát |
| --- | --- | --- |
| JsonResource, toArray, Resource::collection | Định hình payload JSON | Resource không nên tự lazy load relation |
| whenLoaded, whenCounted, loadCount | Chỉ đưa relation/count đã chuẩn bị vào response | Query layer phải preload đúng field và foreign key |
| additional | Thêm metadata ở response envelope | Không trộn metadata chung vào từng item |
| Storage::disk | Chọn filesystem disk | Disk config quyết định visibility, driver và throw behavior |
| put, putFile, putFileAs | Ghi object/file | Tên/path phải server-controlled; validate MIME, size và object key |
| readStream, writeStream | Đọc/ghi stream | Caller sở hữu resource phải đóng/rewind đúng lúc |
| temporaryUrl, temporaryUploadUrl | Cấp URL có hạn cho download/upload | Signed URL không thay authorization và post-upload verification |
| DB::listen, whenQueryingForLongerThan | Query telemetry | Redact binding/PII và tránh đăng ký lặp ở worker |
| whenTransactionRunsLongerThan, totalQueryDuration | Đo transaction/query budget | Cumulative duration khác wall-clock request duration |
| isVitess, olap, dumpRawSql | Capability/diagnostic theo connection | Phụ thuộc driver/grammar; không suy luận portability từ một engine |
## API Resource và điều kiện đưa field vào response


#### `new UserResource($model)`

```php
return new PostResource($post);
// Output: resource wrapper; JSON chưa được serialize cho tới response boundary.
```

**Bản chất.** Constructor chỉ bọc model vào Resource; serialization thật xảy ra khi response được resolve, còn policy/relation preload thuộc caller.

**Khi dùng.** Dùng ở response boundary sau authorization; wrapper chưa serialize và không tự bảo đảm relation đã loaded.

> [!NOTE]
> Resource wrapper không chạy policy và không preload relation; hai trách nhiệm đó phải nằm ở caller.


#### `toArray()`

```php
final class PostResource extends JsonResource {
    public function toArray(Request $request): array {
        return ['id' => (string) $this->id, 'title' => $this->title];
    }
}
// Output: associative array làm payload; điều kiện relation phải dùng whenLoaded().
```

**Bản chất.** `toArray()` định nghĩa representation cho một resource; truy cập relation trực tiếp trong đây có thể tạo query ngầm.

**Khi dùng.** Dùng để định nghĩa allowlist payload; chỉ gọi whenLoaded/whenCounted cho dữ liệu đã preload và đã qua policy.

> [!NOTE]
> Không truy cập relation trực tiếp nếu chưa `whenLoaded()`; serializer có thể âm thầm phát sinh N+1.


#### `Resource::collection($models)`

```php
return PostResource::collection(Post::query()->latest()->get());
// Output: AnonymousResourceCollection giữ collection model và resource mapping.
```

**Bản chất.** `Resource::collection()` tạo resource collection wrapper và map từng item; metadata pagination đến từ paginator, không từ model.

**Khi dùng.** Dùng để map một tập model cùng resource contract; preload relation/count trước khi tạo collection.

> [!NOTE]
> Resource collection có thể giữ links/meta của paginator nhưng mỗi item vẫn phải qua allowlist và policy riêng. Test response với item không được phép xem để chứng minh wrapper không tự authorize.

#### `$this->whenLoaded('posts')`

```php
return [
    'id' => $this->id,
    'posts' => PostResource::collection($this->whenLoaded('posts')),
];
// Output: posts chỉ xuất hiện khi relation đã eager load; serializer không tự query relation.
```

**Bản chất.** `whenLoaded()` trả conditional value dựa trên relation đã có trong model loaded relations. Nó bảo vệ serializer khỏi lazy loading, nhưng không preload relation và không authorize dữ liệu.

**Khi dùng.** Dùng trong Resource khi endpoint có nhiều query graph; preload bằng `with()`/`load()` ở query layer rồi mới serialize.

> [!WARNING]
> Nếu quên preload, field có thể bị loại khỏi payload mà không phải exception. Test riêng payload khi relation loaded và chưa loaded để tránh breaking API âm thầm.

#### `$this->whenCounted('posts')`

```php
return [
    'id' => $this->id,
    'posts_count' => $this->whenCounted('posts'),
];
// Output: posts_count chỉ được serialize khi model có attribute posts_count từ loadCount/withCount.
```

**Bản chất.** `whenCounted()` chỉ đưa count attribute vào representation nếu count đã được nạp; nó không chạy aggregate query và không đảm bảo count dùng đúng filter nghiệp vụ.

**Khi dùng.** Dùng khi response contract cho phép field optional theo query projection; dùng `loadCount()`/`withCount()` với predicate rõ ở query layer.

> [!NOTE]
> Assertion phải kiểm tra count có cùng tenant/filter với danh sách relation. Có `posts_count` không đồng nghĩa count đã phản ánh policy hoặc snapshot mới nhất.

#### `$this->whenAggregated(...)`

```php
return [
    'comments_avg_score' => $this->whenAggregated('comments', 'score', 'avg'),
];
// Output: field chỉ xuất hiện khi aggregate tương ứng đã được load; Resource không tự chạy query.
```

**Bản chất.** `whenAggregated()` conditionally serialize aggregate attribute do `withAvg`, `withSum`, `withMin` hoặc `withMax` chuẩn bị. Nó không tính lại aggregate tại response boundary.

**Khi dùng.** Dùng khi endpoint có projection aggregate tùy chọn; đặt alias và predicate/tenant filter rõ ở query layer.

> [!NOTE]
> Tên relation, column, function và alias phải khớp nhau. Test payload khi aggregate chưa load để tránh serialize `null` như thể đó là giá trị aggregate thật.

#### `$this->whenHas()` và `$this->mergeWhen()`

```php
return [
    'id' => $this->id,
    'secret' => $this->whenHas('secret'),
    ...$this->mergeWhen($request->user()->can('view-secret'), ['scope' => 'private']),
];
// Output: attribute/field chỉ xuất hiện theo state đã hydrate và condition; không API nào tự authorize model.
```

**Bản chất.** `whenHas()` kiểm tra attribute đã tồn tại trong resource/model projection; `mergeWhen()` merge một map field khi condition đúng. Cả hai chỉ điều khiển representation, không fetch field, sanitize value hay thay policy.

**Khi dùng.** Dùng cho response contract có field optional; thực hiện authorization trước, và tránh condition tạo khác biệt khó cache giữa các actor nếu response dùng shared cache.

> [!WARNING]
> `whenHas('secret')` chỉ chứng minh attribute đã được select/hydrate, không chứng minh actor được phép xem. `mergeWhen()` cũng không sanitize HTML/URL hoặc che PII.

#### `$this->whenPivotLoaded(...)`

```php
return [
    'id' => $this->id,
    'role' => $this->whenPivotLoaded('team_user', fn () => $this->pivot->role),
];
// Output: role chỉ xuất hiện khi pivot team_user đã được load; Resource không tự query pivot.
```

**Bản chất.** `whenPivotLoaded()` conditionally serialize pivot metadata nếu pivot accessor/table đã có trên model. Nó không eager load pivot, validate field hoặc authorize quan hệ.

**Khi dùng.** Dùng cho resource dùng chung giữa endpoint có/không có pivot; preload bằng `withPivot()` và kiểm tra policy ở query/use-case layer.

> [!WARNING]
> Tên pivot/accessor phải khớp relation thực tế. Pivot có thể chứa tenant, role hoặc secret metadata; “đã loaded” không đồng nghĩa actor được xem.


#### `loadCount('posts')`

```php
$user->loadCount('posts');
// Output: $user->posts_count là scalar; relation posts chưa được hydrate.
```

**Bản chất.** `loadCount()` chạy aggregate cho model/collection đã có và thêm attribute count; nó không hydrate relation collection.

**Khi dùng.** Dùng khi response cần count nhưng không cần payload relation; preload cùng query list để tránh query per item.

> [!NOTE]
> `loadCount('posts')` tự chạy aggregate và thêm `posts_count`; nếu dùng alias hoặc gọi trên collection rỗng, hãy assert đúng tên attribute và query count thay vì kiểm tra `$user->posts`.


#### `->additional([...])`

```php
return (new PostResource($post))->additional([
    'meta' => ['request_id' => $requestId],
]);
// Output: thêm meta ở response resource; không trộn meta vào từng item.
```

**Bản chất.** `additional()` thêm dữ liệu vào response envelope của ResourceResponse; nó không thêm field vào từng item.

**Khi dùng.** Dùng cho metadata cấp response như request id/links; không đưa dữ liệu riêng của từng item vào envelope chung.


| `API` | Đầu vào/yêu cầu | Semantics |
| `---` | --- | --- |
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


Nạp quan hệ/count ở query layer theo fields mà API yêu cầu. Không truy cập `$this->comments` trực tiếp trong Resource nếu chưa bảo đảm loaded; có thể tạo N+1. Serializer allowlist giảm accidental exposure nhưng không thay policy: field nào được phép xem có thể phụ thuộc actor/resource.

> [!NOTE]
> Metadata envelope không nên chứa field phụ thuộc từng item; giữ response contract ổn định.

### JSON:API Resources Laravel 13

Laravel 13 có first-party JSON:API resources hỗ trợ resource object, relationships, includes, sparse fieldsets, links và JSON:API headers. Chọn khi client cần chuẩn JSON:API; cân nhắc include authorization, query cost/caps, relationship pagination, stable errors và compatibility. Đừng trộn JSON:API document với envelope riêng trong cùng version mà không có contract rõ.

## Storage facade: upload/download an toàn


#### `Storage::disk($name)`

```php
$disk = Storage::disk('private');
// Output: FilesystemAdapter theo disk config; mọi path tiếp theo đi qua disk này.
```

**Bản chất.** `disk()` resolve một FilesystemAdapter theo config; visibility, throw behavior và capability là thuộc tính của disk.

**Khi dùng.** Dùng để cố định adapter trước khi thao tác; không cho client tự chọn disk/path vì đó là boundary credential.

> [!NOTE]
> Disk name chọn adapter và credential phía server; không bind trực tiếp giá trị từ client nếu không muốn request tự chọn storage boundary.


#### `put($path, $contents)`

```php
Storage::disk('private')->put($path, $contents);
// Output: bool hoặc exception tùy throw config; path phải do server kiểm soát.
```

**Bản chất.** `put()` nhận toàn bộ contents từ memory và ghi object; kết quả false/exception phụ thuộc disk config.

**Khi dùng.** Dùng cho payload nhỏ đã ở memory; với file lớn hoặc stream, chuyển sang writeStream để tránh peak memory.

> [!NOTE]
> Upload một payload lớn bằng `put()` phải được đo peak memory; driver không throw nếu `throw` chưa bật có thể trả `false`. Với stream, cần kiểm tra bytes/metadata object sau write.


#### `putFile($dir, $uploadedFile)`

```php
$path = Storage::disk('private')->putFile('documents', $uploadedFile);
// Output: path object mới; tên file được disk sinh, không dùng tên client làm identity.
```

**Bản chất.** `putFile()` stream uploaded file và sinh tên object; path trả về là identity lưu trữ, không phải tên client.

**Khi dùng.** Dùng khi muốn framework sinh tên object mới; lưu original name riêng nếu cần hiển thị, không dùng làm path identity.

> [!NOTE]
> Path sinh tự động chỉ là object key, không phải bằng chứng file đã được chấp nhận trong domain. Nếu upload fail hoặc finalize bị retry, test phải chứng minh record domain không trỏ tới object dở dang và path đã ghi được reconcile.


#### `putFileAs($dir, $file, $name)`

```php
$path = Storage::disk('private')->putFileAs('documents', $file, $safeName);
// Output: path dùng tên chỉ định; caller phải sanitize/allowlist extension.
```

**Bản chất.** `putFileAs()` vẫn ghi từ UploadedFile nhưng dùng tên caller cung cấp; collision/overwrite phải do policy disk và domain quyết định.

**Khi dùng.** Dùng khi storage key cần ổn định để retry không tạo file trùng. Cùng idempotency key phải map tới cùng path hoặc trả conflict rõ; filename user gửi không được quyết định path trực tiếp.

> [!NOTE]
> Tên do caller đưa vào phải sanitize và có collision policy; không dùng original filename làm identity.


#### `readStream($path)`

```php
$stream = Storage::disk('private')->readStream($path);
try { fpassthru($stream); } finally { is_resource($stream) && fclose($stream); }
// Output: resource đọc; ownership của stream thuộc caller.
```

**Bản chất.** `readStream()` trả resource đọc từ adapter; caller chịu trách nhiệm consume và close resource.

**Khi dùng.** Giữ resource lifecycle rõ; đóng stream ở boundary sở hữu nó.

> [!NOTE]
> Resource phải được close ở owner boundary; remote stream failure có thể xảy ra giữa chừng.


#### `writeStream($path, $resource)`

```php
$ok = Storage::disk('private')->writeStream($path, $resource);
// Output: bool; resource phải ở vị trí đọc được và cần rewind nếu đã bị consume.
```

**Bản chất.** `writeStream()` chuyển bytes từ resource tới adapter mà không cần materialize toàn bộ; stream position và retry thuộc caller.

**Khi dùng.** Dùng cho payload lớn; giữ resource ở read position đúng và đóng nó sau khi adapter hoàn tất.

> [!NOTE]
> Rewind/position của input resource quyết định bytes được ghi; retry cần source có thể đọc lại.


#### `temporaryUrl($path, $expiration)`

```php
$url = Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(5));
// Output: URL có chữ ký và thời hạn; không phải authorization lâu dài.
```

**Bản chất.** `temporaryUrl()` tạo bearer URL có expiry/signature; sau khi cấp URL, quyền sử dụng tồn tại tới khi hết hạn.

**Khi dùng.** URL có thời hạn; quyền truy cập phải nằm ở policy/object key.

> [!WARNING]
> Revoke object hoặc đổi policy sau khi cấp URL không nhất thiết vô hiệu bearer URL đã phát; chọn TTL, indirection hoặc revocation strategy theo sensitivity.

> [!NOTE]
> Signed URL là bearer capability; expiry không thay thế authorization trước khi cấp.


#### `temporaryUploadUrl(...)`

```php
['url' => $url, 'headers' => $headers] = Storage::disk('s3')->temporaryUploadUrl(
    $path, now()->addMinutes(10), ['ContentType' => 'application/pdf'],
);
// Output: client upload trực tiếp theo URL/headers; server vẫn phải xác nhận object sau upload.
```

**Bản chất.** `temporaryUploadUrl()` cấp endpoint/headers để client upload trực tiếp; finalize vẫn phải verify object server-side.

**Khi dùng.** Dùng cho download/upload trực tiếp có hạn; không coi signed URL là policy thay thế.

> [!IMPORTANT]
> Finalize upload phải kiểm tra owner, content length/type, checksum và object key; upload thành công qua signed URL chưa chứng minh object hợp lệ trong domain.


| `API` | Output/side effect | Ghi chú |
| `---` | --- | --- |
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


Temporary URL chỉ nên được cấp sau authorization; sau khi cấp, người nhận có thể dùng nó đến khi hết hạn. Tên option và khả năng ký URL tùy adapter (thường S3; local nếu cấu hình hỗ trợ), vì vậy kiểm tra driver thật.

Với direct upload lên storage, dùng temporary URL thay vì proxy file lớn qua PHP khi kiến trúc cho phép:


Temporary upload URL chỉ được một số driver hỗ trợ. Coi URL là bearer capability: giới hạn expiry, key, content type và quyền ghi; client phải gửi đúng headers trả về. Sau upload, server vẫn cần xác minh object tồn tại, size/content thực tế, malware policy và quyền finalize trước khi gắn file vào domain record.

> [!NOTE]
> Upload trực tiếp cần verify object sau upload: size, MIME, checksum và quyền finalize.

### Disk composition ít gặp: scoped, read-only và read-through


- **Scoped disk** tự thêm prefix cho mọi path, giảm nguy cơ caller quên prefix; nó không xác thực tenant. Prefix phải được chọn từ model đã authorize, không nhận raw prefix/path từ request.
- **Read-only disk** chặn các thao tác ghi ở adapter; dùng cho mount/credential chỉ đọc để giảm blast radius. Cần cài Flysystem read-only adapter package.
- **Read-through disk** đọc primary trước; nếu file chỉ ở fallback thì promote/copy sang primary để các lần sau đọc primary. Writes/listings hướng tới primary. Đây là migration strategy, không phải replication có consistency tức thời; failure lúc promote có thể chỉ được report và đọc fallback vẫn thành công theo config.
- `throw => true` giúp write failures không bị nhầm với thành công; mặc định filesystem operation có thể trả `false` âm thầm. Chọn `throw` hoặc `report` theo failure contract của app và luôn kiểm tra kết quả operation.

Các composite disk hữu ích khi migrate legacy object storage không downtime hoặc cô lập credential. Đừng hiểu prefix thành authorization boundary nếu caller có thể chọn disk/path tùy ý.

### Chuyển file giữa disks


Hai API Laravel 13 stream giữa adapters và đóng stream; `moveToDisk()` chỉ xóa file nguồn sau khi copy thành công. Đây không phải atomic move giữa object stores: timeout/crash có thể để lại nguồn và đích cùng tồn tại, và overwrite/metadata semantics còn tùy adapter. Kiểm tra boolean, xác minh object đích trước khi xóa metadata nguồn và thiết kế tác vụ có thể retry/reconcile.

## Database observability APIs


#### `DB::listen($callback)`

```php
DB::listen(function (QueryExecuted $event): void {
    metrics()->observe('db.query.ms', $event->time);
});
// Output: mỗi query đã chạy tạo một telemetry sample; không tự bắt query chưa execute.
```

**Bản chất.** `DB::listen()` nhận QueryExecuted sau mỗi query; nó là hook quan sát, không làm query nhanh hơn hay đổi execution plan.

**Khi dùng.** Dùng cho telemetry từng query ở local/staging hoặc sampling production; redact binding trước khi log.

> [!NOTE]
> Không log bindings/raw SQL chứa PII. Production nên fingerprint/sampling và kiểm tra listener chỉ đăng ký một lần trong worker; nếu đăng ký lặp, cùng query có thể tạo nhiều telemetry event.


#### `DB::whenQueryingForLongerThan($ms, $callback)`

```php
DB::whenQueryingForLongerThan(500, function (Connection $connection, QueryExecuted $event): void {
    logger()->warning('request db budget exceeded', ['ms' => $event->time]);
});
// Output: callback khi cumulative query time vượt ngưỡng request.
```

**Bản chất.** Hook này so cumulative query time với threshold trong lifecycle connection/request; nó khác cảnh báo một query đơn lẻ.

**Khi dùng.** Dùng để bắt cumulative DB budget của request/job; phân biệt với một query đơn lẻ chậm.

> [!NOTE]
> Cumulative threshold chỉ nói tổng query time đã vượt ngưỡng, không chỉ ra query thủ phạm. Handler phải ghi fingerprint/trace context và kiểm tra query count để phân biệt một query chậm với nhiều query nhỏ.


#### `DB::whenTransactionRunsLongerThan($ms, $callback)`

```php
DB::whenTransactionRunsLongerThan(500, function ($connection, $event): void {
    metrics()->increment('db.long_transaction');
});
// Output: telemetry transaction dài; không tự commit/rollback.
```

**Bản chất.** Hook này quan sát transaction duration và nhận connection/event; callback không tự rollback hoặc giải phóng lock.

**Khi dùng.** Dùng để cảnh báo lock/I/O giữ transaction lâu; callback quan sát, không tự rollback.

> [!NOTE]
> Đây là telemetry cho thời gian giữ lock, không phải retry policy. Gắn transaction ID/connection với query span để tìm I/O gây chậm; callback không được gọi provider hoặc tự rollback.


#### `DB::connection()->totalQueryDuration()`

```php
$start = DB::connection()->totalQueryDuration();
User::query()->count();
$duration = DB::connection()->totalQueryDuration() - $start;
// Output: duration cộng dồn của query trên connection trong lifecycle hiện tại.
```

**Bản chất.** `totalQueryDuration()` là counter cộng dồn trên connection; cần lấy delta đúng lifecycle để không trộn nhiều request/worker.

**Khi dùng.** Dùng để tạo delta trong cùng lifecycle request/job; reset counter không đồng nghĩa reset database latency.

> [!NOTE]
> `totalQueryDuration()` là counter cumulative của connection. Với worker lâu sống, lấy giá trị đầu/cuối của từng job để tính delta; không gắn trực tiếp counter tổng vào latency của một request.


#### `Connection::isVitess()`

```php
$isVitess = DB::connection()->isVitess();
// Output: bool theo driver connection; không suy ra topology read/write từ giá trị này.
```

**Bản chất.** `isVitess()` chỉ báo capability/driver nhận diện được; không chứng minh consistency, routing hay health của cluster.

**Khi dùng.** Dùng để rẽ nhánh capability đã biết của Vitess; không dùng bool này làm health check hay consistency proof.

> [!NOTE]
> `isVitess()` chỉ trả lời capability/topology flag của connection, không chứng minh database đang healthy hoặc request đã route đúng. Health check phải kiểm tra connection/query contract riêng.


#### `olap($callback)`

```php
$rows = DB::connection('analytics')->olap(function ($query) {
    return $query->from('daily_metrics')->where('day', today());
});
// Output: query chạy qua connection/grammar OLAP được cấu hình; kiểm tra driver trước khi dùng.
```

**Bản chất.** `olap()` chuyển callback qua connection/grammar OLAP đã cấu hình; semantics SQL và transaction khác workload OLTP.

**Khi dùng.** Dùng cho workload analytics trên connection/grammar được cấu hình; không đưa transaction OLTP assumption vào callback.

> [!NOTE]
> `olap()` không bảo đảm parity về grammar, index hoặc transaction semantics với OLTP. Test SQL/timeout riêng trên Vitess/PlanetScale và không đưa query OLAP nặng vào request latency-sensitive.


#### `Model::preventLazyLoading()`

```php
Model::preventLazyLoading(! app()->isProduction());
// Output: môi trường dev ném lỗi khi relation bị lazy load; production policy tùy ứng dụng.
```

**Bản chất.** `preventLazyLoading()` biến lazy-load relation thành violation theo policy; nó phát hiện query ngầm chứ không tự eager load.

**Khi dùng.** Dùng ở local/test để biến query ngầm thành lỗi phát hiện được; production nên chọn report/log policy rõ.

> [!NOTE]
> Strictness nên bật ở local/test để biến lazy load thành failure quan sát được. Nếu bật production, handler phải report/log mà không làm hỏng response; query budget vẫn cần test riêng vì strictness không tự eager load.


#### `->dumpRawSql()`

```php
User::query()->where('active', true)->dumpRawSql();
// Output: in SQL đã thay binding để debug; không dùng output này làm log production.
```

**Bản chất.** `dumpRawSql()` render SQL với bindings để debug tại call site; output không phải execution proof và có thể chứa secret/PII.

**Khi dùng.** Dùng local để đọc SQL sau binding; không ghi raw SQL chứa PII vào production log.

> [!WARNING]
> `dumpRawSql()` chỉ render câu SQL để quan sát, không chạy câu lệnh và không chứng minh query plan. Binding có thể chứa secret/PII; chỉ dùng trong môi trường được kiểm soát.


| `API` | Trigger | Dùng để |
| `---` | --- | --- |
| `DB::listen($callback)` | Mỗi query đã chạy | Đếm query, đo latency, phát trace event; tránh log binding nhạy cảm |
| `DB::whenQueryingForLongerThan($ms, $callback)` | Tổng query time connection/request vượt ngưỡng | Phát hiện cumulative DB time cao; handler nhận connection và query event |
| `DB::whenTransactionRunsLongerThan($ms, $callback)` | Transaction vượt duration | Tìm transaction giữ lock lâu; callback nhận connection/event/duration theo API hiện hành |
| `DB::connection()->totalQueryDuration()` | Đọc bộ đếm duration | Gắn metric/test diagnostic, reset đúng lifecycle |
| `Connection::isVitess()` / `olap($callback)` (Laravel 13) | Nhận diện Vitess/PlanetScale và chạy callback dưới OLAP workload | Chỉ đổi workload trên Vitess; khôi phục OLTP sau callback kể cả exception; không phải replica/query optimizer |
| `Model::preventLazyLoading()` | Relation lazy-load ngoài ý muốn | Phát hiện N+1 ở dev/test; production policy có thể khác |
| `->dumpRawSql()` / `->ddRawSql()` | Builder trước khi thực thi hoặc debug theo method | Dễ đọc SQL + binding; chỉ local vì statement có thể chứa PII/secret |


Ví dụ tránh log `$event->bindings` mặc định. Cần biết query nào chậm thì dùng secure tracing/obfuscation hoặc fingerprint; lưu ý một query nhanh nhiều lần vẫn có thể gây cumulative latency.

Theo dõi thời gian query không cho biết connection pool đã gần cạn. `php artisan db:monitor --databases=mysql,pgsql --max=100` phát `DatabaseBusy` khi số connection vượt ngưỡng; lên lịch chạy định kỳ và đăng ký listener/alert cho event. Ngưỡng phải dựa trên giới hạn DB/proxy và số worker thực tế, vì event chỉ phát hiện áp lực connection chứ không xử lý nguyên nhân. `db:show`/`db:table` hữu ích để chẩn đoán thủ công; tránh `--counts` trên bảng lớn nếu chi phí đếm row đáng kể.

#### `db:monitor`

```bash
php artisan db:monitor --databases=mysql,pgsql --max=100
# Output: framework kiểm tra connection count và phát DatabaseBusy khi database vượt ngưỡng.
```

**Bản chất.** `db:monitor` là command kiểm tra áp lực connection theo lịch; nó phát event/telemetry khi vượt `--max`, không tự đóng connection, scale worker hoặc sửa nguyên nhân pool exhaustion.

**Khi dùng.** Dùng với scheduler/alerting để phát hiện sớm pool pressure; cấu hình ngưỡng theo giới hạn database/proxy và tổng worker thực tế.

> [!WARNING]
> `DatabaseBusy` là tín hiệu vượt ngưỡng tại thời điểm kiểm tra, không phải bằng chứng request nào gây ra sự cố. Ghép event với connection metrics, worker count và query/lock telemetry trước khi scale hoặc kill process.

`whenQueryingForLongerThan` theo dõi tổng thời gian query, không tự cho biết nguyên nhân query plan/index. Ghép với slow query logs, `EXPLAIN`, cardinality, lock waits và route/request trace. `preventLazyLoading` phát hiện một lớp N+1; không thay query-count budget hay profiling.

Với Vitess/PlanetScale, gom analytical query vào callback `olap()` để framework chuyển workload ở cả read/write connections rồi khôi phục trạng thái ban đầu. API này không đổi sang replica; ordinary MySQL chạy callback không đổi workload. Tránh trộn OLAP query nặng vào request latency-sensitive.

> [!NOTE]
> Raw SQL output có thể chứa secret/PII; chỉ dùng debug local và không copy vào log production.

## Source map

| Cần đọc | Lớp |
| --- | --- |
| Resource serialization | `Illuminate\Http\Resources\Json\JsonResource` |
| Resource discovery | Eloquent model/collection resource resolution trong Laravel 13 |
| Disk adapter | `Illuminate\Filesystem\FilesystemManager`, `FilesystemAdapter` |
| Query telemetry | `Illuminate\Database\Connection`, `QueryExecuted` |
| Lazy loading guard | `Illuminate\Database\Eloquent\Model` |

## Ví dụ trọng tâm

Ví dụ này minh họa response boundary không tự cấp quyền, storage boundary không tự xác nhận file thuộc domain và telemetry boundary không nên làm lộ dữ liệu nhạy cảm.

```php
$post->loadCount('comments');
return (new PostResource($post))->additional([
    'meta' => ['request_id' => request()->header('X-Request-Id')],
]);
// Output: response có comments_count và metadata ở envelope; resource không tự authorize hay query relation chưa preload.
```


## So sánh API gần nghĩa

| `API` | Khi dùng | Khác biệt cần nhớ |
| `---` | --- | --- |
| `JsonResource` | Chuyển model đã authorize thành response contract | Không tự chạy policy hoặc preload relation |
| `Storage::putFile()` / `putFileAs()` | Ghi upload vào disk | Cần validate file, kiểm soát object key và lưu path domain |
| `temporaryUrl()` / `temporaryUploadUrl()` | Cấp capability có hạn cho download/upload | Là bearer URL; finalize upload và authorization vẫn thuộc server |
| `DB::listen()` / duration hooks | Quan sát query/transaction budget | Cần redaction, sampling và correlation; không biến telemetry thành business logic |

## Lưu ý khi sử dụng

> [!WARNING]
> Đừng dùng `temporaryUrl()` làm authorization cuối cùng hoặc coi `putFile()` thành bản ghi domain đã hoàn tất; policy phải chạy trước khi cấp URL và finalize phải xác nhận object sau upload.

## Tham khảo

- [Eloquent Resources](https://laravel.com/docs/13.x/eloquent-resources) · [File Storage](https://laravel.com/docs/13.x/filesystem)
- [Scoped/read-only/read-through disks](https://laravel.com/docs/13.x/filesystem#scoped-read-only-and-read-through-filesystems)
- [Laravel 13 framework changelog: copy/move between disks](https://laravel.com/framework/docs/changelog)
- [Database](https://laravel.com/docs/13.x/database) · [Eloquent relationships / lazy loading](https://laravel.com/docs/13.x/eloquent-relationships)

- [Tài liệu Laravel 13 — database](https://laravel.com/docs/13.x/database)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
