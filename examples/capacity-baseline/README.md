# Example: capacity baseline cho request, query, queue và provider

## Mục tiêu

Ghi một baseline lặp lại được cho endpoint có DB query, cache, queued job và outbound HTTP; tìm bottleneck bằng evidence thay vì đo một con số local.

## Record

- PHP/Laravel/driver/version, worker count và connection pool;
- seed/cardinality, cache warm/cold, concurrency và duration;
- query count/time/rows, lock wait, memory, queue age, provider attempts;
- p50/p95/error rate và downstream quota.

Chạy baseline, thay đúng một biến, rồi so sánh cùng workload. `Benchmark`/fake/SQLite chỉ là tầng đầu; EXPLAIN, Redis, broker và provider thật cần evidence riêng.
