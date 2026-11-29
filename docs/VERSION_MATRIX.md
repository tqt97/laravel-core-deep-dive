# Ma trận phiên bản Laravel

> Kiểm tra tài liệu chính thức và nhánh source ngày 29-11-2026. Repo này không chứa `composer.lock` của một ứng dụng Laravel; người học phải xác minh patch đang chạy trong ứng dụng của mình.

| Framework | PHP được hỗ trợ | Vòng đời hỗ trợ theo release notes | Hướng dùng trong tài liệu |
| --- | --- | --- | --- |
| Laravel 13.x | PHP 8.3–8.5 | Sửa lỗi tới Q3 2027; bảo mật tới 17-03-2028 | Mục tiêu chính cho bài mới; source/docs rolling `13.x` |
| Laravel 12.x | PHP 8.2–8.5 | Sửa lỗi tới 13-08-2026; bảo mật tới 24-02-2027 | Tham chiếu tương thích; hiện chỉ còn giai đoạn cập nhật bảo mật |

Tại lần kiểm tra ngày 29-11-2026, GitHub đánh dấu framework `v13.44.1` phát hành ngày 24-11-2026 là latest; release notes nêu Laravel 13 hỗ trợ PHP 8.3–8.5. Đã đối chiếu changelog tính năng tới các mục tháng 10, tháng 9 và tháng 8-2026. Đây không thay thế version đã khóa trong ứng dụng. Các link `/13.x/` và trang releases có thể đổi khi Laravel phát hành minor/patch mới; luôn kiểm tra lại trước khi phát hành tài liệu.

## Security baseline cần nhớ

Hai advisory mức High gần đây liên quan trực tiếp đến bề mặt input: [crafted JSON body](https://github.com/laravel/framework/security/advisories/GHSA-8h64-cpq2-9h2g) có thể làm cạn CPU/memory trước `13.38.0`/`12.74.0`; [numeric validation với exponent cực lớn](https://github.com/laravel/framework/security/advisories/GHSA-c25c-x5r7-2v5m) được vá từ `13.44.1`/`12.74.0`. [Mass-assignment normalization bypass](https://github.com/laravel/framework/security/advisories/GHSA-6pxv-c29g-cc5h) và [empty-key wildcard validation bypass](https://github.com/laravel/framework/security/advisories/GHSA-cq3g-fj94-c8p3) được vá từ `13.43.0`/`12.73.0`. Các ngưỡng này là **mức vá tối thiểu cho advisory được nêu**, không phải khuyến nghị chạy patch cũ: nâng lên bản mới nhất còn được hỗ trợ và kiểm tra toàn bộ [security advisories](https://github.com/laravel/framework/security/advisories) cùng dependency audit. Phân tích numeric validation nằm trong [Validation API catalog](../api-catalog/02-http-security/validation-and-requests.md).

## Quy tắc ghi version trong bài

- Ghi major/minor hoặc patch đã kiểm tra và ngày kiểm tra.
- Khi API có khác biệt: tách ví dụ 12/13 hoặc ghi cụ thể nội dung chỉ có ở 13.
- Source code dùng GitHub branch/tag đúng với `composer.lock`; tránh dùng `master` hoặc rolling branch làm bằng chứng cho ứng dụng pin version khác.
- Để tái lập, ghi `php artisan --version`, `php -v`, `composer show laravel/framework`, driver database/queue/cache và nội dung `composer.lock` liên quan.
- Release support và security fixes thay đổi theo thời gian; kiểm tra [Laravel release notes](https://laravel.com/docs/13.x/releases#support-policy) trước khi chọn bản mới cho dự án.

Nguồn: [release notes/support policy](https://laravel.com/docs/13.x/releases#support-policy), [Framework releases](https://github.com/laravel/framework/releases), [Framework changelog](https://laravel.com/framework/docs/changelog) và [Application source 13.x](https://github.com/laravel/framework/blob/13.x/src/Illuminate/Foundation/Application.php).
