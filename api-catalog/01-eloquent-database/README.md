# 01 · Eloquent và Database

Nhóm bài tra cứu API về truy vấn, ghi dữ liệu, quan hệ Eloquent, collections, schema và quan sát database. Dùng catalog này khi cần chọn đúng method, hiểu semantics hoặc kiểm tra khác biệt driver; phần invariant nghiệp vụ và thiết kế hệ thống nằm trong [topic Database/Eloquent](../../topics/05-database-eloquent/README.md).

## Bài viết

| Bài | Dùng khi cần | Trọng tâm |
| --- | --- | --- |
| [Eloquent: truy vấn và ghi](eloquent-query-and-write.md) | Đọc/ghi model, upsert, transaction, truy vấn scalar | `sole`, `firstOrCreate`, `saveOrIgnore`, `*OrFail`, retry transaction, read/write connection và driver caveat |
| [Quan hệ và trạng thái model](eloquent-relationships-and-state.md) | Tải/sửa relationship và theo dõi thay đổi model | eager loading, `chaperone`, pivot, `ofMany`, dirty tracking, `push`, query từ collection |
| [Casts, scopes và hooks](eloquent-casts-scopes-and-hooks.md) | Định nghĩa chuyển đổi attribute và tái sử dụng query scope | JSON/encrypted/vector/nullable casts, `#[Scope]`, `withAttributes`, `afterQuery`, soft-delete macros |
| [Collections và streaming](collections-and-streaming.md) | Xử lý tập kết quả lớn hoặc pipeline collection | `Collection`, `LazyCollection`, `chunkBy`, `cursor`, `ensure`, `tapEach`, bộ nhớ của `remember()` |
| [Pagination và điều hướng](pagination-and-query-navigation.md) | Phân trang dữ liệu và duy trì thứ tự ổn định | offset/simple/cursor pagination, giới hạn page size, count consistency |
| [Schema, migrations và introspection](schema-migrations-and-database-introspection.md) | Thay đổi schema, kiểm tra metadata hoặc lập kế hoạch rollout | `change`, indexes/constraints, FK scope, PostgreSQL pooler, DDL và factories |
| [Resources, Filesystem và DB observability](resources-filesystem-and-db-observability.md) | Định dạng response model, thao tác file và chẩn đoán database | API Resources, signed URLs, disk transfer, query telemetry, `db:monitor`, Vitess OLAP |

## Lộ trình tra cứu

1. Bắt đầu với [truy vấn và ghi](eloquent-query-and-write.md), sau đó học [quan hệ](eloquent-relationships-and-state.md) và [casts/scopes](eloquent-casts-scopes-and-hooks.md).
2. Với dữ liệu lớn, đọc [collections/streaming](collections-and-streaming.md) cùng [pagination](pagination-and-query-navigation.md); chọn theo memory, query count và thứ tự cần đảm bảo.
3. Trước thay đổi database, xem [schema/migrations](schema-migrations-and-database-introspection.md) và thực hành [lab zero-downtime migration](../../examples/labs/zero-downtime-migration/README.md).
4. Khi response/file/query cần quan sát, tra [resources và observability](resources-filesystem-and-db-observability.md).

> API và hiệu năng phụ thuộc database driver, schema/index, phiên bản PHP/Laravel và topology read/write. Kiểm tra `composer.lock` và chạy phép đo trên engine mục tiêu trước khi áp dụng.

Quay lại [API Catalog](../README.md) · [Quick reference](../QUICK_REFERENCE.md).
