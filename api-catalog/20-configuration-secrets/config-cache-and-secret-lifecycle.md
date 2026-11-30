# Config cache và secret lifecycle

## `env()` và config cache

Đọc environment trong `config/*.php`, sau đó dùng `config()` ở application code. `php artisan config:cache` tạo artifact; `config:clear`/rebuild cần nằm trong deploy protocol. Không gọi `env()` trực tiếp trong service/controller rồi giả định behavior giống local uncached app.

## Worker/long-lived process

Queue worker, Octane và scheduler giữ state/config đã boot theo lifecycle riêng. Sau đổi config/secret, restart/reload đúng process và xác minh old/new worker coexistence không phá payload/auth.

## Rotation

Secret rotation nên hỗ trợ overlap khi provider cho phép: đọc current+previous, ghi secret mới, deploy consumers, verify, rồi revoke old. Không log secret khi health check; chỉ báo presence/version/hash đã redact.

`APP_KEY`/encryption rotation cần migration/decrypt strategy; đổi key mù có thể làm cookie/session/encrypted attributes không đọc được. OAuth private keys, webhook secret và password hash có rotation semantics khác nhau.
