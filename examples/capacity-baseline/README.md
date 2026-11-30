# Example: capacity baseline cho request, query, queue và provider

## Mục tiêu

Ghi một baseline lặp lại được cho endpoint có DB query, cache, queued job và outbound HTTP; tìm bottleneck bằng evidence thay vì đo một con số local.

## Record

- PHP/Laravel/driver/version, worker count và connection pool;
- seed/cardinality, cache warm/cold, concurrency và duration;
- query count/time/rows, lock wait, memory, queue age, provider attempts;
- p50/p95/error rate và downstream quota.

Chạy baseline, thay đúng một biến, rồi so sánh cùng workload. `Benchmark`/fake/SQLite chỉ là tầng đầu; EXPLAIN, Redis, broker và provider thật cần evidence riêng.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by capacity baseline. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với capacity baseline, cố ý tạo benchmark bias or hidden memory growth. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của capacity baseline là trace, percentile and high-water mark. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
