# Performance, capacity và evidence

## Đo trước khi tối ưu

Performance là quan hệ giữa workload, latency, throughput, error rate, memory, lock và downstream budget. Một benchmark local không đại diện production nếu không ghi PHP/runtime, database, cache, worker count, seed và warm/cold state.

## Laravel surfaces

Query listener, cumulative query threshold, Telescope/Pulse, Horizon snapshot, queue monitor, Octane worker lifecycle và `Benchmark` trả lời các câu hỏi khác nhau. Chọn instrument theo hypothesis, tránh log payload/PII hoặc biến telemetry thành bottleneck.

## Capacity model

```text
request concurrency -> DB pool/lock -> queue backlog -> downstream quota
                   -> memory/worker recycle -> p95/error/SLO
```

Tăng worker không luôn tăng throughput; có thể làm cạn DB connections hoặc vượt quota provider. Cache hit rate và stale policy cũng là một phần của capacity design.

## Bài tập

Tạo baseline query, cache, queue và HTTP provider; đo p50/p95, rows, lock wait, queue age, memory và error. Chạy [capacity example](../../examples/capacity-baseline/README.md).
