# Tinker và data inspection an toàn

## Tinker là application shell

Tinker boot application, container, config và database connection thật của môi trường đang chạy. Nó hữu ích để inspect model/query/route và tạo fixture, nhưng mọi mutation đều là side effect thật trên database được cấu hình.

## Quy trình an toàn

1. Xác nhận `app()->environment()`, connection/database/schema và tenant scope.
2. Dùng query read-only trước; thêm `limit`, `select` và `orderBy` khi inspect dữ liệu lớn.
3. Dùng transaction/rollback cho thử nghiệm mutation; không copy secret/token vào command history.
4. Ghi command exact và version khi kết quả dùng làm evidence.

## Không được suy luận

Một query thành công trong Tinker không chứng minh HTTP authorization, queue serialization, replica lag hay production data shape. Tinker là shell để điều tra; use case nghiệp vụ vẫn nên nằm trong application code có test và audit boundary.
