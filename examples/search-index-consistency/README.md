# Example: search index consistency và reindex

## Mục tiêu

Dựng Product canonical DB + search document, rồi quan sát lag sau create/update/delete, job replay, stale document và tenant filter.

## Quy trình

1. Ghi product trong transaction, tạo index intent sau commit.
2. Cho job indexing chạy trễ; gọi search ngay và ghi lag/expected result.
3. Gửi cùng job hai lần và job cũ sau update mới; kiểm tra version/updated-at guard.
4. Xóa/soft-delete product; xác minh search không trả document cũ sau reconciliation.
5. Chạy reindex theo chunk, resume sau failure, verify sample/count và đo downstream quota.

## Giới hạn

SQLite/fake engine chỉ minh họa orchestration. Ranking, analyzer, eventual consistency và filter semantics phải kiểm chứng trên engine Scout mục tiêu.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by search index consistency. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với search index consistency, cố ý tạo stale hit, delete race or reindex storm. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của search index consistency là source/index version and repair replay. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
