# Advanced database access

## Khi Eloquent chưa đủ

Query Builder, raw expression, multiple connections, read/write split, replica lag, database-specific features và analytical workload cần được chọn theo invariant/query plan, không theo sở thích ORM.

## Connection boundary

Transaction chỉ atomic trong connection/database phù hợp. Nếu đọc replica sau write, cần sticky/write-PDO hoặc consistency policy. Nếu một use case ghi hai database, đó là distributed workflow cần outbox/saga/reconciliation, không phải `DB::transaction()` bình thường.

## Raw SQL có trách nhiệm

Bind values, allowlist identifiers, đo query plan và giữ migration/index cùng query shape. Raw SQL có thể cần cho CTE/window/full-text/driver capability nhưng không nên bypass authorization/tenant filter vì “đã tối ưu”.

## Bài tập

So sánh Eloquent, Query Builder và raw SQL cho một report; chạy trên connection read/write, kiểm tra replica lag, EXPLAIN và failure khi connection lỗi. Xem [advanced DB API](../../api-catalog/19-advanced-database/advanced-query-builder-and-connections.md).

## Câu hỏi trung tâm

Topic này giải thích invariant protection under concurrent writes. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó two writers read the same version before either commits. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 26 advanced database access, evidence cần tạo là the state transition and correlation evidence for 26 advanced database access. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
