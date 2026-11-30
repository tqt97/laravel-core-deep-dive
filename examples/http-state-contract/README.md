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
