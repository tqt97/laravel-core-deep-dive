# Lab: upload private, quarantine, scan và download có authorization

> Laravel 13.44.1 · PHP 8.3+ · Local private disk; có thể mở rộng sang S3 private. Cần app Laravel với auth, database và queue; antivirus/provider thật không kèm lab. Chưa chạy runtime trong repo.

## Mục tiêu và luồng dữ liệu

File upload không an toàn chỉ vì validation trả pass. Client kiểm soát tên, extension, MIME header, bytes và kích thước; file có thể là polyglot, malware hoặc nội dung active. Lab lưu vào private quarantine, tạo metadata record, scan async, rồi chỉ cho owner download khi state `clean`.

```mermaid
stateDiagram-v2
    [*] --> Quarantined: upload hợp lệ + lưu private
    Quarantined --> Scanning: worker nhận job
    Scanning --> Clean: scanner chấp nhận
    Scanning --> Rejected: malware/format không an toàn
    Scanning --> Quarantined: scanner timeout, retry
    Clean --> Deleted: retention/offboarding
    Rejected --> Deleted: cleanup policy
```

## 1. Disk private và schema

Thêm disk trong `config/filesystems.php`; giữ root ngoài web root, visibility private và throw lỗi để storage failure không bị coi như thành công:

```php
'private_uploads' => [
    'driver' => 'local',
    'root' => storage_path('app/private/uploads'),
    'serve' => false,
    'throw' => true,
],
```

Với S3, cấu hình bucket/prefix private, IAM least privilege, encryption và lifecycle theo chính sách. Không tạo symlink public tới quarantine.

```php
Schema::create('stored_documents', function (Blueprint $table): void {
    $table->uuid('id')->primary();
    $table->foreignId('owner_id')->constrained('users');
    $table->string('disk', 64);
    $table->string('path', 512)->unique();
    $table->string('display_name', 255);
    $table->string('detected_mime', 160)->nullable();
    $table->unsignedBigInteger('size_bytes');
    $table->char('sha256', 64);
    $table->string('status', 24)->default('quarantined');
    $table->string('scan_version', 80)->nullable();
    $table->timestamp('scanned_at')->nullable();
    $table->timestamps();

    $table->index(['owner_id', 'status', 'created_at']);
});
```

Tạo `StoredDocument` với UUID key/casts phù hợp; field `disk`, `path`, `status`, owner và hash chỉ do server gán, không mass-assign từ request. Nếu một file có nhiều owner/tenant, thêm authorization model chứ không suy quyền từ path prefix.

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class StoredDocument extends Model
{
    use HasUuids;

    protected $fillable = [
        'id', 'owner_id', 'disk', 'path', 'display_name', 'detected_mime',
        'size_bytes', 'sha256', 'status', 'scan_version', 'scanned_at',
    ];

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime'];
    }
}
```

## 2. Validate, lưu và ghi metadata

```php
use App\Models\StoredDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

Route::post('/documents', function (Request $request) {
    $data = $request->validate([
        'file' => ['required', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg'],
    ]);

    $file = $data['file'];
    abort_unless($file->isValid(), 422, 'Upload thất bại.');

    $ownerId = $request->user()->getKey();
    $disk = 'private_uploads';
    $path = $file->store('quarantine/' . $ownerId, $disk);

    if (! is_string($path) || $path === '') {
        throw new RuntimeException('Không lưu được file vào quarantine.');
    }

    try {
        $sha256 = hash_file('sha256', $file->getRealPath());
        if (! is_string($sha256)) {
            throw new RuntimeException('Không tính được file hash.');
        }

        $document = DB::transaction(fn () => StoredDocument::query()->create([
            'id' => (string) Str::uuid(),
            'owner_id' => $ownerId,
            'disk' => $disk,
            'path' => $path,
            'display_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
            'detected_mime' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'sha256' => $sha256,
            'status' => 'quarantined',
        ]));
    } catch (Throwable $exception) {
        // DB thất bại sau khi file đã ghi: thử bù trừ; orphan vẫn cần sweeper/alert.
        try {
            Storage::disk($disk)->delete($path);
        } catch (Throwable $cleanupFailure) {
            report($cleanupFailure);
        }

        throw $exception;
    }

    ScanStoredDocument::dispatch($document->getKey())->afterCommit();

    return response()->json([
        'id' => $document->getKey(),
        'status' => $document->status,
    ], 202);
})->middleware('auth:sanctum');
```

Đây là các đoạn ghép: import `RuntimeException`, tạo model/migration/job và thêm policy/rate limit. `mimes` đọc MIME đoán từ nội dung, không tin `Content-Type` hoặc extension client; `max:10240` tính kilobytes. Giới hạn thêm tại reverse proxy, PHP `upload_max_filesize`/`post_max_size`, timeout và quota user. `hash_file()` là chi phí CPU/I/O; đo với file lớn và stream/hash trong pipeline phù hợp.

Laravel sinh tên file unique cho `store()`. Không dùng `getClientOriginalName()` làm filename/path; tên hiển thị vẫn là input không tin cậy, phải loại control characters và escape khi render. Nếu ghi object ném lỗi hoặc process chết giữa object write và DB commit, cần orphan sweeper đối chiếu quarantine với metadata cũ; thao tác bù trừ trong `catch` chỉ xử lý được lỗi DB mà process còn sống. Nếu app chết sau DB commit nhưng trước queue dispatch, row còn `quarantined`; có scheduled reconciler tìm row quá hạn chưa scan hoặc ghi outbox trong cùng transaction để đảm bảo scan intent.

## 3. Scanner worker và state transition

`ScanStoredDocument` chỉ nhận document ID. Khi chạy, load metadata từ DB, xác nhận trạng thái `quarantined`, đọc object từ disk riêng, gửi bytes/stream tới scanner adapter đã xác thực, rồi cập nhật state bằng transition có điều kiện:

```php
$updated = StoredDocument::query()
    ->whereKey($this->documentId)
    ->where('status', 'quarantined')
    ->update([
        'status' => $clean ? 'clean' : 'rejected',
        'scan_version' => $scanner->version(),
        'scanned_at' => now(),
        'updated_at' => now(),
    ]);
```

Đây là pseudocode chuyển trạng thái; cần quyết định khi row bị xóa, scanner unavailable, timeout, kết quả không rõ hoặc retry lặp. Không mark `clean` nếu scan API timeout/5xx; để retry và vẫn chặn download. Log document ID, scan duration/result class, không log bytes. Queue job idempotent, retry có backoff, timeout nhỏ hơn queue visibility/retry window và dead-letter/alert cho poison files.

Không có antivirus thật trong lab. Adapter giả chỉ để thử wiring; trước production dùng scanner/managed service phù hợp, kiểm tra archive bomb/decompression limits, parser exploit, image pixel limits, macro/script content và policy file type. Re-encode ảnh có thể giảm active content nhưng không thay malware scanning tổng quát.

## 4. Download chỉ sau authorization và scan

```php
use App\Models\StoredDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/documents/{document}/download', function (StoredDocument $document) {
    Gate::authorize('view', $document);
    abort_unless($document->status === 'clean', 404);

    return Storage::disk($document->disk)->download(
        $document->path,
        $document->display_name,
        [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ],
    );
})->middleware('auth:sanctum');
```

Tạo policy kiểm tra owner/tenant ACL; không dựa vào UUID khó đoán. Không trả `Storage::url()` tới private object. Signed temporary URL chỉ tạo sau authorization; URL là bearer capability, ai có link dùng được tới khi hết hạn và thường khó revoke ngay. Dùng thời hạn ngắn, `Content-Disposition: attachment`, và cân nhắc proxy download nếu cần thu hồi quyền tức thời/audit từng lần đọc.

## 5. Thử luồng và failure cases

1. Upload PDF/JPEG nhỏ hợp lệ: response 202, DB `quarantined`, object nằm private.
2. Upload `.php` đổi tên `.jpg`, file quá lớn và request không auth: lần lượt bị validation/auth chặn theo contract; không có object public.
3. Cho scanner fake trả clean: state thành `clean`; owner download được, user khác bị 403/404.
4. Cho scanner fake trả infected: state `rejected`, download bị chặn.
5. Dừng queue sau upload, tìm row quarantined quá SLA; xác nhận reconciler/outbox phát hiện và dispatch lại.
6. Tắt storage hoặc DB khi upload: kiểm tra lỗi được báo, cleanup thử chạy và orphan scanner có thể phát hiện.
7. Thử path traversal trong display name và sửa document ID: path trên disk không đổi; policy mới quyết định truy cập.

### Tài liệu liên quan

- [Application systems](../../topics/06-application-systems/README.md) về storage lifecycle · [API boundaries](../../topics/11-api-boundaries/README.md) về authorization/serialization.
- [File upload API](../../api-catalog/01-eloquent-database/resources-filesystem-and-db-observability.md) · [Validation](../../api-catalog/02-http-security/validation-and-requests.md) · [Outbox relay](../outbox-relay/README.md).
- [Laravel file storage](https://laravel.com/docs/13.x/filesystem#file-uploads) · [File validation](https://laravel.com/docs/13.x/validation#validating-files) · [Temporary URLs](https://laravel.com/docs/13.x/filesystem#temporary-urls).

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by secure file uploads. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với secure file uploads, cố ý tạo traversal, polyglot file or public leak. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của secure file uploads là MIME check, quarantine and download authorization. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
