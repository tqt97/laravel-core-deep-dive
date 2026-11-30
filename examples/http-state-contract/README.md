# Example: HTTP state contract và private response

## Mục tiêu

Dựng một flow login → session rotation → intended redirect → flash message, cùng một private download và JSON error contract. Mục tiêu là nhìn thấy status/header/cookie thật, không chỉ controller return value.

## Fixture cần có

- user đã xác thực và một document thuộc user/tenant;
- route browser dùng session và route API dùng JSON `Accept`;
- private disk hoặc fake storage tách namespace local.

## Baseline và quan sát

1. Gọi login sai và ghi status, validation/error body, session/cookie.
2. Gọi login đúng, kiểm tra session ID trước/sau, `Location` và flash state.
3. Gọi download của tenant khác, kiểm tra policy chạy trước khi tạo URL/bytes.
4. Gọi cùng endpoint với `Accept: application/json`, kiểm tra không bị redirect HTML.
5. Gọi URL đã hết hạn hoặc document đã bị revoke, kiểm tra 403/404 contract.

## Failure cases

- open redirect từ `return_to` không allowlist;
- cookie thiếu `Secure`/`HttpOnly`/`SameSite`;
- stream đọc toàn bộ file vào memory;
- signed URL còn hạn nhưng authorization nghiệp vụ đã bị thu hồi.

Đây là static/runbook example; browser, proxy và storage provider thật cần được kiểm chứng riêng.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by http state contract. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với http state contract, cố ý tạo partial stream, retry storm or malformed state. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của http state contract là raw response, attempt timeline and mapped error. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
