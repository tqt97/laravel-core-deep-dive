# Pagination và điều hướng tập kết quả

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Chọn paginator theo nhu cầu total/page navigation hay keyset cursor; đừng suy ra query plan hoặc consistency chỉ từ URL output.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Ba chiến lược pagination](#ba-chien-luoc-pagination)
- [Paginator helpers](#paginator-helpers)
- [API response và Resource](#api-response-va-resource)
- [Chọn chiến lược theo workload](#chon-chien-luoc-theo-workload)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Vai trò | Rủi ro cần kiểm soát |
| --- | --- | --- |
| paginate | Offset pagination có total, lastPage, links | Thường thêm COUNT(*); offset sâu có thể chậm và trượt khi dữ liệu đổi |
| simplePaginate | Offset pagination chỉ cần next/previous | Không có total/lastPage; phù hợp list không cần tổng số |
| cursorPaginate | Pagination theo cursor token | Order phải ổn định, không-null và đủ tie-breaker |
| COUNT(*) | Đếm tổng độc lập với pagination | Có thể đắt trên bảng lớn; không phải metadata paginator |
| appends, withQueryString | Giữ filter/query string trong links | Không để tham số nhạy cảm lọt vào URL |
| fragment | Thêm anchor fragment vào link | Chỉ ảnh hưởng browser navigation, không ảnh hưởng SQL |
| through | Map item mà giữ paginator metadata | Callback thay đổi representation, không thay đổi total |
| onEachSide | Điều chỉnh cửa sổ số trang hiển thị | Chỉ ảnh hưởng render links |
| total, lastPage, currentPage | Đọc metadata paginator | Không phải mọi paginator đều hỗ trợ cùng metadata |
## Ba chiến lược pagination


#### `paginate($perPage)`

```php
$users = User::query()->orderBy('id')->paginate(25);
// Output: LengthAwarePaginator có total, lastPage và links; thường thêm COUNT query.
```

**Bản chất.** `paginate()` dùng offset pagination và thực hiện count để dựng `LengthAwarePaginator`. Query lấy trang và query count là hai bước riêng, nên total không phải snapshot tuyệt đối nếu dữ liệu thay đổi giữa hai bước.

**Khi dùng.** Dùng khi client cần tổng số và số trang; order phải có tie-breaker ổn định.

> [!IMPORTANT]
> Count query và page query phải giữ cùng filter/tenant scope. Nếu insert/delete giữa hai query làm total và item page lệch nhau, đó là trade-off nhất quán của offset pagination chứ không phải lỗi của view.

> [!NOTE]
> `paginate()` chạy thêm count để tạo total; đây là điểm khác biệt chính so với `simplePaginate()`.


#### `COUNT(*)`

```php
$total = User::query()->where('active', true)->count();
// Output: integer COUNT(*) riêng; không tạo paginator hay links.
```

**Bản chất.** `count()` là aggregate query độc lập; nó trả một scalar tại thời điểm chạy và không mang theo item, page link hay cursor state.

**Khi dùng.** Dùng khi client thật sự cần total; nếu chỉ cần next/previous, simplePaginate() tránh count.

> [!NOTE]
> `count()` chạy riêng với query lấy page; trên filter join lớn nó có thể trở thành bottleneck dù page query nhanh, nên cache/approximation phải có contract riêng.


#### `simplePaginate($perPage)`

```php
$users = User::query()->orderBy('id')->simplePaginate(25);
// Output: paginator có next/previous nhưng không biết total/lastPage.
```

**Bản chất.** `simplePaginate()` vẫn dùng offset nhưng bỏ query `COUNT(*)`; paginator chỉ biết có trang trước/kế tiếp dựa trên tập dữ liệu lấy được.

**Khi dùng.** Dùng khi chỉ cần next/previous và muốn bỏ COUNT query; vẫn cần order ổn định.

> [!NOTE]
> Trang sâu vẫn phải chịu chi phí offset scan/skip. Hãy benchmark trang đầu và trang cuối trên cardinality gần production trước khi chọn `simplePaginate()` cho feed lớn.

> [!NOTE]
> `simplePaginate()` bỏ count nhưng vẫn chịu chi phí offset; trang sâu có thể vẫn phải scan/skip nhiều row.


#### `cursorPaginate($perPage)`

```php
$users = User::query()->orderBy('id')->cursorPaginate(25);
// Output: CursorPaginator dùng cursor token; cần order unique và ổn định.
```

**Bản chất.** `cursorPaginate()` mã hóa vị trí của hàng cuối theo các cột order để query trang kế tiếp bằng điều kiện keyset. Tập order phải ổn định, non-null và có tie-breaker đủ phân biệt.

**Khi dùng.** Dùng cho feed lớn cần token ổn định; vẫn có thể eager load relation, nhưng phải kiểm soát query shape và payload của từng page.

> [!WARNING]
> Các cột order phải non-null và có tie-breaker duy nhất. Nếu thay order/filter sau khi phát cursor, client phải nhận token không hợp lệ rõ ràng thay vì âm thầm lặp hoặc mất item.


| API | Query chính | Metadata | Phù hợp | Chi phí/giới hạn |
| --- | --- | --- | --- | --- |
| `paginate($perPage)` | `LIMIT/OFFSET` + `COUNT(*)` | Tổng hàng, trang cuối | UI cần tổng số và nhảy trang | Count có thể đắt; offset sâu chậm và dễ trượt khi có insert/delete |
| `simplePaginate($perPage)` | `LIMIT/OFFSET`, thường lấy thêm một hàng để biết còn tiếp | Previous/next | Feed đơn giản, không cần tổng | Vẫn offset; không có total/last page |
| `cursorPaginate($perPage)` | So sánh theo ordered columns | Cursor trước/sau | Bảng lớn, duyệt liên tục, ổn định hơn offset | Không nhảy tùy ý đến trang; cần order/index phù hợp và cột order phân biệt |


Cursor pagination không tự làm query rẻ: filter và thứ tự vẫn cần index phù hợp. Nếu cột sort thay đổi trong lúc client phân trang, một row có thể xuất hiện ở trang khác hoặc bị bỏ qua; chọn cột sort gần như bất biến cho feed dài.

Không truyền thẳng `per_page` từ request vào query. Validate kiểu số và chặn cả giá trị nhỏ nhất/lớn nhất; nếu không, client có thể yêu cầu một trang khổng lồ gây áp lực memory, DB và response serialization:


Luôn áp authorization/tenant scope trước khi paginate. Giới hạn kích thước trang không thay thế giới hạn độ phức tạp của filter/sort; chỉ cho phép sort key đã allowlist và bảo đảm index khớp workload.

> [!NOTE]
> Cursor không có total/last page; nếu client cần nhảy trang hoặc hiển thị tổng, đó là lý do chọn offset paginator thay vì chỉ thêm metadata giả.

### Tổng số và tính nhất quán

`paginate()` thực hiện count và truy vấn trang riêng. Khi có insert/delete giữa hai câu SQL, `total()` có thể không khớp chính xác với các hàng đang trả về. Đây thường là chấp nhận được cho UI thông thường; nếu nghiệp vụ yêu cầu một snapshot nhất quán, cần thiết kế transaction với isolation phù hợp và xác minh semantics của DB đang dùng. Chỉ bọc transaction mặc định không tự bảo đảm mọi engine/isolation đều đọc cùng snapshot. Với dashboard, cân nhắc chấp nhận total gần đúng/cached hoặc dùng `simplePaginate()` nếu không thật sự cần tổng.

## Paginator helpers


#### `appends($key, $value)`

```php
$page = User::query()->paginate(25)->appends('status', 'active');
// Output: link trang kế giữ status=active.
```

**Bản chất.** `appends()` thêm một cặp query parameter vào URL của paginator; nó không thay đổi query đã chạy và không tự lọc dữ liệu nhạy cảm.

**Khi dùng.** Dùng để giữ một filter hoặc sort state đã allowlist trong link trang; nếu cần nhiều tham số có cấu trúc, chuẩn hóa chúng trước khi append.

> [!NOTE]
> Chỉ append query parameter đã allowlist; URL là dữ liệu có thể bị log/cache/browser lưu lại.


#### `withQueryString()`

```php
$page = User::query()->paginate(25)->withQueryString();
// Output: links giữ toàn bộ query string hiện tại; lọc secret trước khi render nếu cần.
```

**Bản chất.** `withQueryString()` sao chép toàn bộ query string hiện tại vào pagination links. Đây là tiện ích URL, không phải allowlist filter và không nên được dùng nguyên trạng khi request chứa secret/token.

**Khi dùng.** Dùng để giữ filter hiện tại trong link; allowlist/loại bỏ token nhạy cảm trước khi đưa query string vào URL.

> [!NOTE]
> Copy toàn bộ query string dễ làm lộ token/filter nội bộ; allowlist tham số trước khi render links.


#### `fragment('results')`

```php
$url = User::query()->paginate(25)->fragment('results')->url(2);
// Output: URL trang 2 kết thúc bằng #results.
```

**Bản chất.** `fragment()` chỉ nối phần `#fragment` vào URL; browser dùng nó để điều hướng trong document và server không nhận fragment trong HTTP request.

**Khi dùng.** Dùng cho UX scroll tới vùng kết quả; không kỳ vọng fragment thay đổi query hoặc được gửi lên server.

> [!NOTE]
> Server nhận query string nhưng không nhận phần `#results`; state này chỉ tồn tại trong browser sau navigation. Không đặt tenant, token hoặc quyết định authorization trong fragment.


#### `through($callback)`

```php
$page = User::query()->paginate(25)->through(fn (User $user) => UserResource::make($user));
// Output: paginator giữ metadata nhưng item được map qua callback.
```

**Bản chất.** `through()` map từng item sau khi paginator đã có result nhưng giữ lại metadata pagination. Nó không làm giảm số row database đã đọc và không thay thế projection ở query.

**Khi dùng.** Dùng để map item sang DTO/resource mà vẫn giữ metadata paginator; callback không được làm mất pagination contract.

> [!NOTE]
> `through()` giữ metadata nhưng thay item type/shape; nếu callback trả DTO khác Resource contract, serialization có thể vẫn thành công nhưng frontend nhận payload sai.


#### `onEachSide($count)`

```php
$links = User::query()->paginate(25)->onEachSide(2)->links();
// Output: view links hiển thị thêm hai trang mỗi phía; không đổi query result.
```

**Bản chất.** `onEachSide()` chỉ điều chỉnh số link trang lân cận mà view pagination render. Nó không đổi per-page, offset, total hoặc query plan.

**Khi dùng.** Dùng khi điều chỉnh số link hiển thị ở view; không giải quyết offset cost hay số query.

> [!NOTE]
> Thay `onEachSide()` chỉ đổi số anchor được render, không đổi `COUNT(*)`, `OFFSET` hay page query. Nếu chỉ đổi cửa sổ link, benchmark query phải giữ nguyên.


#### `total()`

```php
$total = User::query()->paginate(25)->total();
// Output: tổng số row của paginator; chỉ có trên paginator có count.
```

**Bản chất.** `total()` đọc total đã được `LengthAwarePaginator` tính trong count query. Nó không phải số item của page hiện tại và không tồn tại với mọi loại paginator.

**Khi dùng.** Dùng trên LengthAwarePaginator khi cần tổng số; không gọi với simple/cursor paginator nếu contract không có count.

> [!NOTE]
> `total()` chỉ có giá trị trên `LengthAwarePaginator`; gọi nó trên `simplePaginate()`/`cursorPaginate()` phải bị loại khỏi code path hoặc được thay bằng `hasMorePages()`, vì hai paginator đó không thực hiện count đầy đủ.


#### `lastPage()`

```php
$last = User::query()->paginate(25)->lastPage();
// Output: số trang cuối theo total/perPage; không có trên simple/cursor semantics.
```

**Bản chất.** `lastPage()` suy ra số trang từ total và per-page của offset paginator. Cursor pagination không có khái niệm page cuối tương đương để tính bằng công thức này.

**Khi dùng.** Dùng để hiển thị page cuối trong offset pagination; không có ý nghĩa với cursor pagination.

> [!NOTE]
> `lastPage()` là phép tính từ total/per-page của length-aware paginator. Cursor paginator không có total contract; nếu code đòi `lastPage()` phải fail rõ hoặc chọn `paginate()` ngay từ query boundary.


#### `currentPage()`

```php
$current = User::query()->paginate(25)->currentPage();
// Output: page number hiện tại từ resolver; không phải offset SQL.
```

**Bản chất.** `currentPage()` đọc page number theo page resolver/page name của offset paginator. Nó không phải số row đã skip và không thể suy ra từ cursor token.

**Khi dùng.** Dùng để render state của offset paginator; cursor request nên trả token thay vì giả lập số trang.


- `appends($key, $value)` / `withQueryString()`: giữ filter trong links; allowlist query params nếu không muốn mang tracking/token rác.
- `fragment('results')`: thêm URL fragment.
- `through($callback)`: biến đổi từng item paginator mà vẫn giữ metadata pagination.
- `onEachSide($count)`: số link trang lân cận cho `LengthAwarePaginator` view.
- `total()`, `lastPage()`, `currentPage()`, `perPage()`, `hasMorePages()`, `nextPageUrl()`: metadata tùy loại paginator; không phải object nào cũng có total/last page.
- `links()` / `linkCollection()`: render links hoặc trả data links cho API resource.

Nếu một request có nhiều offset paginator, đặt `pageName` khác nhau cho từng paginator để chúng không cùng đọc query key `page`.


Laravel xử lý hai query key độc lập; khi tự build nhiều paginator ngoài request resolver mặc định, truyền resolver/page name tường minh để không đọc nhầm trang.

> [!NOTE]
> Page number là offset state; cursor flow nên truyền cursor token thay vì giả lập page.

## API response và Resource


Resource collection tự mang pagination metadata theo paginator. Quy định contract response (meta/links), filter và sort allowlist ở boundary; đừng expose mọi column/query parameter. Nếu client yêu cầu “total”, chọn `paginate` có chủ đích thay vì âm thầm chạy count cho cursor.

## Chọn chiến lược theo workload

| Tình huống | Lựa chọn gợi ý |
| --- | --- |
| Admin table nhỏ, cần tổng và nhảy trang | `paginate` |
| Kết quả vừa, chỉ next/previous | `simplePaginate` |
| Timeline lớn, feed hoặc export theo cursor | `cursorPaginate` hoặc `lazyById` cho batch job |
| Chạy tác vụ không cần HTTP navigation | `chunkById` / `lazyById`, không paginator |

`paginate` và `cursorPaginate` phục vụ điều hướng người dùng; `chunkById`/`lazyById` là cách quét batch. Khi cập nhật tập đang quét, hiểu predicate/key semantics để tránh bỏ sót/lặp row.

## Ví dụ trọng tâm

Ví dụ này minh họa feed theo cursor: client gửi token của trang trước, không tự biến token thành số trang hoặc tự nối thêm filter khác.

```php
$page = Activity::query()
    ->where('tenant_id', $tenantId)
    ->orderBy('created_at')
    ->orderBy('id')
    ->cursorPaginate(50)
    ->withQueryString();
// Output: response có data và next/previous cursor; tenant/order phải giữ nguyên khi client gửi request kế tiếp.
```


## So sánh API gần nghĩa

| `API` | Khi dùng | Khác biệt cần nhớ |
| `---` | --- | --- |
| `paginate()` | UI cần total, last page và số trang | Có `COUNT(*)`; total/page có thể lệch khi dữ liệu đổi giữa hai query |
| `simplePaginate()` | UI chỉ cần next/previous | Bỏ count nhưng vẫn chịu offset scan ở trang sâu |
| `cursorPaginate()` | Feed lớn, thứ tự ổn định và đi tuần tự | Keyset nhanh hơn offset ở trang sâu; cần order non-null, tie-breaker và token policy |

## Lưu ý khi sử dụng

> [!WARNING]
> Không đổi tenant filter, thứ tự hoặc page size giữa các request dùng cursor; nếu contract thay đổi, bỏ cursor cũ và yêu cầu client khởi tạo feed mới để tránh lặp/mất item.

## Tham khảo

- [Laravel 13 Pagination](https://laravel.com/docs/13.x/pagination)
- [Laravel 13 Eloquent chunking](https://laravel.com/docs/13.x/eloquent#chunking-using-lazy-collections)
- [Laravel 13 API Resources](https://laravel.com/docs/13.x/eloquent-resources)

- [Tài liệu Laravel 13 — database](https://laravel.com/docs/13.x/database)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
