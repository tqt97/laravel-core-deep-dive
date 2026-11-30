# Laravel Dusk và browser contracts

## Browser test chứng minh gì?

Dusk chứng minh journey qua browser thật/driver cụ thể: navigation, cookie/session, DOM, JavaScript và download/upload behavior. Nó không thay unit/feature test cho mọi branch hoặc chứng minh nhiều browser/version nếu chưa chạy matrix.

## Test boundary

Dùng selector ổn định, data fixture riêng, reset state sau test và chờ condition thay vì sleep cố định. Không hardcode production URL/credential; auth state phải được tạo bằng flow hoặc token/storage state an toàn.

## Failure mode

Flaky test có thể đến từ async UI, queue chưa xử lý, asset build, timezone, browser binary hoặc shared database. Ghi screenshot/console/network evidence khi fail; phân biệt app bug với environment drift.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by dusk and browser contracts. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a second tab submits a stale token or component snapshot. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của dusk and browser contracts là the state transition and correlation evidence for dusk and browser contracts. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
