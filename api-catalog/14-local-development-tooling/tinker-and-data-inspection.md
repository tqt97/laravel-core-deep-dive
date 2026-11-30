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

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by tinker and data inspection. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the failure boundary of tinker and data inspection. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của tinker and data inspection là the state transition and correlation evidence for tinker and data inspection. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
