# Profiling, query telemetry và capacity

## Chọn instrument

`DB::listen()` cho query event detail; `DB::whenQueryingForLongerThan()` cho cumulative request threshold; `Benchmark::dd()`/`value()` cho micro comparison; Telescope/Pulse/Horizon cho operational history. Chúng có overhead và retention/access policy riêng.

## Queue/worker signals

`queue:monitor` và Horizon snapshot giúp quan sát backlog/age; worker timeout/retry/memory recycle cần đọc cùng broker visibility và downstream deadline. Queue depth một mình không nói job đang chậm ở DB hay provider.

## Evidence record

Ghi workload, concurrency, PHP/framework/driver version, seed/cardinality, cache state, query count/time, p95, memory, lock wait và error. Không log raw SQL bindings/PII/secrets production.

Một `Benchmark` chạy trong CLI không phải production profile; EXPLAIN estimate không phải actual execution; fake queue/cache không chứng minh broker/store semantics.
