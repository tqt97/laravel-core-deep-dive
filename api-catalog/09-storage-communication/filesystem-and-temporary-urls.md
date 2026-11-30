# Filesystem và temporary URLs

## Chọn disk trước khi gọi API

`Storage::disk('private')` làm rõ nơi lưu và policy. `put`, `putFile` và `putFileAs` có semantics khác nhau về input stream, tên file và khả năng đọc toàn bộ bytes. Tên từ client chỉ là metadata; nên tạo server-side key và lưu metadata đã validate.

```php
$path = $request->file('document')->store('quarantine', 'private');

$url = Storage::disk('private')->temporaryUrl(
    $path,
    now()->addMinutes(5),
);
```

## Download không đồng nghĩa authorization

`download()` tạo response; `temporaryUrl()` tạo capability URL. Cả hai vẫn cần policy kiểm tra resource thuộc principal/tenant trước khi trả ra. Không expose raw storage key nếu key đó chứa tenant hoặc PII.

## API gần nghĩa

| API | Khi dùng | Cạm bẫy |
| --- | --- | --- |
| `put` | bytes/string/stream đã kiểm soát | dễ đọc toàn bộ payload vào RAM |
| `putFile` | UploadedFile, tên tự sinh | vẫn phải validate nội dung và disk |
| `temporaryUrl` | download có hạn | không thay authorization và revoke tức thời |
| `delete` | cleanup rõ ràng | DB và object storage không cùng transaction |

Streaming, scoped/read-only disk và driver caveat được trình bày trong bài [Resource/Filesystem](../01-eloquent-database/resources-filesystem-and-db-observability.md). Xem scenario thực tế tại [secure upload example](../../examples/secure-file-uploads/README.md).

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by filesystem and temporary urls. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến untrusted bytes are served from a path whose visibility changed. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của filesystem and temporary urls là the state transition and correlation evidence for filesystem and temporary urls. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
