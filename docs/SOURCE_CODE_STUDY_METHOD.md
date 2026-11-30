# Phương pháp lần theo mã nguồn Laravel

## Quy trình 7 bước

1. **Đặt câu hỏi có thể quan sát:** ví dụ “vì sao route này trả 404 khi model không tồn tại?”.
2. **Tạo tình huống tối thiểu:** route, input, database state, expected output.
3. **Bắt đầu từ public API:** xác định method được gọi, loại object và call site.
4. **Lần vào implementation:** dùng IDE `Go to Definition`, tìm symbol trong `vendor/laravel/framework/src`, hoặc mở GitHub đúng tag.
5. **Vẽ đường đi dữ liệu:** ai gọi ai, giá trị nào được biến đổi, exception nào phát sinh.
6. **Kiểm chứng:** test, debugger, log/query log hoặc đọc framework test tương ứng.
7. **Ghi kết luận có giới hạn:** phiên bản, driver, cấu hình, giả định và các trường hợp chưa khảo sát.

## Ví dụ lần theo mã nguồn: `findOrFail`

```text
Controller / application code
  -> Eloquent Builder::findOrFail($id)
     -> truy vấn model theo primary key
     -> nếu không có kết quả: ModelNotFoundException
  -> HTTP exception handling
     -> biến exception thành 404 response (theo cấu hình/framework version)
```

Đây là sơ đồ khái quát; hãy mở implementation tại tag dự án để xác định call graph và xử lý cụ thể.

## Ghi lại môi trường trước khi kết luận

Trong ứng dụng cần khảo sát, lưu lại tối thiểu:

```sh
php artisan --version
php -v
composer show laravel/framework
```

Ghi thêm driver/version database, queue, cache, package liên quan và cấu hình ảnh hưởng. `composer.lock` là bằng chứng dependency của ứng dụng; docs `/13.x/` và branch source `13.x` là rolling, không nhất thiết trùng patch đã cài.

Nếu câu hỏi là API/cú pháp, dùng [API Catalog](../api-catalog/README.md); nếu câu hỏi là invariant/failure giữa nhiều subsystem, dùng [topics](../topics/README.md); nếu cần dựng tình huống quan sát được, chọn [example](../examples/README.md). Không dùng một ví dụ example trên SQLite/fake để suy ra lock, consistency hoặc delivery của engine/provider khác.

## Lần theo pattern mà không đoán tên

1. Ghi hành vi quan sát và điểm biến đổi (ví dụ chọn cache store theo config).
2. Lần public call qua forwarding/facade đến container binding.
3. Tìm contract/interface và các concrete implementations/drivers.
4. Xác định ai chọn implementation (manager, factory, binding context hay cấu hình).
5. Đọc failure behavior và test cho từng driver; chỉ sau đó mới gọi trách nhiệm đó là Strategy/Adapter/Facade.

Ví dụ `Cache::get($key)` trên Laravel 13: lớp facade thừa kế `__callStatic` → accessor của `Cache` là `cache` → base Facade resolve binding từ application → `CacheManager` chọn store → store/repository xử lý `get`. Điểm source đầu tiên là `Illuminate\Support\Facades\Facade::__callStatic` và `Illuminate\Support\Facades\Cache::getFacadeAccessor`; tiếp tục vào `CacheManager` và configured store đúng driver.

Đừng suy luận “facade luôn dùng container resolve mới” hoặc “mọi driver có cùng capability” chỉ từ cú pháp tĩnh. Facade có cache root instance; từng store có khác biệt TTL/locks/serialization.

## Danh sách rà soát khi đọc một method

- Method thuộc class/trait/interface nào? Có được forward/proxy từ object khác không?
- Có overload/magic method/macro không?
- Giá trị trả về là model, collection, builder, boolean, ID hay `null`?
- Có side effect database/event/observer không?
- Exception nào được ném? Ai bắt và chuyển đổi nó?
- Có transaction tự động không? Nếu có, phạm vi transaction là gì?
- Có race condition nếu gọi đồng thời không?
- Có khác biệt giữa Eloquent và Query Builder không?
- Có thay đổi giữa major/minor version không?
- Có phụ thuộc schema/index, isolation level, queue visibility hoặc cache store không?
- Đã kiểm tra implementation/test tại đúng tag, hay chỉ xem tài liệu/branch rolling?
