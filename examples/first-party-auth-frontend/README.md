# Example: first-party auth và frontend adapter

## Mục tiêu

So sánh cùng một protected order flow qua Fortify/session, Passport/OAuth client và frontend adapter. Trọng tâm là lifecycle, không phải dựng starter app hoàn chỉnh.

## Failure cases

- session fixation sau login hoặc logout không invalidate;
- Passport access token hết hạn nhưng refresh token vẫn bị giữ sai;
- Folio route discover nhưng thiếu middleware/policy;
- Inertia props lộ field nội bộ;
- Livewire action chỉ bị disable ở UI nhưng không authorize server-side.

Ghi rõ package/version, route inventory, cookie/header, browser behavior và phần chưa chạy provider/browser thật.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by first party auth frontend. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với first party auth frontend, cố ý tạo cross-tenant or stale principal. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của first party auth frontend là policy result, session/token state and representation allowlist. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
