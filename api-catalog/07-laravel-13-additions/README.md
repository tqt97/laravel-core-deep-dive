# 07 · API bổ sung và thay đổi đáng chú ý trong Laravel 13

Nhóm này gom các API Laravel 13 ít được để ý hoặc có caveat dễ bỏ sót. Không phải danh sách đầy đủ mọi thay đổi phiên bản: tra bài theo subsystem để xem ngữ cảnh, và xác minh source/changelog khớp phiên bản ứng dụng.

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Các API Laravel 13 ít được chú ý](laravel-13-lesser-known-apis.md) | Tra nhanh thay đổi rải ở request, cache, scheduler, database và response | strict input/model lookup, QUERY/CSRF, Markdown negotiation, JSON:API Resources, `Cache::touch`, Vitess OLAP và scheduler lock |

## Tìm theo subsystem

Nhiều API mới được đặt trong bài chuyên môn để giữ ngữ cảnh và caveat: xem [Eloquent/database](../01-eloquent-database/README.md), [HTTP/security](../02-http-security/README.md), [runtime/operations](../05-runtime-operations/README.md) và [core runtime/helpers](../08-core-runtime-apis/README.md).

> Laravel 13.x là nhánh rolling. Bài viết ghi baseline đối chiếu; trước khi dùng hãy kiểm tra phiên bản framework/package trong `composer.lock`, PHP requirement và changelog chính thức.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
