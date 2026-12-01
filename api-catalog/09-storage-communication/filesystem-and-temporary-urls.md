# Filesystem và temporary URLs

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; driver/object store và consistency behavior cần kiểm chứng runtime.

> [!IMPORTANT]
> Filesystem disk không thay authorization, tenant isolation hoặc DB transaction. Luôn tách object lifecycle khỏi domain record lifecycle.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn disk và ghi file](#chon-disk-va-ghi-file)
- [Đọc, tải và cấp capability URL](#doc-tai-va-cap-capability-url)
- [Xóa và reconcile object](#xoa-va-reconcile-object)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `Storage::disk()` | Chọn disk/adapter trước thao tác | Disk visibility không phải authorization |
| `put()` | Ghi bytes/string/stream theo path | Memory, overwrite và partial failure |
| `putFile()` | Stream File/UploadedFile với tên sinh tự động | Validate content và lưu path sau write |
| `putFileAs()` | Ghi file với tên application chỉ định | Path traversal, collision và client filename |
| `download()` | Application tạo attachment response | Worker giữ stream; cần policy trước khi gọi |
| `temporaryUrl()` | Signed/capability URL có expiry | URL bị chia sẻ và không revoke tức thời |
| `exists()` | Kiểm tra object presence | Extra round trip, race và không phải auth |
| `delete()` | Xóa object trên disk | Không atomic với DB; cần retry/reconcile |

## Chọn disk và ghi file

#### `Storage::disk()`

```php
$private = Storage::disk('private');
$public = Storage::disk('public');
// Output: hai filesystem adapter khác nhau; mọi put/download/delete sau đó chạy trên disk đã chọn.
```

**Bản chất.** `Storage::disk($name)` lấy filesystem adapter theo cấu hình. Disk xác định root, visibility, driver và capability; nó không biết user nào được phép đọc object.

**Khi dùng.** Chọn disk tường minh ở boundary nghiệp vụ thay vì dựa vào default disk, đặc biệt khi private/public/object-store có policy khác nhau.

> [!WARNING]
> `private` không tự authorize tenant/user. Policy phải chạy trước `download()`/`temporaryUrl()`; key object không nên chứa PII hoặc được coi là secret duy nhất.

#### `put()`

```php
$written = Storage::disk('private')->put(
    'reports/2026-11.csv',
    $csvStream,
);
// Output: true khi adapter ghi thành công; false hoặc exception tùy throw/failure configuration.
```

**Bản chất.** `put()` nhận string/bytes hoặc stream và ghi vào path đã chỉ định. Semantics overwrite, exception và memory phụ thuộc adapter/configuration.

**Khi dùng.** Dùng khi application đã kiểm soát nội dung và object key. Với payload lớn, truyền stream thay vì đọc toàn bộ file vào memory.

> [!NOTE]
> Test overwrite policy, stream position, write failure và kích thước payload trên driver production. `true` chỉ chứng minh adapter chấp nhận write, chưa chứng minh DB record đã được cập nhật.

#### `putFile()`

```php
$path = Storage::disk('private')->putFile(
    'documents',
    $request->file('document'),
);
// Output: path tương đối với tên file được framework/adapter sinh tự động; false/exception nếu write thất bại.
```

**Bản chất.** `putFile()` stream `File`/`UploadedFile` và tự sinh tên, giúp tránh collision và không phụ thuộc filename client.

**Khi dùng.** Dùng cho upload user khi key không cần giữ tên gốc. Validate size/MIME/content trước khi ghi và lưu path trả về vào domain record sau write thành công.

> [!IMPORTANT]
> Upload thành công và DB commit là hai sự kiện khác nhau. Nếu DB fail sau write, cần cleanup job/reconciliation; nếu write fail, không tạo record trỏ vào path tưởng tượng.

#### `putFileAs()`

```php
$path = Storage::disk('private')->putFileAs(
    'documents',
    $request->file('document'),
    $document->id.'.pdf',
);
// Output: path dùng filename application cung cấp; không lấy tên thô từ client.
```

**Bản chất.** `putFileAs()` giống `putFile()` nhưng nhận relative filename do caller quyết định. Caller chịu collision, extension, path normalization và overwrite semantics.

**Khi dùng.** Dùng khi key cần ổn định để idempotent upload hoặc tương thích object lifecycle. Tạo tên từ ID/UUID server-side.

> [!WARNING]
> Không nối trực tiếp `originalName` vào path. Reject `../`, slash ngoài policy, extension không allowlist và collision không được xử lý; filename hợp lệ không chứng minh nội dung an toàn.

## Đọc, tải và cấp capability URL

#### `download()`

```php
$document = Document::query()->findOrFail($id);
$this->authorize('view', $document);

return Storage::disk('private')->download(
    $document->path,
    $document->original_name,
    ['Content-Type' => $document->mime_type],
);
// Output: HTTP attachment response; authorization xảy ra trước khi adapter đọc object.
```

**Bản chất.** `download()` tạo response `Content-Disposition: attachment` và đọc object qua application. Nó phù hợp khi cần kiểm soát policy, headers hoặc audit tại request.

**Khi dùng.** Dùng cho file private nhỏ/vừa hoặc khi bytes phải đi qua application. File lớn nên cân nhắc signed URL/CDN để không giữ worker lâu.

> [!WARNING]
> `findOrFail()` chỉ chứng minh record tồn tại, không chứng minh object còn tồn tại. Map missing object thành lỗi rõ ràng và tránh trả path/provider error chứa thông tin nội bộ.

#### `temporaryUrl()`

```php
$document = Document::query()->findOrFail($id);
$this->authorize('view', $document);

$url = Storage::disk('s3')->temporaryUrl(
    $document->path,
    now()->addMinutes(5),
    ['ResponseContentDisposition' => 'attachment'],
);
// Output: signed/capability URL hết hạn sau 5 phút; tải sau đó có thể đi thẳng tới object store.
```

**Bản chất.** `temporaryUrl()` phát hành capability URL với expiry và provider signature. Application policy không tự chạy lại ở mỗi lần URL được dùng.

**Khi dùng.** Dùng cho object lớn, CDN hoặc direct download/upload. Chọn TTL ngắn nhất đủ cho use case và không đưa secret/PII vào URL.

> [!IMPORTANT]
> URL có thể bị copy trong thời gian sống. Nếu cần revoke tức thời, không phát hành capability dài; dùng application download, versioned key hoặc cơ chế revoke của provider.

#### `exists()`

```php
$exists = Storage::disk('private')->exists($document->path);
// Output: bool theo trạng thái adapter tại thời điểm kiểm tra.
```

**Bản chất.** `exists()` hỏi object store về presence. Nó không kiểm tra authorization, checksum, MIME, readability hay future download success.

**Khi dùng.** Dùng cho diagnostics/UI hoặc quyết định thông báo missing object; không dùng như bước bắt buộc trước mọi download nếu có thể chấp nhận race.

> [!NOTE]
> `exists()` rồi `download()` tạo hai round trip và vẫn có race object bị xóa giữa hai lệnh. Nếu cần 404, map lỗi đọc trực tiếp và ghi metric missing-object.

## Xóa và reconcile object

#### `delete()`

```php
$deleted = Storage::disk('private')->delete($document->path);

if ($deleted) {
    $document->forceFill(['path' => null])->save();
}
// Output: true khi adapter xác nhận xóa; DB chỉ được cập nhật sau kết quả storage.
```

**Bản chất.** `delete()` xóa object trên disk, không xóa domain record và không tham gia DB transaction. Failure có thể trả false hoặc throw tùy configuration/driver.

**Khi dùng.** Dùng trong cleanup flow có retry/reconciliation và audit. Với bulk delete, batch nhỏ và lưu trạng thái pending/failed.

> [!WARNING]
> Xóa object trước rồi DB update thất bại tạo record mồ côi; DB update trước rồi delete thất bại tạo object rác. Chọn thứ tự theo recovery strategy, không giả định hai hệ thống atomic.

## Flow tham khảo

```php
$document = Document::query()->findOrFail($id);
$this->authorize('view', $document);

try {
    return Storage::disk('private')->download($document->path, $document->original_name);
} catch (UnableToReadFile $e) {
    report($e);
    abort(404, 'File không còn tồn tại');
}
// Output: record thiếu -> 404; không có quyền -> 403; object thiếu/read failure -> 404 có audit.
```

Flow này tách record lookup, authorization và object read. `exists()` không được dùng như authorization check và không cần gọi trước nếu adapter có thể map read failure trực tiếp.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Ghi bytes/stream đã kiểm soát | `put()` | `putFile()` phù hợp File/UploadedFile hơn |
| Upload user, không cần tên gốc | `putFile()` | Giảm collision và filename injection |
| Key ổn định do server tạo | `putFileAs()` | Caller phải xử lý collision/path policy |
| File private nhỏ/vừa, cần headers | `download()` | Worker giữ stream và chịu provider latency |
| File lớn/direct object store | `temporaryUrl()` | Capability không revoke tức thời |
| Chẩn đoán object thiếu | `exists()` | Không phải authorization và có race |
| Cleanup object | `delete()` | Không atomic với DB, cần reconcile |

## Giới hạn bằng chứng

- **Static evidence:** contract, sample, authorization boundary và object/DB failure model được đối chiếu với rule và Laravel filesystem docs.
- **Chưa có runtime evidence:** chưa chạy local/S3-compatible driver, signed URL provider, large stream, eventual consistency hoặc cleanup retry.
- **Khi tích hợp:** test policy, MIME/size validation, path traversal, provider signature, missing object, partial DB/storage failure và worker memory.

## Tham khảo

- [Filesystem Laravel 13](https://laravel.com/docs/13.x/filesystem)
- [Filesystem API](https://api.laravel.com/docs/13.x/Illuminate/Filesystem/FilesystemAdapter.html)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
