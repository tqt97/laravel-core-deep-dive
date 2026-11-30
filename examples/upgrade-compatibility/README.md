# Example: upgrade compatibility matrix

## Mục tiêu

Diễn tập upgrade framework/package trong app có HTTP request, old queue payload, config/route cache, migration và frontend asset.

## Quy trình

1. Ghi baseline versions, routes, config keys, worker payload và smoke tests.
2. Chạy dependency update trên branch, diff deprecations/config skeleton.
3. Test old/new request và worker cùng schema trong rolling window.
4. Build cache/artifact, chạy health/auth/queue/scheduler/browser smoke.
5. Ghi rollback trigger, failed job handling và cleanup compatibility sau khi drain.

Composer success không phải runtime proof; package/provider/database/browser cần evidence theo môi trường thật.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by upgrade compatibility. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với upgrade compatibility, cố ý tạo old worker or rollback mismatch. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của upgrade compatibility là old/new matrix, replay and canary. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
