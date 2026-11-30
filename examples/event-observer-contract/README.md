# Example: event/observer contract

## Mục tiêu

So sánh explicit domain event, Eloquent observer và queued listener cho order lifecycle; kiểm tra rollback, quiet save, mass update/delete và after-commit.

## Quy trình

1. Ghi order trong transaction rồi rollback; kiểm tra event/listener nào được phép chạy.
2. Commit và dispatch after-commit; replay listener để chứng minh idempotency.
3. Dùng `saveQuietly`/mass update; ghi rõ side effect bị bỏ và invalidation cần thay thế.
4. Kill worker giữa listener; kiểm tra retry/missing model/failure telemetry.

Không coi observer là nơi duy nhất bảo vệ invariant; database constraint/use case vẫn là source of truth.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by event observer contract. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với event observer contract, cố ý tạo rollback, mass update bypass or duplicate listener. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của event observer contract là event order, commit boundary and handler idempotency. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
