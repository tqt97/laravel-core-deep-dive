# Chọn chiến lược persistence theo invariant

> Trang này chọn **cách bảo vệ dữ liệu** theo kết quả nghiệp vụ cần giữ. Không phải danh sách chữ ký method; tra API và khác biệt driver/version trong [Eloquent API Catalog](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md). Quy ước chung: [ranh giới nội dung](../../docs/CONTENT_BOUNDARIES.md).

## Luồng quyết định

```mermaid
flowchart TD
    A[Đọc hoặc ghi dữ liệu?] --> B{Đọc một bản ghi}
    B -->|Thiếu là bình thường| C[find / first và xử lý null]
    B -->|Thiếu là lỗi| D[findOrFail / firstOrFail]
    B -->|Phải đúng một| E[sole + ràng buộc DB]
    A --> F{Tạo nếu chưa tồn tại?}
    F -->|Object chưa lưu| G[firstOrNew]
    F -->|Lưu ngay| H[firstOrCreate / createOrFirst]
    A --> I{Nhiều ghi cùng đơn vị?}
    I -->|Có| J[DB::transaction]
```

## Câu hỏi trước khi chọn chiến lược

1. `null` có phải kết quả hợp lệ không?
2. Nếu nhiều record khớp, lấy một record, báo lỗi hay có unique constraint?
3. Invariant nằm ở một row, một business key hay nhiều thay đổi cùng transaction?
4. Có yêu cầu atomicity, idempotency hoặc concurrency không?
5. Có cần Eloquent events/observers/casts không?

### Tránh kiểm tra rồi thao tác mà không có constraint

```php
// Rủi ro: hai request cùng thấy chưa có rồi cùng insert.
$existing = Receipt::where('event_id', $eventId)->first();
if (! $existing) {
    $existing = Receipt::create(['event_id' => $eventId]);
}
```

Thiết kế đúng cần unique index cho `event_id`, chọn API phù hợp version, rồi xử lý conflict/retry có chủ đích. App-level check không thay thế integrity constraint.

## Chọn cách bảo vệ khi có thao tác cạnh tranh

```mermaid
flowchart TD
    A[Invariant cần bảo vệ?] --> B{Một business key không được trùng}
    B --> C[Unique index + xử lý duplicate]
    A --> D{Đọc rồi quyết định rồi ghi trên row}
    D --> E{Conflict phổ biến?}
    E -->|Cao / quyết định cần khóa| F[Transaction + lockForUpdate]
    E -->|Thấp / caller xử lý được| G[Version column + conditional update]
    A --> H{Nhiều bảng cùng thay đổi}
    H --> I[Transaction; cân nhắc after-commit/outbox]
```

- Unique index giữ uniqueness kể cả khi request chạy đồng thời; không dựa vào lần đọc kiểm tra trước khi insert.
- Pessimistic lock hữu ích khi cần đọc trạng thái mới nhất rồi quyết định, nhưng giữ lock lâu làm giảm throughput.
- Optimistic concurrency dùng version/conditional write; nếu không còn update được đúng row, trả conflict/reload. Mọi writer phải tuân theo cùng giao thức.
- Transaction chỉ bao phủ connection/database transaction hiện tại. Gọi service ngoài DB trong callback không được rollback cùng dữ liệu.
- `attempts` của `DB::transaction` là retry giới hạn cho concurrency errors framework nhận diện; không biến mọi lỗi thành retryable và closure có thể được gọi lại.

Các lựa chọn method (`firstOrCreate`, `createOrFirst`, `upsert`, `saveOrIgnore`), lifecycle Eloquent và semantics từng driver có so sánh riêng trong [API Catalog](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md).

Để thực hành với MySQL/InnoDB và hai connection độc lập, xem [lab giữ tồn kho](../../examples/database-concurrency/README.md). Test SQLite hoặc hai request tuần tự không chứng minh row-lock behavior.

## Ma trận lỗi và bằng chứng

| Tình huống | Invariant cần giữ | Evidence tối thiểu |
| --- | --- | --- |
| Hai writer cùng tạo business key | chỉ một row hợp lệ | unique index, duplicate handling và state sau retry |
| Deadlock hoặc lock wait timeout | không commit partial work | transaction retry policy, attempt log và final rows |
| Replica trả dữ liệu cũ | caller không quyết định sai trên stale read | connection role, lag metric và read-after-write policy |
| Eloquent event lỗi sau persistence | biết side effect nào đã xảy ra | event/queue audit, after-commit boundary và replay plan |

Khi verify, chạy hai connection độc lập và cố ý tạo race; sau đó kiểm tra cả database constraint lẫn behavior của caller. Không đánh dấu concurrency đã được chứng minh nếu chỉ đọc code hoặc chạy SQLite tuần tự.
