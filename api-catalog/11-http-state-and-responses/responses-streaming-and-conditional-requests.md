# Response, streaming và conditional requests

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; proxy, client buffering và storage driver cần kiểm chứng runtime.

> [!IMPORTANT]
> Response contract gồm status, headers và body. Chọn primitive theo client, cache scope và kích thước dữ liệu, không chỉ theo kiểu return trong controller.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Representation và download](#representation-va-download)
- [Streaming dữ liệu lớn](#streaming-du-lieu-lon)
- [Conditional requests](#conditional-requests)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `response()->json()` | JSON representation có status/header | Serialize nhầm field hoặc cache sai scope |
| `redirect()` | HTTP navigation tới Location | Browser/API client follow khác nhau; open redirect |
| `response()->download()` | Attachment response từ file path | Authorization/path traversal/worker memory |
| `response()->stream()` | Gửi chunk response không nhất thiết là file | Proxy buffering, disconnect và side effect partial |
| `response()->streamDownload()` | Stream với Content-Disposition attachment | Source vẫn phải lazy; client không tự resume |
| `304 Not Modified` | Không gửi body khi validator match | ETag phải gắn với representation và cache scope |

## Representation và download

#### `response()->json()`

```php
return response()->json(
    ['data' => UserResource::make($user)],
    status: 200,
    headers: ['Cache-Control' => 'no-store'],
);
// Output: HTTP 200, Content-Type JSON và body có shape data ổn định.
```

**Bản chất.** JSON response serialize một representation cùng status/header. Nó không tự authorize model, không tự allowlist field và không tự quyết định cache scope.

**Khi dùng.** Dùng cho API/SPA/mobile có schema JSON rõ. Dùng Resource/DTO thay vì trả model trực tiếp để tránh hidden/appended relation hoặc field mới vô tình public.

> [!WARNING]
> `Cache-Control` phải phù hợp dữ liệu user/tenant. Test field exposure, relation loading và error shape; JSON 200 không chứng minh DB/queue side effect đã thành công.

#### `redirect()`

```php
return redirect()->route('orders.show', ['order' => $order]);
// Output: response redirect, thường 302, với Location tới URL canonical của named route.
```

**Bản chất.** `redirect()` tạo navigation response; client quyết định có follow `Location` hay không. Nó khác JSON response ở việc business payload nằm ở request kế tiếp.

**Khi dùng.** Dùng browser flow sau POST/PRG hoặc khi muốn canonical navigation. API client cần JSON nên không nên phụ thuộc redirect follow mặc định.

> [!WARNING]
> Không redirect thẳng tới URL user-controlled nếu chưa allowlist host/scheme. Test status, Location và behavior khi client tắt follow redirect để tránh open redirect/flow sai.

#### `response()->download()`

```php
$report = Report::query()->findOrFail($id);
$this->authorize('download', $report);

return response()->download(
    Storage::disk('private')->path($report->path),
    $report->filename,
    ['X-Content-Type-Options' => 'nosniff'],
);
// Output: attachment response với filename sau khi policy/path đã được kiểm tra.
```

**Bản chất.** `download()` tạo response đọc file path qua application và đặt Content-Disposition attachment. Nó không kiểm tra authorization hoặc path safety.

**Khi dùng.** Dùng cho file private nhỏ/vừa hoặc khi bytes phải đi qua app. Với object lớn, temporary URL/CDN có thể giảm worker occupancy.

> [!IMPORTANT]
> Không ghép path từ request. Authorize resource trước khi resolve path, normalize filename và map missing file thành lỗi không lộ filesystem path.

## Streaming dữ liệu lớn

#### `response()->streamDownload()`

```php
return response()->streamDownload(function (): void {
    $handle = fopen('php://output', 'wb');
    fputcsv($handle, ['id', 'status']);
    foreach (Order::query()->lazyById(500) as $order) {
        fputcsv($handle, [$order->id, $order->status]);
    }
    fclose($handle);
}, 'orders.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
// Output: bytes được sinh từng phần với Content-Disposition attachment.
```

**Bản chất.** `streamDownload()` chạy callback khi response được gửi và thêm semantics download file. Nó không làm source lazy: query phải dùng lazy/cursor/chunk, không `get()` toàn bộ trước callback.

**Khi dùng.** Dùng export lớn không cần lưu artifact trước. Đặt memory/time limit và xác định behavior khi client disconnect.

> [!WARNING]
> Proxy/PHP-FPM có thể buffer; disconnect có thể xảy ra sau khi side effect/DB read đã chạy một phần. Nếu cần resume/retry, tạo artifact trước rồi dùng download/signed URL.

#### `response()->stream()`

```php
return response()->stream(function (): void {
    foreach ($this->reportLines() as $line) {
        echo $line."\n";
        if (function_exists('ob_flush')) ob_flush();
        flush();
    }
}, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
// Output: response text được phát theo chunk; client/proxy có thể vẫn buffer.
```

**Bản chất.** `stream()` phù hợp response sinh dần không nhất thiết là file download. `flush()` chỉ là hint cho PHP/web server, không phải acknowledgement client đã nhận bytes.

**Khi dùng.** Dùng cho report text/event-like output có deadline rõ. Producer phải có disconnect/timeout policy và không coi stream là durable transport.

> [!NOTE]
> Test bằng HTTP client/proxy thật để thấy buffering. Không ghi side effect không idempotent trong callback vì client disconnect có thể làm flow partial.

## Conditional requests

#### `304 Not Modified` với `If-None-Match`

```php
$etag = '"order-'.$order->id.'-'.$order->updated_at->getTimestamp().'"';

if (trim($request->header('If-None-Match', '')) === $etag) {
    return response('', 304)->header('ETag', $etag);
}

return response()->json(['data' => $order->only(['id', 'status'])])
    ->header('ETag', $etag)
    ->header('Cache-Control', 'private, max-age=60');
// Output: validator match -> 304 không body; miss -> 200 JSON có ETag.
```

**Bản chất.** Server so sánh request validator với ETag của đúng representation. Match trả 304 không body; miss trả representation và validator mới.

**Khi dùng.** Dùng để giảm body transfer khi client/cache đã có representation. ETag phải đổi khi representation đổi, không chỉ khi row đổi nếu transformer phụ thuộc context.

> [!IMPORTANT]
> Dữ liệu theo user/tenant phải dùng `private` hoặc cache key scope tương ứng. ETag không biến private response thành shared-safe response và không thay authorization.

## Flow tham khảo

```php
$representation = $order->only(['id', 'status', 'updated_at']);
$etag = '"order-'.$order->id.'-'.$order->updated_at->getTimestamp().'"';

if ($request->header('If-None-Match') === $etag) {
    return response('', 304)->header('ETag', $etag);
}

return response()->json(['data' => $representation])
    ->header('ETag', $etag)
    ->header('Cache-Control', 'private, max-age=60');
// Output: cache hit nhận 304; representation chưa có hoặc đã đổi nhận 200 JSON.
```

Flow cần kiểm tra authorization trước khi sử dụng representation/ETag. ETag phải gắn với output thực tế, không chỉ với identifier.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| API representation có schema | `response()->json()` | Redirect/download không diễn đạt JSON contract |
| Browser navigation sau POST | `redirect()->route()` | JSON client không nên phụ thuộc follow redirect |
| File private nhỏ/vừa | `download()` | Worker phải đọc/stream bytes |
| Export lớn, sinh dần | `streamDownload()` | Source vẫn phải lazy và không tự resume |
| Text/report chunked | `stream()` | Không có attachment semantics |
| Client đã cache representation | `304` + ETag | ETag/cache scope phải đúng, không thay auth |

## Giới hạn bằng chứng

- **Static evidence:** response card, header/status/body tiêu chí kiểm chứng, streaming boundary và cache scope được đối chiếu với rule và Laravel docs.
- **Chưa có runtime evidence:** chưa chạy reverse proxy, PHP-FPM buffering, large export, client disconnect, CDN cache hoặc conditional request thật.
- **Khi tích hợp:** test authorization, path safety, memory/query behavior, proxy buffering, ETag variation, private cache và disconnect recovery.

## Tham khảo

- [Responses Laravel 13](https://laravel.com/docs/13.x/responses)
- [Filesystem Laravel 13](https://laravel.com/docs/13.x/filesystem)
- [HTTP conditional requests — MDN](https://developer.mozilla.org/en-US/docs/Web/HTTP/Conditional_requests)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
