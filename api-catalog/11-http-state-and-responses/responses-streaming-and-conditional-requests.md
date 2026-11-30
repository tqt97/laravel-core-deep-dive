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

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by responses streaming and conditional requests. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a conditional request returns a body or cache header inconsistent with its status. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của responses streaming and conditional requests là the state transition and correlation evidence for responses streaming and conditional requests. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
