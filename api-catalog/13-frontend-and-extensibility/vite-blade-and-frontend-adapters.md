# Vite, Blade và frontend adapters

## Asset contract

`Vite::asset()`/`@vite` phải đọc manifest đúng environment, tạo URL đúng proxy/TLS và phát hiện asset missing rõ ràng. Cache-busting chỉ có tác dụng nếu deploy giữ manifest và static files tương thích trong cùng cửa sổ.

Blade escaping, CSP nonce và inline script policy là security contract; đừng dùng `@{!! !!}` để “sửa” lỗi serialization.

## Adapter boundary

Blade render HTML server-side. Inertia gửi page props có schema. Livewire đồng bộ state qua request round-trip. Những lựa chọn này ảnh hưởng validation error shape, authorization timing, asset loading và test boundary; backend policy vẫn phải chạy ở server.

## Kiểm thử

Kiểm tra response có asset URL/version đúng, props allowlist, CSP nonce và behavior khi manifest thiếu. Browser/E2E mới chứng minh hydration, navigation và reconnect; view test chỉ chứng minh render server.
