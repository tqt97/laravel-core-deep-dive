# Macros, contracts và Laravel Prompts

## Macro và mixin

Macro thêm behavior vào class đã có; mixin đăng ký một nhóm method. Dùng khi behavior có vocabulary chung và ownership rõ. Đăng ký trong provider, tránh side effect ẩn trong file được load không xác định; kiểm tra collision tên và thứ tự boot.

## Contracts

Laravel contracts là interface seam cho adapter/framework capability. Type-hint contract giúp caller biết behavior cần thiết, nhưng không tự đảm bảo implementation có cùng latency, retry, transaction hoặc consistency. Những invariant đó phải ghi trong interface documentation và contract test.

## Prompts

CLI prompt cần input validation, non-interactive mode, secret masking và exit code ổn định. Một command chạy trong scheduler/CI không được treo vì đang chờ `ask()`.

## Nguyên tắc mở rộng

Nếu chỉ có một implementation và không có test seam, giữ code đơn giản. Nếu có nhiều adapter, đặt interface ở nơi caller cần biết và giữ provider wiring ở composition root; xem [extensibility topic](../../topics/19-extensibility-and-packages/README.md).
