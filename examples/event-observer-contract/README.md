# Example: event/observer contract

## Mục tiêu

So sánh explicit domain event, Eloquent observer và queued listener cho order lifecycle; kiểm tra rollback, quiet save, mass update/delete và after-commit.

## Quy trình

1. Ghi order trong transaction rồi rollback; kiểm tra event/listener nào được phép chạy.
2. Commit và dispatch after-commit; replay listener để chứng minh idempotency.
3. Dùng `saveQuietly`/mass update; ghi rõ side effect bị bỏ và invalidation cần thay thế.
4. Kill worker giữa listener; kiểm tra retry/missing model/failure telemetry.

Không coi observer là nơi duy nhất bảo vệ invariant; database constraint/use case vẫn là source of truth.
