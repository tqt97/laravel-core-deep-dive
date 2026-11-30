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
