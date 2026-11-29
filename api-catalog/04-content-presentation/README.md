# 04 · Nội dung và Presentation

Nhóm API trình bày dữ liệu: ảnh, chuỗi/ngôn ngữ, views và Blade. Đây là lớp định dạng đầu ra; không biến template, markdown hay fragment thành nơi thực thi logic quyền truy cập.

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Image manipulation](image-manipulation.md) | Tạo thumbnail/biến thể ảnh và xử lý upload | pipeline bất biến, crop/encode, drivers, GD/Imagick, SSRF và giới hạn tài nguyên |
| [Localization và String APIs](localization-and-string-apis.md) | Dịch nội dung và định dạng chuỗi/số | locale allowlist, pluralization, Number parse/format, Markdown policy và fluent strings |
| [Views, Blade và components](views-blade-and-components.md) | Render HTML và tổ chức component | escaping/XSS, composers, `@aware`, fragments, inline render, stacks và view cache |

## Lưu ý áp dụng

- Escape nội dung người dùng mặc định; nội dung Markdown cần chính sách HTML/link rõ ràng.
- Locale và timezone nên được chọn từ cấu hình/user preference đã kiểm tra, không lấy tùy tiện từ input.
- Image processing cần giới hạn kích thước, pixel count, thời gian và nguồn tải; không fetch URL do người dùng điều khiển nếu chưa có kiểm soát SSRF.
- Fragment rendering hoặc cache view không thay authorization và cache isolation theo người dùng/tenant.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
