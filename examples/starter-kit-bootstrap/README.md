# Example: starter kit và application bootstrap

## Mục tiêu

Inventory application được tạo từ skeleton/starter kit: providers, middleware, routes, auth actions, Vite assets và cache artifacts.

## Quy trình

1. Ghi PHP/Laravel/starter/package versions.
2. Liệt kê routes/middleware/policies/config và generated frontend files.
3. Chạy web, console, worker/Octane boot; kiểm tra singleton/scoped state.
4. Chạy `config:cache`, `route:cache`, `view:cache` và smoke auth/API.
5. Xóa/đổi một generated convention có chủ ý, ghi contract cần giữ khi upgrade.

Starter kit output là baseline để review, không phải domain architecture hoàn chỉnh.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by starter kit bootstrap. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với starter kit bootstrap, cố ý tạo default middleware missing or cached route stale. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của starter kit bootstrap là fresh install inventory and policy test. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
