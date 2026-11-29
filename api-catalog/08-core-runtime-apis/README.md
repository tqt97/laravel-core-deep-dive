# 08 · Core Runtime và Helper APIs

Nhóm API nền tảng cho dependency resolution và thao tác dữ liệu tiện ích. Dùng khi cần hiểu cách Laravel tạo đối tượng/phân giải dependency hoặc chọn helper ngắn gọn; ưu tiên code rõ nghĩa hơn shorthand khó đọc.

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Service Container, Providers và dependency resolution](container-providers-and-resolution.md) | Đăng ký service và điều khiển cách ứng dụng phân giải dependency | binding/lifetime, contextual attributes, `BindWhen`, tags, resolution hooks, `Container::call`, provider lifecycle |
| [Helpers, Arr và data access](helpers-arr-and-data-access.md) | Truy cập dữ liệu lồng nhau và viết thao tác tiện ích | `data_get`, `Arr` dot/value/typed helpers, `blank`/`filled`, `rescue`, `retry`, `defer`, `Pipeline`, `Benchmark`, `Uri`, `Sleep`, `Timebox`, `Lottery` |

## Chọn đúng abstraction

- Dùng container cho dependency có vòng đời/implementation cần quản lý; tránh biến container thành service locator trong business code.
- Dùng helper cho thao tác nhỏ, quen thuộc; nếu callback che mất side effect, retry policy hoặc lỗi cần xử lý, viết flow tường minh.
- `retry()` có thể chạy lại callback: chỉ bọc thao tác idempotent hoặc có cơ chế chống lặp.
- `defer()` và `Concurrency` không tương đương queue bền vững; không dùng làm nơi lưu workflow cần phục hồi sau process crash.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
