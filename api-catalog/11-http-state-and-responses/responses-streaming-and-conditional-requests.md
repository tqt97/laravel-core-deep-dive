# Response, streaming và conditional requests

## Chọn response primitive

`response()->json()` cho representation có cấu trúc; `redirect()` cho browser navigation; `stream`/`streamDownload` cho dữ liệu lớn; `download` cho file có path đã được authorize. Không đọc toàn bộ export vào string chỉ vì response API tiện hơn.

```php
return response()->streamDownload(function () use ($rows): void {
    foreach ($rows as $row) {
        echo implode(',', $row)."\n";
        flush();
    }
}, 'report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
```

Conditional requests cần ETag/Last-Modified và semantics `304 Not Modified`; không dùng ETag để che dữ liệu private nếu cache scope sai. Range/download headers phải tương thích với storage/adapter và proxy.

Response test cần kiểm tra bytes/headers/memory assumptions phù hợp; fake response không chứng minh client/proxy/browser xử lý streaming đúng.
