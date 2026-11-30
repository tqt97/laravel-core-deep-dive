# Folio, Inertia và Livewire lifecycle

## Folio

Folio ánh xạ file page thành route. Sau khi discovery, kiểm tra route list, middleware, model binding và policy; file location không tự authorize resource.

## Inertia

Inertia giữ server-side routing/controller nhưng gửi page props cho client. Props là public representation: allowlist field, version asset, partial reload và history behavior; validation/authorization vẫn chạy server-side.

## Livewire

Livewire serialize state qua round-trip. Hidden input, disabled button hay component property không phải security boundary; mỗi action phải validate, authorize và kiểm tra tenant/resource. Test network lifecycle và stale component state khi nhiều tab.
