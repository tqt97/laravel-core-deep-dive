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

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by browser contract testing. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với browser contract testing, cố ý tạo hydration race, stale CSRF or redirect loop. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của browser contract testing là wait condition, network log and clean profile. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
