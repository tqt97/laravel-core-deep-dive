# Macros, contracts và Laravel Prompts

## Macro và mixin

Macro thêm behavior vào class đã có; mixin đăng ký một nhóm method. Dùng khi behavior có vocabulary chung và ownership rõ. Đăng ký trong provider, tránh side effect ẩn trong file được load không xác định; kiểm tra collision tên và thứ tự boot.

## Contracts

Laravel contracts là interface seam cho adapter/framework capability. Type-hint contract giúp caller biết behavior cần thiết, nhưng không tự đảm bảo implementation có cùng latency, retry, transaction hoặc consistency. Những invariant đó phải ghi trong interface documentation và contract test.

## Prompts

CLI prompt cần input validation, non-interactive mode, secret masking và exit code ổn định. Một command chạy trong scheduler/CI không được treo vì đang chờ `ask()`.

## Nguyên tắc mở rộng

Nếu chỉ có một implementation và không có test seam, giữ code đơn giản. Nếu có nhiều adapter, đặt interface ở nơi caller cần biết và giữ provider wiring ở composition root; xem [extensibility topic](../../topics/19-extensibility-and-packages/README.md).

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by package macros contracts and prompts. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a package provider or macro is loaded in an unexpected order. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của package macros contracts and prompts là the state transition and correlation evidence for package macros contracts and prompts. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
