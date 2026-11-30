# Example: browser contract với Laravel Dusk

## Mục tiêu

Kiểm tra login/session rotation, validation error, upload/private download và asset manifest qua browser, đồng thời giữ feature test cho business branches.

## Quy trình

1. Tạo database/queue/storage namespace riêng cho test.
2. Dùng selector ổn định và fixture user/tenant riêng.
3. Assert URL, cookie flags, visible error, download headers và console/network failure.
4. Chạy test lặp nhiều lần để phát hiện timing/shared-state flake.
5. Khi fail, lưu screenshot/HTML/log và phân loại browser, asset, app hay dependency.

Dusk evidence chỉ áp dụng cho browser/driver/config đã chạy; không suy ra mọi browser hoặc production CDN.
