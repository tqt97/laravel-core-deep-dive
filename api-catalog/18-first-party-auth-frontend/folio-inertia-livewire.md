# Folio, Inertia và Livewire lifecycle

## Folio

Folio ánh xạ file page thành route. Sau khi discovery, kiểm tra route list, middleware, model binding và policy; file location không tự authorize resource.

## Inertia

Inertia giữ server-side routing/controller nhưng gửi page props cho client. Props là public representation: allowlist field, version asset, partial reload và history behavior; validation/authorization vẫn chạy server-side.

## Livewire

Livewire serialize state qua round-trip. Hidden input, disabled button hay component property không phải security boundary; mỗi action phải validate, authorize và kiểm tra tenant/resource. Test network lifecycle và stale component state khi nhiều tab.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by folio inertia livewire. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the failure boundary of folio inertia livewire. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của folio inertia livewire là the state transition and correlation evidence for folio inertia livewire. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
