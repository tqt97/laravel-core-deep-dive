# Pagination và điều hướng tập kết quả

> Tham chiếu Laravel 13.x, đối chiếu docs chính thức ngày 29-11-2026. Chọn chiến lược theo kích thước, thứ tự ổn định, UX và database index; chưa chạy snippets trên runtime của repo.

## 1. Ba chiến lược pagination

| API | Query chính | Metadata | Phù hợp | Chi phí/giới hạn |
| --- | --- | --- | --- | --- |
| `paginate($perPage)` | `LIMIT/OFFSET` + `COUNT(*)` | Tổng hàng, trang cuối | UI cần tổng số và nhảy trang | Count có thể đắt; offset sâu chậm và dễ trượt khi có insert/delete |
| `simplePaginate($perPage)` | `LIMIT/OFFSET`, thường lấy thêm một hàng để biết còn tiếp | Previous/next | Feed đơn giản, không cần tổng | Vẫn offset; không có total/last page |
| `cursorPaginate($perPage)` | So sánh theo ordered columns | Cursor trước/sau | Bảng lớn, duyệt liên tục, ổn định hơn offset | Không nhảy tùy ý đến trang; cần order/index phù hợp và cột order phân biệt |

```php
$users = User::query()
    ->where('active', true)
    ->orderBy('created_at')
    ->orderBy('id') // tie-breaker duy nhất để thứ tự ổn định
    ->cursorPaginate(50)
    ->appends(['filter' => 'active']);
```

Cursor pagination cần order columns không-null và kết hợp đủ để mỗi hàng có thứ tự duy nhất. Tránh order expression không được hỗ trợ, alias không hợp lệ hoặc thay đổi dữ liệu sort giữa các lần lấy trang. Tạo index phù hợp với filter + order; cursor không tự khiến query rẻ.

Không truyền thẳng `per_page` từ request vào query. Validate kiểu số và chặn cả giá trị nhỏ nhất/lớn nhất; nếu không, client có thể yêu cầu một trang khổng lồ gây áp lực memory, DB và response serialization:

```php
$perPage = min(max((int) $request->integer('per_page', 25), 1), 100);

$orders = Order::query()
    ->where('account_id', $request->user()->account_id)
    ->orderByDesc('created_at')
    ->orderByDesc('id')
    ->cursorPaginate($perPage);
```

Luôn áp authorization/tenant scope trước khi paginate. Giới hạn kích thước trang không thay thế giới hạn độ phức tạp của filter/sort; chỉ cho phép sort key đã allowlist và bảo đảm index khớp workload.

### Tổng số và tính nhất quán

`paginate()` thực hiện count và truy vấn trang riêng. Khi có insert/delete giữa hai câu SQL, `total()` có thể không khớp chính xác với các hàng đang trả về. Đây thường là chấp nhận được cho UI thông thường; nếu nghiệp vụ yêu cầu một snapshot nhất quán, cần thiết kế transaction với isolation phù hợp và xác minh semantics của DB đang dùng. Chỉ bọc transaction mặc định không tự bảo đảm mọi engine/isolation đều đọc cùng snapshot. Với dashboard, cân nhắc chấp nhận total gần đúng/cached hoặc dùng `simplePaginate()` nếu không thật sự cần tổng.

## 2. Paginator helpers

- `appends($key, $value)` / `withQueryString()`: giữ filter trong links; allowlist query params nếu không muốn mang tracking/token rác.
- `fragment('results')`: thêm URL fragment.
- `through($callback)`: biến đổi từng item paginator mà vẫn giữ metadata pagination.
- `onEachSide($count)`: số link trang lân cận cho `LengthAwarePaginator` view.
- `total()`, `lastPage()`, `currentPage()`, `perPage()`, `hasMorePages()`, `nextPageUrl()`: metadata tùy loại paginator; không phải object nào cũng có total/last page.
- `links()` / `linkCollection()`: render links hoặc trả data links cho API resource.

Với nhiều paginator trên một request, dùng `pageName` khác nhau và bảo đảm resolver đọc đúng param; nếu không, hai paginator có thể tranh cùng query key `page`.

```php
$orders = Order::query()->latest('id')->paginate(
    perPage: 25,
    pageName: 'orders_page',
);

$auditRows = AuditEntry::query()->latest('id')->simplePaginate(
    perPage: 50,
    pageName: 'audit_page',
);
```

Laravel xử lý hai query key độc lập; khi tự build nhiều paginator ngoài request resolver mặc định, truyền resolver/page name tường minh để không đọc nhầm trang.

## 3. API response và Resource

```php
return UserResource::collection(
    User::query()->latest('id')->cursorPaginate(50)
);
```

Resource collection tự mang pagination metadata theo paginator. Quy định contract response (meta/links), filter và sort allowlist ở boundary; đừng expose mọi column/query parameter. Nếu client yêu cầu “total”, chọn `paginate` có chủ đích thay vì âm thầm chạy count cho cursor.

## 4. Chọn chiến lược theo workload

| Tình huống | Lựa chọn gợi ý |
| --- | --- |
| Admin table nhỏ, cần tổng và nhảy trang | `paginate` |
| Kết quả vừa, chỉ next/previous | `simplePaginate` |
| Timeline lớn, feed hoặc export theo cursor | `cursorPaginate` hoặc `lazyById` cho batch job |
| Chạy tác vụ không cần HTTP navigation | `chunkById` / `lazyById`, không paginator |

`paginate` và `cursorPaginate` phục vụ điều hướng người dùng; `chunkById`/`lazyById` là cách quét batch. Khi cập nhật tập đang quét, hiểu predicate/key semantics để tránh bỏ sót/lặp row.

## Nguồn chính thức

- [Laravel 13 Pagination](https://laravel.com/docs/13.x/pagination)
- [Laravel 13 Eloquent chunking](https://laravel.com/docs/13.x/eloquent#chunking-using-lazy-collections)
- [Laravel 13 API Resources](https://laravel.com/docs/13.x/eloquent-resources)
